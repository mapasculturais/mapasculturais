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
use Slim\Psr7\Response;
use Tests\Abstract\TestCase;
use Tests\Builders\PhasePeriods\Open;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RegistrationBuilder;
use Tests\Traits\RequestFactory;
use Tests\Traits\UserDirector;

/**
 * T2 do épico #149 (RF-A32 + regra de desseleção): envio do termo de
 * execução assinado pelo proponente na inscrição selecionada da fase final
 * (módulo ExecutionTerm).
 *
 * Cobre:
 * (1) upload dentro do prazo pelo dono da inscrição — que não possui
 *     permissão nativa de modify (inscrição fora de rascunho) — aceito via
 *     grant request-scoped (ADR-0022), com renomeação do arquivo (ADR-0020);
 * (2) upload fora do prazo vigente recusado com 403 e mensagem de prazo
 *     encerrado, bloqueado no hook de rota;
 * (3) o grant não habilita PUT/edição da inscrição fora do request de upload;
 * (4) o arquivo é privado e invisível a terceiros (dono e @control acessam);
 * (5) substituição do arquivo dentro do prazo (grupo unique);
 * (6) inscrição não selecionada não tem a exigência (Term::status/context
 *     retornam null);
 * (7) QA #154/#155: o grupo executionTerm aceita APENAS PDF — upload de
 *     .png/.docx dentro do prazo é rejeitado com 400 e a mensagem de tipo
 *     indexada pelo grupo.
 */
class ExecutionTermUploadTest extends TestCase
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
     * Conteúdo mínimo com assinatura PDF para o finfo detectar
     * application/pdf (grupo executionTerm exige mime de documento).
     */
    private function pdfContent(): string
    {
        return "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\nxref\n0 1\n0000000000 65535 f \ntrailer<</Size 1/Root 1 0 R>>\nstartxref\n0\n%%EOF\n";
    }

    /**
     * PNG mínimo (1x1) para o finfo detectar image/png — o mime validado
     * pelo file group deriva do CONTEÚDO (Utils::getMimeType), não da
     * extensão nem do type do $_FILES.
     */
    private function pngContent(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    }

    /**
     * Simula o request completo de upload (route hook + canUser + save) do
     * grupo executionTerm para a inscrição, no padrão do
     * UploadPostSizeLimitTest: $_FILES real + callAction + Halt.
     *
     * @return array{status: int, body: array|null}
     */
    private function uploadTerm(Registration $registration, string $filename = 'termo.pdf', ?string $content = null): array
    {
        $app = $this->app;
        $content = $content ?? $this->pdfContent();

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
        }

        $body = $app->response->getBody();
        $body->rewind();

        return [
            'status' => $app->response->getStatusCode(),
            'body' => json_decode($body->getContents(), true),
        ];
    }

    /**
     * O grant é request-scoped (estático que morre com o processo PHP-FPM).
     * Nos testes, vários "requests" dividem o mesmo processo, então o reset
     * explícito simula a fronteira de request.
     */
    private function resetUploadGrant(): void
    {
        UploadGrant::reset();
    }

    function testUploadWithinDeadlineByOwnerWithoutNativePermissionIsAccepted()
    {
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-1 day'), new DateTime('+5 days'));
        $proponent = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $proponent);

        $this->login($proponent);

        // Dono de inscrição selecionada não tem permissão nativa de modify
        $this->assertFalse($registration->canUser('modify', $proponent), 'A inscrição selecionada não deve ser editável pelo dono.');

        $response = $this->uploadTerm($registration);

        $this->assertEquals(200, $response['status'], 'Upload dentro do prazo pelo dono deve ser aceito.');

        $uploaded = $response['body'][Term::GROUP] ?? null;
        $this->assertNotNull($uploaded, 'A resposta deve trazer o arquivo enviado no grupo executionTerm.');
        $this->assertMatchesRegularExpression(
            sprintf('/^%s - [a-f0-9]+ - termo-execucao\.pdf$/', preg_quote($registration->number, '/')),
            $uploaded['name'],
            'O arquivo deve ser renomeado para "{number} - {uniqid} - termo-execucao.{ext}".'
        );

        $reloaded = $this->reload($registration);

        $file = Term::file($reloaded);
        $this->assertNotNull($file, 'O arquivo do termo deve estar persistido na inscrição.');
        $this->assertEquals(Term::STATUS_PENDING, Term::status($reloaded), 'Com o arquivo presente, o status derivado deve ser pendente.');
        $this->assertTrue((bool) $file->private, 'O arquivo do termo deve ser privado.');
    }

    function testUploadOutsideDeadlineIsForbiddenWithDeadlineMessage()
    {
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-10 days'), new DateTime('-1 day'));
        $proponent = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $proponent);

        $this->login($proponent);

        $response = $this->uploadTerm($registration);

        $this->assertEquals(403, $response['status'], 'Upload fora do prazo vigente deve ser recusado com 403.');
        $this->assertStringContainsString(
            'prazo para envio do termo de execução encerrou',
            (string) ($response['body']['data'] ?? ''),
            'A resposta deve trazer a mensagem de prazo encerrado.'
        );

        $reloaded = $this->reload($registration);
        $this->assertNull(Term::file($reloaded), 'Fora do prazo, o arquivo não pode ser persistido.');
        $this->assertEquals(Term::STATUS_MISSED, Term::status($reloaded), 'Sem arquivo e com prazo fechado, o status derivado deve ser "perdeu prazo".');
    }

    function testGrantDoesNotEnableEditingTheRegistration()
    {
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-1 day'), new DateTime('+5 days'));
        $proponent = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $proponent);

        $this->login($proponent);

        $response = $this->uploadTerm($registration);
        $this->assertEquals(200, $response['status'], 'Upload dentro do prazo pelo dono deve ser aceito.');

        // Fronteira de request: o grant não existe fora do request de upload
        $this->resetUploadGrant();

        $this->assertFalse($registration->canUser('modify', $proponent), 'Após o request de upload, o dono não pode ter permissão de modify.');

        $request = $this->requestFactory->PATCH_entity($registration, ['projectName' => 'Nome alterado pelo grant']);
        $this->assertStatus403($request, 'O grant do upload não pode habilitar PATCH/edição da inscrição.');

        $reloaded = $this->reload($registration);
        $this->assertNotEquals('Nome alterado pelo grant', $reloaded->projectName, 'A inscrição não pode ter sido alterada pelo PATCH.');
    }

    function testTermFileIsPrivateAndInvisibleToThirdParties()
    {
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-1 day'), new DateTime('+5 days'));
        $proponent = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $proponent);

        $this->login($proponent);
        $response = $this->uploadTerm($registration);
        $this->assertEquals(200, $response['status'], 'Upload dentro do prazo pelo dono deve ser aceito.');

        $file = Term::file($this->reload($registration));
        $this->assertNotNull($file, 'O arquivo do termo deve estar persistido.');

        // Terceiro aleatório não acessa o arquivo privado
        $stranger = $this->userDirector->createUser();
        $this->assertFalse($file->canUser('view', $stranger), 'Terceiros não podem visualizar o arquivo privado do termo.');

        // Dono acessa o próprio termo
        $this->assertTrue($file->canUser('view', $proponent), 'O dono da inscrição deve visualizar o próprio termo.');

        // Gestor com @control acessa
        $this->assertTrue($file->canUser('view', $admin), 'Gestor com @control deve visualizar o termo.');
    }

    function testReplacementWithinDeadlineReplacesThePreviousFile()
    {
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-1 day'), new DateTime('+5 days'));
        $proponent = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $proponent);

        $this->login($proponent);

        $first = $this->uploadTerm($registration);
        $this->assertEquals(200, $first['status'], 'Primeiro upload deve ser aceito.');

        $second = $this->uploadTerm($registration);
        $this->assertEquals(200, $second['status'], 'Substituição dentro do prazo deve ser aceita.');

        $app = App::i();
        $reloaded = $this->reload($registration);
        $files = $app->repo('RegistrationFile')->findBy(['owner' => $reloaded, 'group' => Term::GROUP]);

        $this->assertCount(1, $files, 'O grupo unique deve manter apenas o arquivo mais recente.');
        $this->assertEquals($second['body'][Term::GROUP]['id'], $files[0]->id, 'O arquivo mantido deve ser o da substituição.');
        $this->assertNotEquals($first['body'][Term::GROUP]['id'], $files[0]->id, 'O arquivo original deve ter sido substituído.');
    }

    /**
     * Retrabalho QA (#155, achado 1): o proponente recebia "Não foi possível
     * salvar o arquivo" ao enviar o termo. A causa raiz no ambiente era o
     * diretório do storage privado criado por processo CLI como root
     * (root-owned), que impedia o PHP do servidor web de criar o subdiretório
     * da inscrição (Storage/FileSystem.php:56-58 — mkdir falha → SaveFileError).
     *
     * Este teste trava o CONTRATO da falha de escrita no storage: simula o
     * diretório alvo indisponível (um arquivo regular no caminho do diretório
     * `registration/{id}` faz o mkdir falhar independentemente de usuário/
     * permissão) e garante que a resposta é 400 com o JSON de erro por grupo
     * — e não 500 ou uma página HTML de erro —, mantendo a inscrição sem
     * arquivo persistido.
     */
    function testStorageWriteFailureReturnsJsonErrorAndDoesNotPersistFile()
    {
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-1 day'), new DateTime('+5 days'));
        $proponent = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $proponent);

        $this->login($proponent);

        // Bloqueia a criação do diretório do storage privado da inscrição:
        // um ARQUIVO no caminho `registration/{id}` faz is_dir() falhar e o
        // mkdir(..., recursive) retornar false (mesmo efeito do diretório
        // root-owned do incidente), disparando o SaveFileError.
        $registration_dir = PRIVATE_FILES_PATH . 'registration';
        $blocker = $registration_dir . '/' . $registration->id;
        $created_parent = !is_dir($registration_dir);
        if ($created_parent) {
            mkdir($registration_dir, 0775, true);
        }
        file_put_contents($blocker, 'not a dir');
        $this->temporary_files[] = $blocker;

        try {
            $response = $this->uploadTerm($registration);
        } finally {
            if (is_file($blocker)) {
                unlink($blocker);
            }
            if ($created_parent && is_dir($registration_dir)) {
                rmdir($registration_dir);
            }
        }

        $this->assertEquals(400, $response['status'], 'Falha de escrita no storage deve responder 400 (erro de negócio), não 500.');
        $this->assertTrue((bool) ($response['body']['error'] ?? false), 'A resposta deve ser o JSON de erro do errorJson.');
        $this->assertStringContainsString(
            'Não foi possível salvar o arquivo',
            (string) ($response['body']['data'][Term::GROUP] ?? ''),
            'O erro deve vir indexado pelo grupo executionTerm, exibível pelo componente.'
        );

        $reloaded = $this->reload($registration);
        $this->assertNull(Term::file($reloaded), 'Com a falha de escrita, nenhum arquivo pode ser persistido.');
        $this->assertEquals(Term::STATUS_DRAFT, Term::status($reloaded), 'Sem arquivo e com prazo aberto, o status derivado permanece rascunho.');
    }

    /**
     * QA #154/#155: o grupo executionTerm aceita APENAS PDF. Upload de
     * .png e .docx dentro do prazo (com o grant do dono já concedido pela
     * guarda de rota) deve ser rejeitado pela validação de mime do file
     * group — 400 com a mensagem de tipo indexada pelo grupo e nenhum
     * arquivo persistido.
     */
    function testNonPdfUploadIsRejectedWithPdfOnlyMessage()
    {
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-1 day'), new DateTime('+5 days'));
        $proponent = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $proponent);

        $this->login($proponent);

        // PNG detectado pelo conteúdo (image/png)
        $png = $this->uploadTerm($registration, 'termo.png', $this->pngContent());

        $this->assertEquals(400, $png['status'], 'Upload de PNG deve ser rejeitado com 400.');
        $this->assertTrue((bool) ($png['body']['error'] ?? false), 'A resposta deve ser o JSON de erro do errorJson.');
        $this->assertStringContainsString(
            'PDF',
            (string) ($png['body']['data'][Term::GROUP] ?? ''),
            'A mensagem de tipo inválido deve deixar claro que apenas PDF é aceito.'
        );

        // DOCX: o finfo detecta o container ZIP (application/zip)
        $docx = $this->uploadTerm($registration, 'termo.docx', "PK\x03\x04" . str_repeat("\x00", 64));

        $this->assertEquals(400, $docx['status'], 'Upload de DOCX deve ser rejeitado com 400.');
        $this->assertStringContainsString(
            'PDF',
            (string) ($docx['body']['data'][Term::GROUP] ?? ''),
            'A mensagem de tipo inválido deve deixar claro que apenas PDF é aceito.'
        );

        // Sanity: um PDF válido continua sendo aceito pelo mesmo grupo
        $pdf = $this->uploadTerm($registration);
        $this->assertEquals(200, $pdf['status'], 'Upload de PDF deve continuar sendo aceito.');

        $reloaded = $this->reload($registration);
        $file = Term::file($reloaded);
        $this->assertNotNull($file, 'O PDF válido deve estar persistido.');
        $this->assertEquals('application/pdf', $file->mimeType, 'O arquivo persistido deve ser o PDF.');
    }

    function testNotSelectedRegistrationHasNoTermRequirement()
    {
        [$admin, $last_phase] = $this->createLastPhase(new DateTime('-1 day'), new DateTime('+5 days'));
        $proponent = $this->userDirector->createUser();

        // Inscrição enviada mas NÃO selecionada (status 1)
        $registration = $this->registrationBuilder
            ->reset($last_phase, $proponent->profile)
            ->fillRequiredProperties()
            ->send()
            ->getInstance();

        $this->assertFalse(Term::applies($registration), 'Inscrição não selecionada não pode estar sob a exigência.');
        $this->assertNull(Term::status($registration), 'Inscrição não selecionada não deve ter status do termo.');
        $this->assertNull(Term::context($registration), 'Inscrição não selecionada não deve ter contexto do termo (cartão não exibido).');

        // Desseleção pós-envio: a exigência deixa de se aplicar e o arquivo
        // permanece como histórico
        $selected = $this->createSelectedRegistration($last_phase, $proponent);
        $this->login($proponent);
        $response = $this->uploadTerm($selected);
        $this->assertEquals(200, $response['status'], 'Upload dentro do prazo pelo dono deve ser aceito.');

        $this->login($admin);
        $selected->setStatusToNotApproved(true);

        $reloaded = $this->reload($selected);
        $this->assertFalse(Term::applies($reloaded), 'Desselecionada, a exigência deixa de se aplicar.');
        $this->assertNull(Term::status($reloaded), 'Desselecionada não deve ter status do termo.');
        $this->assertNull(Term::context($reloaded), 'Desselecionada não deve exibir o cartão do termo.');
        $this->assertNotNull(Term::file($reloaded), 'Desselecionada pós-envio mantém o arquivo como histórico.');
    }
}
