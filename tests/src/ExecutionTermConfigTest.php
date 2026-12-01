<?php

namespace Tests;

use DateTime;
use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;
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
 *     no servidor pelo hook entity(Opportunity).save:before).
 */
class ExecutionTermConfigTest extends TestCase
{
    use OpportunityBuilder,
        RequestFactory,
        UserDirector;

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
}
