<?php

namespace Tests;

use DateTime;
use ExecutionTerm\Term;
use ExecutionTerm\UploadGrant;
use MapasCulturais\API;
use MapasCulturais\App;
use MapasCulturais\ApiQuery;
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
 * T3 do épico #149 (RF-A33): status derivado do termo de execução e
 * downloads na lista de inscritos da fase final (módulo ExecutionTerm).
 *
 * Cobre:
 * (1) o enrich em lote do ApiQuery(registration).findResult devolve os 3
 *     estados do status derivado (Rascunho / Pendente / Perdeu prazo —
 *     ADR-0020, item 1: derivado, não persistido) conforme File + prazo
 *     vigente, e null para inscrições fora da exigência (não selecionada,
 *     dispensada);
 * (2) o download em lote (Term::buildTermsZip — base do endpoint
 *     GET_executionTermsZip) contém exatamente as inscrições com termo
 *     presente (2 com e 1 sem), uma entrada por inscrição nomeada
 *     "{number} - {arquivo}";
 * (3) o endpoint do ZIP exige autenticação (401 visitante) e @control na
 *     fase final (403 proponente e terceiro); gestor em fase sem termos
 *     recebe 400 (o caminho de sucesso usa readfile+exit, impossível de
 *     testar no processo do PHPUnit — a montagem do ZIP é coberta no (2));
 * (4) o download individual pela rota nativa file/privateFile — acesso do
 *     gestor com @control e inacessibilidade a terceiros — já é coberto por
 *     ExecutionTermUploadTest::testTermFileIsPrivateAndInvisibleToThirdParties
 *     (#155), que valida canUser(view) no arquivo privado para dono, gestor
 *     e terceiro;
 * (5) o contrato do redesign da coluna (QA #156/#157): toda linha carrega
 *     as chaves do termo (virtuais + metadados de ação do gestor) — trava
 *     o lado da API do bug "status null no ambiente real" (a perda era no
 *     rawProcessor/populate do SDK, corrigida no front).
 */
class ExecutionTermListTest extends TestCase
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
     * inscrição, no padrão do ExecutionTermUploadTest: $_FILES real +
     * callAction + Halt. O grant é request-scoped e é resetado ao fim,
     * simulando a fronteira de request.
     */
    private function uploadTerm(Registration $registration, string $filename = 'termo.pdf'): array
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
                'name' => $filename,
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
            UploadGrant::reset();
        }

        $body = $app->response->getBody();
        $body->rewind();

        return [
            'status' => $app->response->getStatusCode(),
            'body' => json_decode($body->getContents(), true),
        ];
    }

    /**
     * Consulta a lista de inscritos da fase com as chaves do termo (o mesmo
     * conjunto que a coluna injeta no @select da tabela: as virtuais
     * executionTermStatus/executionTermFile + os metadados de ação do
     * gestor executionTermDeadline/executionTermExempt — hook
     * component(opportunity-registrations-table).additionalHeaders),
     * devolvendo as linhas indexadas pelo id da inscrição.
     *
     * @return array<int,array>
     */
    private function queryEnrichedRows(Opportunity $last_phase): array
    {
        $query = new ApiQuery(Registration::class, [
            '@select' => 'id,number,executionTermStatus,executionTermFile,executionTermDeadline,executionTermExempt',
            'opportunity' => API::EQ($last_phase->id),
            'status' => API::GTE(Registration::STATUS_DRAFT),
            '@order' => 'id ASC',
        ]);

        $rows = [];
        foreach ($query->find() as $row) {
            $rows[(int) $row['id']] = $row;
        }

        return $rows;
    }

    /**
     * Recarrega a inscrição do banco (limpa o EntityManager), garantindo
     * que a leitura dos metadados vem do persistido.
     */
    private function reload(Registration $registration): Registration
    {
        $app = App::i();
        $id = $registration->id;
        $app->em->clear();

        return $app->repo('Registration')->find($id);
    }

    /**
     * (1) Os 3 estados do status derivado no enrich em lote, conforme
     * arquivo + prazo vigente; inscrições fora da exigência (não
     * selecionada, dispensada) ficam com status/arquivo null (célula com
     * traço na coluna).
     */
    function testDerivedStatusStatesInListEnrichment()
    {
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-1 day'), new DateTime('+5 days'));

        // Pendente: selecionada com termo enviado
        $proponent_pending = $this->userDirector->createUser();
        $pending = $this->createSelectedRegistration($last_phase, $proponent_pending);
        $this->login($proponent_pending);
        $response = $this->uploadTerm($pending);
        $this->assertEquals(200, $response['status'], 'Upload dentro do prazo pelo dono deve ser aceito.');

        // Volta ao gestor para criar as demais inscrições (o builder grava
        // com o usuário corrente)
        $this->login($admin);

        // Rascunho: selecionada sem termo, prazo vigente aberto
        $proponent_draft = $this->userDirector->createUser();
        $draft = $this->createSelectedRegistration($last_phase, $proponent_draft);

        // Dispensada: sem status derivado (exigência não se aplica)
        $proponent_exempt = $this->userDirector->createUser();
        $exempt = $this->createSelectedRegistration($last_phase, $proponent_exempt);
        $this->login($admin);
        $app = App::i();
        $app->disableAccessControl();
        $exempt->executionTermExempt = true;
        $exempt->save(true);
        $app->enableAccessControl();

        // Não selecionada: sem status derivado
        $not_selected = $this->registrationBuilder
            ->reset($last_phase, $proponent_draft->profile)
            ->fillRequiredProperties()
            ->send()
            ->getInstance();

        $rows = $this->queryEnrichedRows($last_phase);

        $this->assertEquals(Term::STATUS_PENDING, $rows[$pending->id]['executionTermStatus'], 'Com termo enviado, o status derivado deve ser pendente.');
        $this->assertNotNull($rows[$pending->id]['executionTermFile'], 'Com termo enviado, a linha deve trazer os dados do arquivo para download.');
        $this->assertArrayHasKey('url', $rows[$pending->id]['executionTermFile']);
        $expected_url = App::i()->createUrl('file', 'privateFile', [$rows[$pending->id]['executionTermFile']['id']]);
        $this->assertEquals(
            $expected_url,
            $rows[$pending->id]['executionTermFile']['url'],
            'O download individual deve usar a rota nativa file/privateFile (checa a permissão no arquivo).'
        );

        $this->assertEquals(Term::STATUS_DRAFT, $rows[$draft->id]['executionTermStatus'], 'Sem termo e com prazo vigente aberto, o status derivado deve ser rascunho.');
        $this->assertNull($rows[$draft->id]['executionTermFile'], 'Sem termo enviado, a linha não pode trazer arquivo.');

        $this->assertNull($rows[$exempt->id]['executionTermStatus'], 'Dispensada não deve ter status derivado.');
        $this->assertNull($rows[$exempt->id]['executionTermFile'], 'Dispensada não deve ter arquivo exposto na coluna.');

        $this->assertNull($rows[$not_selected->id]['executionTermStatus'], 'Não selecionada não deve ter status derivado.');
        $this->assertNull($rows[$not_selected->id]['executionTermFile'], 'Não selecionada não deve ter arquivo exposto na coluna.');

        // Perdeu prazo: fase com fechamento passado, selecionada sem termo
        [$admin2, $last_phase_closed] = $this->createLastPhase(new DateTime('-10 days'), new DateTime('-1 day'));
        $proponent_missed = $this->userDirector->createUser();
        $missed = $this->createSelectedRegistration($last_phase_closed, $proponent_missed);

        $closed_rows = $this->queryEnrichedRows($last_phase_closed);
        $this->assertEquals(Term::STATUS_MISSED, $closed_rows[$missed->id]['executionTermStatus'], 'Sem termo e com prazo vigente fechado, o status derivado deve ser "perdeu prazo".');
    }

    /**
     * (2) O ZIP do lote contém exatamente as inscrições com termo presente
     * (2 com e 1 sem — a ausente não bloqueia e não entra no arquivo), uma
     * entrada por inscrição nomeada "{number} - {nome do arquivo}".
     */
    function testZipContainsOnlyRegistrationsWithTerm()
    {
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-1 day'), new DateTime('+5 days'));

        $proponent_a = $this->userDirector->createUser();
        $proponent_b = $this->userDirector->createUser();
        $proponent_c = $this->userDirector->createUser();

        $with_term_a = $this->createSelectedRegistration($last_phase, $proponent_a);
        $with_term_b = $this->createSelectedRegistration($last_phase, $proponent_b);
        $without_term = $this->createSelectedRegistration($last_phase, $proponent_c);

        $this->login($proponent_a);
        $this->assertEquals(200, $this->uploadTerm($with_term_a)['status'], 'Upload do termo A deve ser aceito.');

        $this->login($proponent_b);
        $this->assertEquals(200, $this->uploadTerm($with_term_b)['status'], 'Upload do termo B deve ser aceito.');

        $zip_path = Term::buildTermsZip($last_phase);
        $this->assertNotNull($zip_path, 'Com termos presentes, o ZIP deve ser gerado.');
        $this->temporary_files[] = $zip_path;

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($zip_path), 'O ZIP gerado deve abrir.');
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();

        $this->assertCount(2, $names, 'O ZIP deve conter exatamente as 2 inscrições com termo presente.');

        $entry_for = function (string $number) use ($names): ?string {
            foreach ($names as $name) {
                if (str_starts_with($name, "{$number} - ") && str_ends_with($name, 'termo-execucao.pdf')) {
                    return $name;
                }
            }
            return null;
        };

        $this->assertNotNull(
            $entry_for($with_term_a->number),
            'A entrada da inscrição A deve ser nomeada "{number} - {arquivo}".'
        );
        $this->assertNotNull(
            $entry_for($with_term_b->number),
            'A entrada da inscrição B deve ser nomeada "{number} - {arquivo}".'
        );
        $this->assertNull(
            $entry_for($without_term->number),
            'A inscrição sem termo não pode entrar no ZIP.'
        );
    }

    /**
     * (5) Contrato do redesign da coluna (QA #156/#157 — épico #149): TODA
     * linha da lista traz as chaves do termo — as virtuais
     * (executionTermStatus / executionTermFile, com null fora da exigência)
     * e os metadados de ação do gestor (executionTermDeadline /
     * executionTermExempt) — que alimentam o rótulo/cor do botão único e o
     * estado inicial da modal execution-term-actions.
     *
     * Regressão do bug "executionTermStatus null no ambiente real": a API
     * sempre respondeu certo (o enrich roda no findResult); o valor morria
     * no FRONT — o Entity.populate() do SDK descarta chaves fora de
     * $DESCRIPTIONS e o rawProcessor da opportunity-registrations-table só
     * copiava as colunas de nota (F4). A correção é no rawProcessor (agora
     * copia também as virtuais do termo); este teste trava o contrato do
     * lado da API que sustenta o redesign: as chaves existem em toda linha
     * e os metadados de ação vêm preenchidos.
     */
    function testListRowsCarryTermKeysAndManagerMetadata()
    {
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-1 day'), new DateTime('+5 days'));

        // Selecionada com prazo individual configurado
        $proponent = $this->userDirector->createUser();
        $with_deadline = $this->createSelectedRegistration($last_phase, $proponent);

        $app = App::i();
        $app->disableAccessControl();
        $with_deadline->executionTermDeadline = new DateTime('2030-01-15 18:30:00');
        $with_deadline->save(true);
        $app->enableAccessControl();

        // Selecionada dispensada
        $proponent_exempt = $this->userDirector->createUser();
        $exempt = $this->createSelectedRegistration($last_phase, $proponent_exempt);

        $app->disableAccessControl();
        $exempt->executionTermExempt = true;
        $exempt->save(true);
        $app->enableAccessControl();

        $rows = $this->queryEnrichedRows($last_phase);

        $this->assertNotEmpty($rows, 'A lista deve ter linhas.');

        foreach ($rows as $row) {
            $this->assertArrayHasKey('executionTermStatus', $row, 'Toda linha deve carregar a chave virtual executionTermStatus (contrato do botão da coluna).');
            $this->assertArrayHasKey('executionTermFile', $row, 'Toda linha deve carregar a chave virtual executionTermFile (contrato do download na coluna).');
            $this->assertArrayHasKey('executionTermDeadline', $row, 'Toda linha deve carregar o metadado executionTermDeadline (rótulo do botão = prazo vigente).');
            $this->assertArrayHasKey('executionTermExempt', $row, 'Toda linha deve carregar o metadado executionTermExempt (estado dispensada do botão/modal).');
        }

        // O prazo individual vem preenchido na linha (metadado datetime —
        // objeto DateTime no enrich da API).
        $deadline_row = $rows[$with_deadline->id];
        $this->assertNotNull($deadline_row['executionTermDeadline'], 'A linha com prazo individual deve trazer o valor no select.');
        $this->assertEquals(
            '2030-01-15 18:30:00',
            $deadline_row['executionTermDeadline'] instanceof DateTime
                ? $deadline_row['executionTermDeadline']->format('Y-m-d H:i:s')
                : (string) $deadline_row['executionTermDeadline'],
            'O prazo individual deve vir com o valor gravado.'
        );
        $this->assertEquals(Term::STATUS_DRAFT, $deadline_row['executionTermStatus'], 'Sem termo e com prazo vigente aberto (individual no futuro), o status é rascunho.');

        // A dispensada vem marcada e sem status derivado.
        $exempt_row = $rows[$exempt->id];
        $this->assertTrue((bool) $exempt_row['executionTermExempt'], 'A linha dispensada deve trazer executionTermExempt verdadeiro.');
        $this->assertNull($exempt_row['executionTermStatus'], 'Dispensada não tem status derivado (o botão usa o estado dispensada).');
    }

    /**
     * (3) O endpoint do ZIP exige autenticação (401 visitante) e @control
     * na fase final (403 proponente e terceiro); gestor em fase sem termos
     * recebe 400 com a mensagem de domínio. O caminho de sucesso
     * (readfile+exit) é coberto pela montagem do ZIP no teste anterior.
     */
    function testZipEndpointRequiresAuthenticationAndControl()
    {
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-1 day'), new DateTime('+5 days'));

        $proponent = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $proponent);
        $stranger = $this->userDirector->createUser();

        // Proponente (dono da inscrição, sem @control) não baixa o lote
        $this->login($proponent);
        $this->assertStatus403(
            $this->requestFactory->GET('executionTerm', 'executionTermsZip', [$last_phase->id], [], [], [], true),
            'O proponente não pode baixar o lote de termos (exige @control).'
        );

        // Terceiro não baixa o lote
        $this->login($stranger);
        $this->assertStatus403(
            $this->requestFactory->GET('executionTerm', 'executionTermsZip', [$last_phase->id], [], [], [], true),
            'Terceiro sem @control não pode baixar o lote de termos.'
        );

        // Visitante recebe 401
        $this->logout();
        $this->assertStatus401(
            $this->requestFactory->GET('executionTerm', 'executionTermsZip', [$last_phase->id], [], [], [], true),
            'Visitante deve receber 401.'
        );

        // Gestor com @control em fase SEM termos recebe 400 com mensagem de
        // domínio (as ausentes não bloqueiam, mas o lote vazio é recusado).
        $this->login($admin);
        $response = $this->runRequest(
            $this->requestFactory->GET('executionTerm', 'executionTermsZip', [$last_phase->id], [], [], [], true)
        );
        $this->assertEquals(400, $response['status'], 'Sem termos enviados, o endpoint deve responder 400.');
        $this->assertStringContainsString(
            'termos de execução enviados',
            (string) ($response['body']['data'] ?? ''),
            'A resposta deve trazer a mensagem de lote vazio.'
        );

        $this->assertNull(Term::file($registration), 'O cenário de permissão não deve ter criado termo.');
    }

    /**
     * (6) Regressão QA (#156/#157 — épico #149): prazo INDIVIDUAL vencido
     * sem envio computa "perdeu prazo" — com a janela global ABERTA, é o
     * individual que manda. A regra é única: mesmo resultado no enrich da
     * lista (Term::listData via findResult) e na entidade (Term::status).
     * No sentido inverso, o individual FUTURO prevalece sobre o global
     * VENCIDO e mantém "rascunho" nos dois caminhos.
     */
    function testIndividualPastDeadlineComputesMissedInListAndEntityStatus()
    {
        // Janela global ABERTA — o que vence é o prazo individual
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-1 day'), new DateTime('+5 days'));

        $proponent_missed = $this->userDirector->createUser();
        $missed = $this->createSelectedRegistration($last_phase, $proponent_missed);

        $proponent_open = $this->userDirector->createUser();
        $open = $this->createSelectedRegistration($last_phase, $proponent_open);

        $app = App::i();
        $app->disableAccessControl();
        $missed->executionTermDeadline = new DateTime('-2 days');
        $missed->save(true);
        $open->executionTermDeadline = new DateTime('+3 days');
        $open->save(true);
        $app->enableAccessControl();

        $rows = $this->queryEnrichedRows($last_phase);

        $this->assertEquals(
            Term::STATUS_MISSED,
            $rows[$missed->id]['executionTermStatus'],
            'Sem envio e com prazo individual vencido, o enrich da lista deve computar "perdeu prazo" (mesmo com a janela global aberta).'
        );
        $this->assertEquals(
            Term::STATUS_DRAFT,
            $rows[$open->id]['executionTermStatus'],
            'Sem envio e com prazo individual futuro, o enrich da lista deve computar "rascunho".'
        );

        // Mesma regra na entidade única
        $this->assertEquals(
            Term::STATUS_MISSED,
            Term::status($missed),
            'Sem envio e com prazo individual vencido, Term::status deve computar "perdeu prazo".'
        );
        $this->assertEquals(
            Term::STATUS_DRAFT,
            Term::status($open),
            'Sem envio e com prazo individual futuro, Term::status deve computar "rascunho".'
        );

        // Sentido inverso: individual FUTURO prevalece sobre global VENCIDO
        [$admin2, $closed_phase] = $this->createLastPhase(new DateTime('-10 days'), new DateTime('-1 day'));
        $proponent_extended = $this->userDirector->createUser();
        $extended = $this->createSelectedRegistration($closed_phase, $proponent_extended);

        $app->disableAccessControl();
        $extended->executionTermDeadline = new DateTime('+3 days');
        $extended->save(true);
        $app->enableAccessControl();

        $closed_rows = $this->queryEnrichedRows($closed_phase);
        $this->assertEquals(
            Term::STATUS_DRAFT,
            $closed_rows[$extended->id]['executionTermStatus'],
            'Com prazo individual futuro e global vencido, o enrich da lista deve manter "rascunho".'
        );
        $this->assertEquals(
            Term::STATUS_DRAFT,
            Term::status($extended),
            'Com prazo individual futuro e global vencido, Term::status deve manter "rascunho".'
        );
    }

    /**
     * (7) Regressão QA (#156/#157) — a regra de domínio não pode depender
     * do usuário corrente: executionTermDeadline/executionTermExempt são
     * metadados PRIVADOS e o magic getter os esconde de quem não tem
     * viewPrivateData (Traits/EntityMetadata.php:133-147). Pela leitura
     * getter, o prazo individual caía silenciosamente para o global e
     * Term::status computava "rascunho" em vez de "perdeu prazo" para
     * qualquer executor sem a permissão (jobs, CLI, terceiros). A leitura
     * de domínio é pelo valor bruto (getMetadata), sem o gate.
     */
    function testStatusComputationIgnoresViewerPermissionsOnPrivateMetadata()
    {
        // Janela global ABERTA: só o prazo individual vencido produz missed
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-1 day'), new DateTime('+5 days'));

        $proponent = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $proponent);

        $app = App::i();
        $app->disableAccessControl();
        $registration->executionTermDeadline = new DateTime('-2 days');
        $registration->save(true);
        $app->enableAccessControl();

        // Terceiro sem nenhuma permissão na inscrição
        $stranger = $this->userDirector->createUser();
        $this->login($stranger);

        $reloaded = $this->reload($registration);

        // Premissa do bug: o magic getter esconde o metadado privado
        $this->assertFalse(
            $reloaded->canUser('viewPrivateData'),
            'Premissa: o terceiro não pode ver dados privados da inscrição.'
        );
        $this->assertNull(
            $reloaded->executionTermDeadline,
            'Premissa: o magic getter esconde o metadado privado de quem não tem viewPrivateData.'
        );

        // A regra de domínio lê o valor bruto, independente do usuário
        $this->assertEquals(
            Term::STATUS_MISSED,
            Term::status($reloaded),
            'Sem envio e com prazo individual vencido, Term::status deve computar "perdeu prazo" mesmo para quem não tem viewPrivateData.'
        );
        $this->assertEquals(
            (new DateTime('-2 days'))->format('Y-m-d'),
            Term::deadline($reloaded)?->format('Y-m-d'),
            'O prazo vigente deve ser o individual vencido, não o global da fase.'
        );
    }

    /**
     * (8) Regressão QA (#156/#157) — causa raiz do "tudo amarelo" na lista
     * de inscritos: o hook
     * component(opportunity-registrations-table).additionalHeaders é
     * aplicado pelo init.php da tabela via $app->applyHook — SEM binding
     * (Hooks::apply não religa o callback; $this no callback é o Module,
     * não o tema). A resolução do contexto pelo App::i()->view precisa
     * anexar as chaves do termo ao @select mesmo assim — sem elas o enrich
     * do findResult é no-op, o executionTermStatus chega null à coluna e
     * TODAS as linhas caem no fallback amarelo (inclusive as com prazo
     * individual vencido, que deveriam estar vermelhas).
     */
    function testAdditionalHeadersHookAppendsTermKeysWithoutThemeBinding()
    {
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-1 day'), new DateTime('+5 days'));

        // Fase final de outra oportunidade SEM a exigência (caso negativo)
        $first_phase_no_term = $this->opportunityBuilder
            ->reset(owner: $admin->profile, owner_entity: $admin->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->getInstance();
        $last_phase_no_term = $first_phase_no_term->lastPhase;

        $app = App::i();
        $controller = $app->controller('opportunity');

        // Simula o contexto da página da lista: a fase como entidade
        // requisitada do controller pendurado no tema corrente.
        $url_data = new \ReflectionProperty($controller, '_urlData');
        $url_data->setAccessible(true);

        $previous_controller = $app->view->controller ?? null;
        $app->view->controller = $controller;

        $apply = function (int $phase_id) use ($app, $controller, $url_data): string {
            $url_data->setValue($controller, ['id' => $phase_id]);

            $headers = [];
            $select = 'id,number';
            $fields = [];

            // Mesma chamada do init.php da tabela: applyHook SEM binding.
            $app->applyHook('component(opportunity-registrations-table).additionalHeaders', [&$headers, &$select, &$fields]);

            return $select;
        };

        try {
            $select = $apply($last_phase->id);

            foreach (['executionTermDeadline', 'executionTermExempt', 'executionTermStatus', 'executionTermFile'] as $key) {
                $this->assertStringContainsString(
                    $key,
                    $select,
                    "O hook deve anexar {$key} ao @select da lista mesmo aplicado sem binding ao tema."
                );
            }

            $this->assertEquals(
                'id,number',
                $apply($last_phase_no_term->id),
                'Sem a exigência ativa na fase final, o hook não pode alterar o @select.'
            );
        } finally {
            $app->view->controller = $previous_controller;
        }
    }
}
