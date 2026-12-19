<?php

namespace Tests;

use DateTime;
use ExecutionTerm\Term;
use ExecutionTerm\UploadGrant;
use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\User;
use MapasCulturais\Exceptions\Halt;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Response;
use Tests\Abstract\TestCase;
use Tests\Builders\PhasePeriods\Open;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RegistrationBuilder;
use Tests\Traits\RequestFactory;
use Tests\Traits\UserDirector;

/**
 * T5 do épico #149 (RF-A35; ADR-0021): bloqueio de progressão por termo de
 * execução pendente.
 *
 * Com `executionTermBlocksProgression` ligado na fase final, a inscrição
 * selecionada SEM termo enviado e SEM dispensa não entra nas fases de
 * acompanhamento/prestação final (importação entre fases) nem na fase de
 * execução (pedido via createExecutionRequest). O envio do termo ou a
 * dispensa liberam a inscrição AUTOMATICAMENTE (reimportação idempotente).
 *
 * Cobre:
 * (1) sync da prestação final exclui a bloqueada e inclui a liberada;
 * (2) upload do termo → reimportação automática;
 * (3) dispensa manual → reimportação automática;
 * (4) guarda do createExecutionRequest: 403 antes do envio / libera após;
 * (5) regressão: com o checkbox de bloqueio desligado, o fluxo atual fica
 *     100% intacto (importa sem termo; pedido de execução abre sem termo);
 * (6) R3 (não-retroativo, não-destrutivo): inscrição importada ANTES do
 *     bloqueio ser ligado NÃO é removida por removeOrphanRegistrations.
 */
class ExecutionTermBlockingTest extends TestCase
{
    use OpportunityBuilder,
        RegistrationBuilder,
        RequestFactory,
        UserDirector;

    private array $temporary_files = [];

    protected function tearDown(): void
    {
        foreach ($this->temporary_files as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        UploadGrant::reset();
        parent::tearDown();
    }

    // ----------------------------------------------------------------
    // Helpers
    // ----------------------------------------------------------------

    /**
     * Cria a oportunidade (fase 1 + fase final) com a exigência do termo
     * ativa na fase final e devolve [admin, primeira fase, fase final].
     * `$blocks` controla o checkbox executionTermBlocksProgression.
     */
    private function buildEditalWithTermRequirement(bool $blocks = true): array
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        /** @var Opportunity $first_phase */
        $first_phase = $this->opportunityBuilder
            ->reset(owner: $admin->profile, owner_entity: $admin->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->getInstance();

        $last_phase = $first_phase->lastPhase;
        $last_phase->executionTermRequired = true;
        $last_phase->executionTermWindowOpen = new DateTime('-1 day');
        $last_phase->executionTermWindowClose = new DateTime('+5 days');
        $last_phase->executionTermBlocksProgression = $blocks;
        $last_phase->save(true);

        return [$admin, $first_phase, $last_phase];
    }

    /**
     * Cria a inscrição SELECIONADA (status 10) na fase final, pertencente
     * ao proponente informado.
     */
    private function createSelectedRegistration(Opportunity $last_phase, User $proponent): Registration
    {
        /** @var Registration $registration */
        $registration = $this->registrationBuilder
            ->reset($last_phase, $proponent->profile)
            ->fillRequiredProperties()
            ->save()
            ->getInstance();

        // changeStatus exige status > 0 (Registration.php:1946-1952)
        $registration->send();
        $registration->setStatusToApproved(true);

        return $registration;
    }

    /**
     * Cria a fase de prestação final de informações (mesmo padrão do
     * PhaseRegistrationSyncTest::buildEditalWithFinalReportingPhase).
     */
    private function createFinalReportingPhase(Opportunity $first_phase): Opportunity
    {
        $class = $first_phase->specializedClassName;
        $prestacao = new $class;
        $prestacao->owner = $first_phase->owner;
        $prestacao->ownerEntity = $first_phase->ownerEntity;
        $prestacao->parent = $first_phase;
        $prestacao->type = $first_phase->type;
        $prestacao->name = 'Parecer final do relatório';
        $prestacao->shortDescription = 'Prestação final';
        $prestacao->isDataCollection = true;
        $prestacao->isReportingPhase = true;
        $prestacao->isFinalReportingPhase = true;
        $prestacao->registrationFrom = new DateTime('-1 day');
        $prestacao->registrationTo = new DateTime('+30 days');
        $prestacao->setStatus(-1);
        $prestacao->save(true);

        return $prestacao;
    }

    private function findRegistration($phase_or_id, string $number): ?Registration
    {
        $phase_id = $phase_or_id instanceof Opportunity ? $phase_or_id->id : $phase_or_id;

        return $this->app->repo('Registration')->findOneBy([
            'opportunity' => $phase_id,
            'number' => $number,
        ]);
    }

    /**
     * Executa uma requisição pelo dispatcher completo (rotas + hooks) e
     * devolve [status, body decodificado].
     */
    private function runRequest(ServerRequestInterface $request): array
    {
        $app = App::i();
        $app->reset();
        $app->run($request, false);

        return [
            'status' => $app->response->getStatusCode(),
            'body' => json_decode((string) $app->response->getBody(), true),
        ];
    }

    private function executionRequestPayload(Opportunity $first_phase, Registration $approved): ServerRequestInterface
    {
        return $this->requestFactory->POST('opportunity', 'createExecutionRequest', [$first_phase->id], payload: [
            'registration_id' => $approved->id,
        ]);
    }

    /**
     * Conteúdo mínimo com assinatura PDF para o finfo detectar
     * application/pdf (grupo executionTerm exige mime de documento).
     */
    private function pdfContent(): string
    {
        return "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\nxref\n0 1\n0000000000 65535 f \ntrailer<</Size 1/Root 1 0 R>>\nstartxref\n0\n%%EOF\n";
    }

    /**
     * Simula o request completo de upload do grupo executionTerm para a
     * inscrição, no padrão do ExecutionTermUploadTest.
     *
     * @return array{status: int, body: array|null}
     */
    private function uploadTerm(Registration $registration): array
    {
        $app = $this->app;
        $content = $this->pdfContent();

        $tmp_path = tempnam(sys_get_temp_dir(), 'term-upload-');
        file_put_contents($tmp_path, $content);
        $this->temporary_files[] = $tmp_path;

        $files_backup = $_FILES;
        $_FILES = [
            Term::GROUP => [
                'error' => UPLOAD_ERR_OK,
                'name' => 'termo.pdf',
                'type' => 'application/pdf',
                'tmp_name' => $tmp_path,
                'size' => strlen($content),
            ],
        ];

        $app->request = $this->requestFactory->mapasPOST('registration', 'upload', [$registration->id]);
        $app->response = new Response();

        try {
            $controller = $app->controller('registration');
            $controller->setRequestData(['id' => $registration->id]);
            $controller->callAction('POST', 'upload', []);
            $this->fail('O upload deve encerrar a requisição com Halt (resposta JSON)');
        } catch (Halt) {
        } finally {
            $_FILES = $files_backup;
        }

        $body = $app->response->getBody();
        $body->rewind();

        return [
            'status' => $app->response->getStatusCode(),
            'body' => json_decode($body->getContents(), true),
        ];
    }

    // ----------------------------------------------------------------
    // Testes
    // ----------------------------------------------------------------

    /**
     * (1) Sync da prestação final: a inscrição bloqueada (sem termo e sem
     * dispensa) fica de fora; a liberada (com termo enviado) é importada.
     */
    function testFinalReportingSyncExcludesBlockedAndIncludesReleased()
    {
        [$admin, $first_phase, $last_phase] = $this->buildEditalWithTermRequirement();
        $proponent_blocked = $this->userDirector->createUser();
        $proponent_released = $this->userDirector->createUser();

        $blocked = $this->createSelectedRegistration($last_phase, $proponent_blocked);
        $released = $this->createSelectedRegistration($last_phase, $proponent_released);

        // O proponente liberado envia o termo ANTES da sync
        $this->login($proponent_released);
        $upload = $this->uploadTerm($released);
        $this->assertEquals(200, $upload['status'], 'O upload do termo pelo proponente deve ser aceito (janela aberta).');

        // A fase de prestação final é criada e sincronizada
        $this->login($admin);
        $prestacao = $this->createFinalReportingPhase($first_phase);
        $prestacao->syncRegistrations([]);
        $this->processJobs();

        $this->assertNull(
            $this->findRegistration($prestacao, $blocked->number),
            'A inscrição selecionada SEM termo e SEM dispensa não pode entrar na prestação final.'
        );
        $this->assertNotNull(
            $this->findRegistration($prestacao, $released->number),
            'A inscrição com o termo enviado deve ser importada para a prestação final.'
        );
    }

    /**
     * (2) Upload do termo → liberação automática: a inscrição antes
     * bloqueada é reimportada na prestação final já existente.
     */
    function testTermUploadTriggersAutomaticReimport()
    {
        [$admin, $first_phase, $last_phase] = $this->buildEditalWithTermRequirement();
        $proponent = $this->userDirector->createUser();
        $blocked = $this->createSelectedRegistration($last_phase, $proponent);

        $prestacao = $this->createFinalReportingPhase($first_phase);
        $prestacao->syncRegistrations([]);
        $this->processJobs();

        $this->assertNull(
            $this->findRegistration($prestacao, $blocked->number),
            'Antes do envio do termo, a inscrição bloqueada não entra na prestação final.'
        );

        // O proponente envia o termo
        $this->login($proponent);
        $upload = $this->uploadTerm($blocked);
        $this->assertEquals(200, $upload['status'], 'O upload do termo deve ser aceito.');

        $this->assertNotNull(
            Term::file($this->app->repo('Registration')->find($blocked->id)),
            'O arquivo do termo deve estar persistido.'
        );
        $this->assertNotNull(
            $this->findRegistration($prestacao, $blocked->number),
            'Após o envio do termo, a inscrição deve ser reimportada automaticamente na prestação final.'
        );
    }

    /**
     * (3) Dispensa manual → liberação automática: a inscrição antes
     * bloqueada é reimportada na prestação final já existente.
     */
    function testExemptionTriggersAutomaticReimport()
    {
        [$admin, $first_phase, $last_phase] = $this->buildEditalWithTermRequirement();
        $proponent = $this->userDirector->createUser();
        $blocked = $this->createSelectedRegistration($last_phase, $proponent);

        $prestacao = $this->createFinalReportingPhase($first_phase);
        $prestacao->syncRegistrations([]);
        $this->processJobs();

        $this->assertNull(
            $this->findRegistration($prestacao, $blocked->number),
            'Antes da dispensa, a inscrição bloqueada não entra na prestação final.'
        );

        // O gestor dispensa a inscrição da exigência
        $this->login($admin);
        $response = $this->runRequest($this->requestFactory->POST('executionTerm', 'exempt', [$blocked->id]));
        $this->assertEquals(200, $response['status'], 'A dispensa pelo gestor deve ser aceita.');

        $this->assertNotNull(
            $this->findRegistration($prestacao, $blocked->number),
            'Após a dispensa, a inscrição deve ser reimportada automaticamente na prestação final.'
        );
    }

    /**
     * (4) Guarda do createExecutionRequest: com o bloqueio ativo e sem
     * termo, o pedido é recusado com 403 e mensagem própria; após o envio
     * do termo, o mesmo pedido é aceito (nada a reimportar — a entrada na
     * fase de execução é por pedido).
     */
    function testExecutionRequestGuardBlocksThenReleasesAfterUpload()
    {
        [$admin, $first_phase, $last_phase] = $this->buildEditalWithTermRequirement();

        $execution_phase = $this->opportunityBuilder
            ->addExecutionPhase()
            ->save()
            ->getInstance();

        $proponent = $this->userDirector->createUser();
        $approved = $this->createSelectedRegistration($last_phase, $proponent);

        $this->login($proponent);

        // Bloqueada: pedido recusado com 403 e mensagem de domínio
        $response = $this->runRequest($this->executionRequestPayload($first_phase, $approved));

        $this->assertEquals(403, $response['status'], 'Sem o termo enviado, o pedido de execução deve ser recusado.');
        $this->assertStringContainsString(
            'termo de execução pendente',
            (string) ($response['body']['data'] ?? ''),
            'A recusa deve trazer a mensagem de termo pendente.'
        );
        $this->assertNull(
            $this->findRegistration($execution_phase, $approved->number),
            'Nenhum pedido pode ser criado na fase de execução enquanto bloqueada.'
        );

        // Envia o termo → a guarda deixa de rejeitar
        $upload = $this->uploadTerm($approved);
        $this->assertEquals(200, $upload['status'], 'O upload do termo deve ser aceito.');

        $response = $this->runRequest($this->executionRequestPayload($first_phase, $approved));

        $this->assertEquals(200, $response['status'], 'Após o envio do termo, o pedido de execução deve ser aceito.');
        $this->assertNotNull(
            $this->findRegistration($execution_phase, $approved->number),
            'O pedido deve existir na fase de execução após a liberação.'
        );
    }

    /**
     * (5) Regressão: com o checkbox de bloqueio DESLIGADO, o fluxo atual
     * fica 100% intacto — a inscrição sem termo é importada para a
     * prestação final e abre pedido de execução normalmente.
     */
    function testProgressionUnchangedWhenBlockingIsDisabled()
    {
        [$admin, $first_phase, $last_phase] = $this->buildEditalWithTermRequirement(blocks: false);

        // Fase de execução criada antes dos syncs (o em->clear() da
        // importação destacaria as entidades internas do builder)
        $execution_phase = $this->opportunityBuilder
            ->addExecutionPhase()
            ->save()
            ->getInstance();

        $proponent = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $proponent);

        $prestacao = $this->createFinalReportingPhase($first_phase);
        $prestacao->syncRegistrations([]);
        $this->processJobs();

        $this->assertNotNull(
            $this->findRegistration($prestacao, $registration->number),
            'Sem o checkbox de bloqueio, a inscrição sem termo deve ser importada para a prestação final.'
        );

        $this->login($proponent);
        $response = $this->runRequest($this->executionRequestPayload($first_phase, $registration));

        $this->assertEquals(200, $response['status'], 'Sem o checkbox de bloqueio, o pedido de execução deve seguir o fluxo normal.');
        $this->assertNotNull(
            $this->findRegistration($execution_phase, $registration->number),
            'O pedido deve ser criado na fase de execução.'
        );
    }

    /**
     * (6) R3 — não-retroativo e não-destrutivo: a inscrição importada para
     * a prestação final ANTES do bloqueio ser ligado NÃO é removida por
     * removeOrphanRegistrations (o bloqueio não altera a qualificação na
     * fase de origem — ela segue selecionada na fase final).
     */
    function testRegistrationImportedBeforeBlockingIsNotRemovedAsOrphan()
    {
        // Bloqueio DESLIGADO: importação normal
        [$admin, $first_phase, $last_phase] = $this->buildEditalWithTermRequirement(blocks: false);
        $proponent = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $proponent);

        $prestacao = $this->createFinalReportingPhase($first_phase);
        $prestacao->syncRegistrations([]);
        $this->processJobs();

        $this->assertNotNull(
            $this->findRegistration($prestacao, $registration->number),
            'Com o bloqueio desligado, a inscrição é importada para a prestação final.'
        );

        // Liga o bloqueio DEPOIS da importação
        $last_phase = $this->app->repo('Opportunity')->find($last_phase->id);
        $last_phase->executionTermBlocksProgression = true;
        $last_phase->save(true);

        // Nova sync: removeOrphanRegistrations roda, mas não pode remover
        // a inscrição importada antes da exigência
        $prestacao = $this->app->repo('Opportunity')->find($prestacao->id);
        $prestacao->syncRegistrations([]);
        $this->processJobs();

        $this->assertNotNull(
            $this->findRegistration($prestacao, $registration->number),
            'R3: a inscrição importada ANTES do bloqueio ser ligado não pode ser removida por removeOrphanRegistrations.'
        );
    }
}
