<?php

namespace Tests;

use DateTime;
use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Exceptions\Halt;
use Slim\Psr7\Response;
use Tests\Abstract\TestCase;
use Tests\Builders\PhasePeriods\Open;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RequestFactory;
use Tests\Traits\UserDirector;

/**
 * T1 do épico #149 (RF-A31): configuração da exigência do termo de execução
 * assinado na fase final da oportunidade (módulo ExecutionTerm).
 *
 * Cobre:
 * (a) save da fase com exigência ativa + janela completa persiste os metadados;
 * (b) exigência ativa sem janela completa falha com validação por campo
 *     (nível ORM e nível HTTP/PATCH, que é o caminho do autosave do toggle);
 * (c) desmarcar a exigência limpa os metadados salvos (a limpeza é garantida
 *     no servidor pelo hook entity(Opportunity).save:before);
 * (d) QA #154/#155: o documento-modelo (file group executionTermModel)
 *     aceita APENAS PDF — upload de não-PDF é rejeitado com 400 e a
 *     mensagem de tipo indexada pelo grupo.
 */
class ExecutionTermConfigTest extends TestCase
{
    use OpportunityBuilder,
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
     * Cria uma oportunidade simples e devolve [admin, fase final].
     */
    private function createLastPhase(): array
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $first_phase = $this->opportunityBuilder
            ->reset(owner: $admin->profile, owner_entity: $admin->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->getInstance();

        return [$admin, $first_phase->lastPhase];
    }

    private function reload(Opportunity $phase): Opportunity
    {
        $app = App::i();
        $id = $phase->id;
        $app->em->clear();

        return $app->repo('Opportunity')->find($id);
    }

    function testSaveWithRequirementAndCompleteWindowPersistsMetadata()
    {
        [$admin, $last_phase] = $this->createLastPhase();

        $open = new DateTime('+10 days');
        $close = new DateTime('+20 days');

        $last_phase->executionTermRequired = true;
        $last_phase->executionTermWindowOpen = $open;
        $last_phase->executionTermWindowClose = $close;
        $last_phase->executionTermBlocksProgression = true;

        $errors = $last_phase->validationErrors;
        $this->assertArrayNotHasKey('executionTermRequired', $errors, 'Com a janela completa, o toggle não deve ter erro de validação.');
        $this->assertArrayNotHasKey('executionTermWindowOpen', $errors, 'Com a janela completa, a abertura não deve ter erro de validação.');
        $this->assertArrayNotHasKey('executionTermWindowClose', $errors, 'Com a janela completa, o fechamento não deve ter erro de validação.');

        $last_phase->save(true);

        $reloaded = $this->reload($last_phase);

        $this->assertTrue($reloaded->executionTermRequired, 'A exigência deve estar persistida como ativa.');
        $this->assertInstanceOf(DateTime::class, $reloaded->executionTermWindowOpen, 'A abertura da janela deve ser desserializada como DateTime.');
        $this->assertInstanceOf(DateTime::class, $reloaded->executionTermWindowClose, 'O fechamento da janela deve ser desserializado como DateTime.');
        $this->assertEquals($open->format('Y-m-d H:i:s'), $reloaded->executionTermWindowOpen->format('Y-m-d H:i:s'), 'A abertura da janela deve persistir com data e hora.');
        $this->assertEquals($close->format('Y-m-d H:i:s'), $reloaded->executionTermWindowClose->format('Y-m-d H:i:s'), 'O fechamento da janela deve persistir com data e hora.');
        $this->assertTrue($reloaded->executionTermBlocksProgression, 'O bloqueio de progressão deve estar persistido como ativo.');
    }

    function testActiveRequirementWithoutWindowFailsValidation()
    {
        [$admin, $last_phase] = $this->createLastPhase();

        $last_phase->executionTermRequired = true;

        $errors = $last_phase->validationErrors;

        $this->assertArrayHasKey('executionTermRequired', $errors, 'Exigência ativa sem janela deve gerar erro no campo do toggle.');
        $this->assertArrayHasKey('executionTermWindowOpen', $errors, 'Exigência ativa sem abertura deve gerar erro no campo de abertura.');
        $this->assertArrayHasKey('executionTermWindowClose', $errors, 'Exigência ativa sem fechamento deve gerar erro no campo de fechamento.');

        // Caminho do autosave do componente: PATCH apenas com o toggle.
        // O PATCH_single só bloqueia por erros nos campos da requisição —
        // por isso o erro também é anexado ao executionTermRequired.
        $request = $this->requestFactory->PATCH_entity($last_phase, [
            'executionTermRequired' => true,
        ]);

        $this->assertStatus400($request, 'PATCH do toggle com janela incompleta deve falhar.');

        $body = json_decode((string) App::i()->response->getBody(), true);
        $this->assertArrayHasKey('executionTermRequired', $body['data'] ?? [], 'A resposta deve trazer o erro no campo do toggle.');

        $reloaded = $this->reload($last_phase);
        $this->assertNotTrue($reloaded->executionTermRequired, 'A exigência não deve ser persistida com a janela incompleta.');
    }

    function testDisablingRequirementClearsSavedMetadata()
    {
        [$admin, $last_phase] = $this->createLastPhase();

        $last_phase->executionTermRequired = true;
        $last_phase->executionTermWindowOpen = new DateTime('+10 days');
        $last_phase->executionTermWindowClose = new DateTime('+20 days');
        $last_phase->executionTermBlocksProgression = true;
        $last_phase->save(true);

        // Desmarcar o toggle (sem limpar os demais campos no cliente):
        // a limpeza é responsabilidade do servidor (save:before).
        $last_phase->executionTermRequired = false;
        $last_phase->save(true);

        $reloaded = $this->reload($last_phase);

        $this->assertFalse($reloaded->executionTermRequired, 'A exigência deve estar persistida como desativada.');
        $this->assertNull($reloaded->executionTermWindowOpen, 'Desativar a exigência deve limpar a abertura da janela.');
        $this->assertNull($reloaded->executionTermWindowClose, 'Desativar a exigência deve limpar o fechamento da janela.');
        $this->assertNotTrue($reloaded->executionTermBlocksProgression, 'Desativar a exigência deve limpar o bloqueio de progressão.');
    }

    /**
     * Simula o request de upload do documento-modelo (grupo
     * executionTermModel) na fase final, no padrão do
     * ExecutionTermUploadTest: $_FILES real + callAction + Halt.
     *
     * @return array{status: int, body: array|null}
     */
    private function uploadModel(Opportunity $last_phase, string $filename, string $content): array
    {
        $app = $this->app;

        $tmp_path = tempnam(sys_get_temp_dir(), 'term-model-upload-');
        file_put_contents($tmp_path, $content);
        $this->temporary_files[] = $tmp_path;

        $files_backup = $_FILES;
        $_FILES = [
            'executionTermModel' => [
                'error' => UPLOAD_ERR_OK,
                'name' => $filename,
                'type' => 'application/pdf',
                'tmp_name' => $tmp_path,
                'size' => strlen($content),
            ],
        ];

        $app->request = $this->requestFactory->mapasPOST('opportunity', 'upload', [$last_phase->id]);
        $app->response = new Response();

        try {
            $controller = $app->controller('opportunity');
            $controller->setRequestData(['id' => $last_phase->id]);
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
     * QA #154/#155: o documento-modelo aceita APENAS PDF. Upload de PNG
     * (mime detectado pelo conteúdo) deve ser rejeitado pela validação de
     * mime do file group — 400 com a mensagem de tipo indexada pelo grupo
     * e nenhum arquivo persistido. Um PDF válido continua aceito.
     */
    function testNonPdfModelDocumentIsRejectedWithPdfOnlyMessage()
    {
        [$admin, $last_phase] = $this->createLastPhase();

        $last_phase->executionTermRequired = true;
        $last_phase->executionTermWindowOpen = new DateTime('-1 day');
        $last_phase->executionTermWindowClose = new DateTime('+5 days');
        $last_phase->save(true);

        // PNG mínimo (1x1): o mime validado deriva do CONTEÚDO
        // (Utils::getMimeType), não da extensão nem do type do $_FILES.
        $png_content = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $png = $this->uploadModel($last_phase, 'modelo.png', $png_content);

        $this->assertEquals(400, $png['status'], 'Upload de PNG como documento-modelo deve ser rejeitado com 400.');
        $this->assertTrue((bool) ($png['body']['error'] ?? false), 'A resposta deve ser o JSON de erro do errorJson.');
        $this->assertStringContainsString(
            'PDF',
            (string) ($png['body']['data']['executionTermModel'] ?? ''),
            'A mensagem de tipo inválido deve deixar claro que apenas PDF é aceito.'
        );

        $reloaded = $this->reload($last_phase);
        $this->assertNull($reloaded->getFile('executionTermModel'), 'Com o tipo inválido, nenhum modelo pode ser persistido.');

        // Sanity: um PDF válido continua sendo aceito pelo mesmo grupo
        $pdf_content = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\nxref\n0 1\n0000000000 65535 f \ntrailer<</Size 1/Root 1 0 R>>\nstartxref\n0\n%%EOF\n";
        $pdf = $this->uploadModel($last_phase, 'modelo.pdf', $pdf_content);

        $this->assertEquals(200, $pdf['status'], 'Upload de PDF como documento-modelo deve continuar sendo aceito.');

        $reloaded = $this->reload($last_phase);
        $model = $reloaded->getFile('executionTermModel');
        $this->assertNotNull($model, 'O PDF válido deve estar persistido como documento-modelo.');
        $this->assertEquals('application/pdf', $model->mimeType, 'O documento-modelo persistido deve ser o PDF.');
    }
}
