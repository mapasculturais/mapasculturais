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
 *     e terceiro.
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
     * Consulta a lista de inscritos da fase com as chaves virtuais do termo
     * (mesmo @select injetado pela coluna da tabela), devolvendo as linhas
     * indexadas pelo id da inscrição.
     *
     * @return array<int,array>
     */
    private function queryEnrichedRows(Opportunity $last_phase): array
    {
        $query = new ApiQuery(Registration::class, [
            '@select' => 'id,number,executionTermStatus,executionTermFile',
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
}
