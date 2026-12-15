<?php

namespace Tests;

use DateTime;
use ExecutionTerm\Term;
use ExecutionTerm\UploadGrant;
use MapasCulturais\App;
use MapasCulturais\Entities\EntityRevision;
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
 * T4 do épico #149 (RF-A34): prazo individual de envio do termo de execução
 * e dispensa manual da exigência, pelo gestor, na lista de inscritos da fase
 * final (módulo ExecutionTerm).
 *
 * Cobre:
 * (1) o prazo individual (metadado executionTermDeadline) prevalece sobre o
 *     global da fase (executionTermWindowClose) no Term::deadline(), e a sua
 *     remoção devolve a vigência ao global;
 * (2) upload antes recusado (prazo global fechado) passa a ser aceito após
 *     prorrogação individual futura — via endpoint do gestor;
 * (3) a dispensa (executionTermExempt) faz a exigência deixar de se aplicar
 *     (Term::applies/status/context) e é reversível;
 * (4) as ações exigem @control na fase final: proponente e terceiros
 *     recebem 403, visitante 401; fora do contexto da exigência, 400;
 * (5) as mudanças ficam registradas no histórico da inscrição
 *     (EntityRevision ACTION_MODIFIED com os metadados no snapshot), porque
 *     a gravação é por Entity::save().
 */
class ExecutionTermDeadlineTest extends TestCase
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
        parent::tearDown();
    }

    /**
     * Cria a oportunidade com a exigência ativa na fase final e devolve
     * [admin, fase final].
     */
    private function createLastPhase(?DateTime $window_open, ?DateTime $window_close): array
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
        $last_phase->executionTermWindowOpen = $window_open;
        $last_phase->executionTermWindowClose = $window_close;
        $last_phase->save(true);

        return [$admin, $last_phase];
    }

    /**
     * Cria a inscrição SELECIONADA (status 10) na fase final, pertencente ao
     * proponente informado.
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

    private function reload(Registration $registration): Registration
    {
        $app = App::i();
        $id = $registration->id;
        $app->em->clear();

        return $app->repo('Registration')->find($id);
    }

    /**
     * Executa uma ação do controller executionTerm pelo dispatcher completo
     * (rotas + hooks) e devolve [status, body decodificado].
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

    private function extendDeadlineRequest(int $registration_id, string $deadline): ServerRequestInterface
    {
        return $this->requestFactory->POST('executionTerm', 'extendDeadline', [$registration_id], ['deadline' => $deadline]);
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

    function testIndividualDeadlinePrevailsOverGlobalDeadline()
    {
        $global_close = new DateTime('-1 day');
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-10 days'), $global_close);
        $proponent = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $proponent);

        // Sem prazo individual, vigora o global da fase
        $this->assertEquals(
            $global_close->format('Y-m-d H:i'),
            Term::deadline($registration)?->format('Y-m-d H:i'),
            'Sem prazo individual, o prazo vigente deve ser o global da fase.'
        );

        // Gestor define prazo individual futuro
        $individual = new DateTime('+5 days');
        $response = $this->runRequest($this->extendDeadlineRequest($registration->id, $individual->format('Y-m-d H:i:s')));

        $this->assertEquals(200, $response['status'], 'A prorrogação individual pelo gestor deve ser aceita.');
        $this->assertEquals(
            $individual->format('Y-m-d H:i'),
            $response['body']['effectiveDeadline'] ? (new DateTime($response['body']['effectiveDeadline']))->format('Y-m-d H:i') : null,
            'A resposta deve trazer o prazo vigente já atualizado.'
        );

        $reloaded = $this->reload($registration);
        $this->assertEquals(
            $individual->format('Y-m-d H:i'),
            Term::deadline($reloaded)?->format('Y-m-d H:i'),
            'O prazo individual deve prevalecer sobre o global da fase.'
        );

        // Remover o prazo individual devolve a vigência ao global
        $response = $this->runRequest($this->extendDeadlineRequest($registration->id, ''));
        $this->assertEquals(200, $response['status'], 'A remoção do prazo individual deve ser aceita.');

        $reloaded = $this->reload($registration);
        $this->assertNull($reloaded->executionTermDeadline, 'O metadado individual deve ter sido limpo.');
        $this->assertEquals(
            $global_close->format('Y-m-d H:i'),
            Term::deadline($reloaded)?->format('Y-m-d H:i'),
            'Sem prazo individual, o prazo vigente deve voltar a ser o global da fase.'
        );
    }

    function testUploadRefusedByGlobalDeadlineIsAcceptedAfterIndividualExtension()
    {
        // Janela global já FECHADA
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-10 days'), new DateTime('-1 day'));
        $proponent = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $proponent);

        // Upload do proponente recusado pelo prazo global encerrado
        $this->login($proponent);
        $refused = $this->uploadTerm($registration);

        $this->assertEquals(403, $refused['status'], 'Com o prazo global fechado, o upload deve ser recusado.');
        $this->assertStringContainsString(
            'prazo para envio do termo de execução encerrou',
            (string) ($refused['body']['data'] ?? ''),
            'A recusa deve trazer a mensagem de prazo encerrado.'
        );
        $this->assertNull(Term::file($this->reload($registration)), 'Fora do prazo, o arquivo não pode ser persistido.');

        // Gestor prorroga o prazo INDIVIDUAL para o futuro
        $this->login($admin);
        $response = $this->runRequest($this->extendDeadlineRequest($registration->id, (new DateTime('+5 days'))->format('Y-m-d H:i:s')));
        $this->assertEquals(200, $response['status'], 'A prorrogação individual pelo gestor deve ser aceita.');

        // O mesmo upload, antes recusado, passa a ser aceito
        $this->login($proponent);
        $accepted = $this->uploadTerm($this->reload($registration));

        $this->assertEquals(200, $accepted['status'], 'Após a prorrogação individual, o upload antes recusado deve ser aceito.');

        $reloaded = $this->reload($registration);
        $this->assertNotNull(Term::file($reloaded), 'O arquivo do termo deve estar persistido após a prorrogação.');
        $this->assertEquals(Term::STATUS_PENDING, Term::status($reloaded), 'Com o arquivo presente, o status derivado deve ser pendente.');

        UploadGrant::reset();
    }

    function testExemptionRemovesRequirementAndIsReversible()
    {
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-1 day'), new DateTime('+5 days'));
        $proponent = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $proponent);

        $this->assertTrue(Term::applies($registration), 'Inscrição selecionada deve estar sob a exigência.');
        $this->assertEquals(Term::STATUS_DRAFT, Term::status($registration), 'Sem arquivo e com prazo aberto, o status deve ser rascunho.');

        // Gestor dispensa a inscrição da exigência
        $response = $this->runRequest($this->requestFactory->POST('executionTerm', 'exempt', [$registration->id]));

        $this->assertEquals(200, $response['status'], 'A dispensa pelo gestor deve ser aceita.');
        $this->assertTrue((bool) ($response['body']['executionTermExempt'] ?? false), 'A resposta deve confirmar a dispensa.');
        $this->assertNull($response['body']['status'] ?? null, 'Após a dispensa, o status derivado deve ser nulo.');

        $reloaded = $this->reload($registration);
        $this->assertTrue((bool) $reloaded->executionTermExempt, 'O metadado de dispensa deve estar persistido.');
        $this->assertFalse(Term::applies($reloaded), 'Dispensada, a exigência deixa de se aplicar.');
        $this->assertNull(Term::status($reloaded), 'Dispensada não deve ter status do termo (pendência removida).');
        $this->assertNull(Term::context($reloaded), 'Dispensada não deve exibir o cartão do termo.');

        // Reversão: remover a dispensa devolve a exigência
        $response = $this->runRequest($this->requestFactory->POST('executionTerm', 'removeExemption', [$registration->id]));

        $this->assertEquals(200, $response['status'], 'A remoção da dispensa pelo gestor deve ser aceita.');

        $reloaded = $this->reload($registration);
        $this->assertFalse((bool) $reloaded->executionTermExempt, 'A dispensa deve ter sido removida.');
        $this->assertTrue(Term::applies($reloaded), 'Sem a dispensa, a exigência volta a se aplicar.');
        $this->assertEquals(Term::STATUS_DRAFT, Term::status($reloaded), 'A inscrição volta ao status de rascunho do termo.');
    }

    function testActionsRequireControlOnTheFinalPhase()
    {
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-1 day'), new DateTime('+5 days'));
        $proponent = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $proponent);
        $stranger = $this->userDirector->createUser();

        // Cenários auxiliares criados ANTES dos requests (em limpo): o
        // reload()/em->clear destacaria o profile do admin dos próximos
        // builders.
        // (a) oportunidade SEM a exigência ativa
        $first_phase_no_term = $this->opportunityBuilder
            ->reset(owner: $admin->profile, owner_entity: $admin->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->getInstance();

        $last_phase_no_term = $first_phase_no_term->lastPhase;
        $registration_no_term = $this->createSelectedRegistration($last_phase_no_term, $proponent);

        // (b) inscrição NÃO selecionada na fase final com exigência
        $not_selected = $this->registrationBuilder
            ->reset($last_phase, $proponent->profile)
            ->fillRequiredProperties()
            ->send()
            ->getInstance();

        // Proponente (dono da inscrição, sem @control) não prorroga
        $this->login($proponent);
        $this->assertStatus403(
            $this->extendDeadlineRequest($registration->id, (new DateTime('+10 days'))->format('Y-m-d H:i:s')),
            'O proponente não pode prorrogar o próprio prazo (exige @control).'
        );

        // Terceiro não dispensa
        $this->login($stranger);
        $this->assertStatus403(
            $this->requestFactory->POST('executionTerm', 'exempt', [$registration->id]),
            'Terceiro sem @control não pode dispensar a inscrição.'
        );

        // Visitante recebe 401
        $this->logout();
        $this->assertStatus401(
            $this->requestFactory->POST('executionTerm', 'exempt', [$registration->id]),
            'Visitante deve receber 401.'
        );

        // Nada foi gravado
        $reloaded = $this->reload($registration);
        $this->assertNull($reloaded->executionTermDeadline, 'Sem @control, o prazo individual não pode ser gravado.');
        $this->assertFalse((bool) $reloaded->executionTermExempt, 'Sem @control, a dispensa não pode ser gravada.');

        // Gestor com @control, mas inscrição fora do contexto da exigência
        $this->login($admin);

        $this->assertStatus400(
            $this->extendDeadlineRequest($registration_no_term->id, (new DateTime('+10 days'))->format('Y-m-d H:i:s')),
            'Sem exigência ativa na fase final, a ação deve ser recusada com 400.'
        );

        $this->assertStatus400(
            $this->requestFactory->POST('executionTerm', 'exempt', [$not_selected->id]),
            'Inscrição não selecionada não pode ser dispensada (a exigência não se aplica).'
        );
    }

    function testChangesAreRecordedInEntityRevision()
    {
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-1 day'), new DateTime('+5 days'));
        $proponent = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $proponent);

        /*
            Comportamento do core (Traits/EntityRevision.php:78-82): o
            snapshot da revisão percorre a coleção __metadata da entidade,
            que só inclui metadados JÁ persistidos — a primeira gravação de
            um metadado cria a linha (o metadado novo entra no snapshot das
            revisões SEGUINTES). Por isso o teste audita a SEGUNDA escrita
            de cada metadado, e toda ação gera revisão ACTION_MODIFIED.
        */

        // 1ª prorrogação: cria o metadado individual
        $response = $this->runRequest($this->extendDeadlineRequest($registration->id, (new DateTime('+10 days'))->format('Y-m-d H:i:s')));
        $this->assertEquals(200, $response['status'], 'A primeira prorrogação deve ser aceita.');

        // 2ª prorrogação: atualização de metadado existente → snapshot da revisão
        $this->reload($registration);
        $individual = new DateTime('+20 days');
        $response = $this->runRequest($this->extendDeadlineRequest($registration->id, $individual->format('Y-m-d H:i:s')));
        $this->assertEquals(200, $response['status'], 'A segunda prorrogação deve ser aceita.');

        $revision = $this->reload($registration)->getLastRevision();

        $this->assertEquals(
            EntityRevision::ACTION_MODIFIED,
            $revision?->action,
            'A prorrogação deve gerar uma revisão de modificação na inscrição.'
        );
        $revision_data = $revision->getRevisionData();
        $this->assertEquals(
            $individual->format('Y-m-d H:i:s'),
            $revision_data['executionTermDeadline']->value ?? null,
            'A revisão deve registrar o prazo individual gravado.'
        );

        // 1ª dispensa: cria o metadado de dispensa
        $response = $this->runRequest($this->requestFactory->POST('executionTerm', 'exempt', [$registration->id]));
        $this->assertEquals(200, $response['status'], 'A dispensa deve ser aceita.');

        // Remove e dispensa de novo: atualização de metadado existente → snapshot da revisão
        $this->reload($registration);
        $response = $this->runRequest($this->requestFactory->POST('executionTerm', 'removeExemption', [$registration->id]));
        $this->assertEquals(200, $response['status'], 'A remoção da dispensa deve ser aceita.');

        $this->reload($registration);
        $response = $this->runRequest($this->requestFactory->POST('executionTerm', 'exempt', [$registration->id]));
        $this->assertEquals(200, $response['status'], 'A nova dispensa deve ser aceita.');

        $revision = $this->reload($registration)->getLastRevision();

        $this->assertEquals(
            EntityRevision::ACTION_MODIFIED,
            $revision?->action,
            'A dispensa deve gerar uma revisão de modificação na inscrição.'
        );
        $revision_data = $revision->getRevisionData();
        $this->assertEquals(
            '1',
            $revision_data['executionTermExempt']->value ?? null,
            'A revisão deve registrar a dispensa gravada.'
        );
    }
}
