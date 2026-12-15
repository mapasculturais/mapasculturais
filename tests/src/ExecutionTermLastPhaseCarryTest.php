<?php

namespace Tests;

use DateTime;
use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;
use Tests\Abstract\TestCase;
use Tests\Builders\PhasePeriods\Open;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\UserDirector;

/**
 * QA #154/#156 — a configuração do termo de execução sobrevive à recriação
 * da fase final.
 *
 * Cenário real (ambiente r08): a migração da plataforma "criando fases de
 * resultado final para as oportunidades existentes sem fase final"
 * (src/mc-updates.php) rodou no boot DEPOIS da cadeia ter sido estendida
 * com fase de execução + prestação final (tails sem isLastPhase), criando
 * uma SEGUNDA "Publicação final do resultado" sem desmarcar a anterior —
 * isLastPhase duplo. Nesse estado o getter allPhases descarta uma das
 * finais e a UI exibe a nova, vazia: "a configuração do termo sumiu".
 *
 * A correção (escopo da feature, sem tocar a mecânica de fases do core) é
 * o hook entity(Opportunity).insert:after →
 * ExecutionTerm\Module::carryTermConfigToNewLastPhase, que COPIA os
 * metadados executionTerm* e o documento-modelo da final anterior com a
 * exigência ativa para a final recém-criada.
 *
 * Cobre:
 * (1) segunda fase final criada numa cadeia com exigência ativa recebe a
 *     configuração (toggle, janela e bloqueio) e a fase de origem MANTÉM a
 *     config dela (cópia, não movimentação — as inscrições da origem
 *     continuam governadas por ela);
 * (2) o documento-modelo (file group executionTermModel) também é copiado,
 *     preservando o arquivo da origem;
 * (3) cadeia sem exigência ativa: nada é copiado (fluxo normal intacto);
 * (4) nova fase final que já nasce com config própria (ex.: importação)
 *     não é sobrescrita.
 */
class ExecutionTermLastPhaseCarryTest extends TestCase
{
    use OpportunityBuilder,
        UserDirector;

    /**
     * Cria [admin, primeira fase, fase final] com a exigência do termo
     * ativa na fase final (mesmo padrão de ExecutionTermPhaseLoopTest).
     */
    private function buildEditalWithTermRequirement(): array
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
        $last_phase->executionTermWindowOpen = new DateTime('2026-12-01 09:00:00');
        $last_phase->executionTermWindowClose = new DateTime('2026-12-20 23:59:00');
        $last_phase->executionTermBlocksProgression = true;
        $last_phase->save(true);

        return [$admin, $first_phase, $last_phase];
    }

    /**
     * Reproduz a criação da fase final pela migração da plataforma
     * (src/mc-updates.php): nova Opportunity filha com isLastPhase=true,
     * status de fase (-1), sem nenhum metadado do termo.
     */
    private function createSecondLastPhase(Opportunity $first_phase): Opportunity
    {
        $class = $first_phase->specializedClassName;
        $phase = new $class;
        $phase->owner = $first_phase->owner;
        $phase->ownerEntity = $first_phase->ownerEntity;
        $phase->parent = $first_phase;
        $phase->type = $first_phase->type;
        $phase->name = 'Publicação final do resultado';
        $phase->shortDescription = 'Fase final recriada';
        $phase->isLastPhase = true;
        $phase->setStatus(-1);
        $phase->save(true);

        return $phase;
    }

    private function reload(Opportunity $phase): Opportunity
    {
        $app = App::i();
        $id = $phase->id;
        $app->em->clear();

        return $app->repo('Opportunity')->find($id);
    }

    /**
     * Anexa um documento-modelo na fase (file group executionTermModel,
     * público e único) e devolve o File persistido.
     */
    private function attachModelFile(Opportunity $phase): \MapasCulturais\Entities\File
    {
        $content = "%PDF-1.4 fake model\n";
        $tmp_path = tempnam(sys_get_temp_dir(), 'term-model-') . '.pdf';
        file_put_contents($tmp_path, $content);

        $file_class = $phase->getFileClassName();
        $file = new $file_class([
            'error' => UPLOAD_ERR_OK,
            'name' => 'modelo-termo.pdf',
            'type' => 'application/pdf',
            'tmp_name' => $tmp_path,
            'size' => strlen($content),
        ]);
        $file->owner = $phase;
        $file->group = 'executionTermModel';
        $file->description = 'Modelo do termo de execução';
        $file->save(true);

        return $file;
    }

    // ----------------------------------------------------------------
    // (1) Config copiada para a nova fase final; origem mantém a dela
    // ----------------------------------------------------------------

    function testTermConfigIsCarriedToNewLastPhase()
    {
        [$admin, $first_phase, $last_phase] = $this->buildEditalWithTermRequirement();

        $second_last = $this->createSecondLastPhase($first_phase);
        $reloaded_new = $this->reload($second_last);

        $this->assertTrue($reloaded_new->executionTermRequired, 'A nova fase final deve receber a exigência ativa.');
        $this->assertInstanceOf(DateTime::class, $reloaded_new->executionTermWindowOpen, 'A nova fase final deve receber a abertura da janela.');
        $this->assertInstanceOf(DateTime::class, $reloaded_new->executionTermWindowClose, 'A nova fase final deve receber o fechamento da janela.');
        $this->assertEquals('2026-12-01 09:00:00', $reloaded_new->executionTermWindowOpen->format('Y-m-d H:i:s'), 'A abertura copiada deve ser igual à da fase de origem.');
        $this->assertEquals('2026-12-20 23:59:00', $reloaded_new->executionTermWindowClose->format('Y-m-d H:i:s'), 'O fechamento copiado deve ser igual ao da fase de origem.');
        $this->assertTrue($reloaded_new->executionTermBlocksProgression, 'A nova fase final deve receber o bloqueio de progressão ativo.');

        // Cópia, não movimentação: a fase de origem mantém a própria config
        // (as inscrições dela continuam governadas por ela — Term::applies
        // lê a oportunidade da própria inscrição).
        $reloaded_source = $this->reload($last_phase);
        $this->assertTrue($reloaded_source->executionTermRequired, 'A fase de origem deve manter a exigência ativa.');
        $this->assertEquals('2026-12-20 23:59:00', $reloaded_source->executionTermWindowClose->format('Y-m-d H:i:s'), 'A fase de origem deve manter o fechamento da janela.');
        $this->assertTrue($reloaded_source->executionTermBlocksProgression, 'A fase de origem deve manter o bloqueio de progressão.');
    }

    // ----------------------------------------------------------------
    // (2) Documento-modelo copiado, original preservado
    // ----------------------------------------------------------------

    function testModelFileIsCarriedToNewLastPhase()
    {
        [$admin, $first_phase, $last_phase] = $this->buildEditalWithTermRequirement();

        $model = $this->attachModelFile($last_phase);

        $second_last = $this->createSecondLastPhase($first_phase);
        $reloaded_new = $this->reload($second_last);

        $copied = $reloaded_new->getFile('executionTermModel');
        $this->assertNotNull($copied, 'A nova fase final deve receber o documento-modelo.');
        $this->assertEquals('modelo-termo.pdf', $copied->name, 'O documento-modelo copiado deve preservar o nome.');
        $this->assertNotEquals($model->id, $copied->id, 'A cópia deve ser um novo registro de arquivo.');
        $this->assertTrue(is_file($copied->path), 'O arquivo físico da cópia deve existir.');

        $reloaded_source = $this->reload($last_phase);
        $original = $reloaded_source->getFile('executionTermModel');
        $this->assertNotNull($original, 'A fase de origem deve manter o documento-modelo.');
        $this->assertTrue(is_file($original->path), 'O arquivo físico original deve ser preservado (o storage faz rename do tmp).');
    }

    // ----------------------------------------------------------------
    // (3) Cadeia sem exigência ativa: nada é copiado
    // ----------------------------------------------------------------

    function testNothingIsCarriedWhenChainHasNoTermConfig()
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

        // A fase final auto-criada na criação da oportunidade já passou
        // pelo hook sem config alguma na cadeia — não pode ter recebido nada.
        $auto_last = $this->reload($first_phase->lastPhase);
        $this->assertNotTrue($auto_last->executionTermRequired, 'A fase final auto-criada (fluxo normal) não pode ter exigência ativa.');
        $this->assertNull($auto_last->executionTermWindowOpen, 'A fase final auto-criada (fluxo normal) não pode ter abertura de janela.');

        // reload() faz em->clear(): reencontra a primeira fase para não
        // usar referências destacadas na criação da segunda fase final.
        $first_phase = $this->reload($first_phase);

        $second_last = $this->createSecondLastPhase($first_phase);
        $reloaded_new = $this->reload($second_last);

        $this->assertNotTrue($reloaded_new->executionTermRequired, 'Sem exigência ativa na cadeia, a nova fase final não pode receber a exigência.');
        $this->assertNull($reloaded_new->executionTermWindowOpen, 'Sem config na cadeia, a nova fase final não pode receber abertura de janela.');
        $this->assertNull($reloaded_new->executionTermWindowClose, 'Sem config na cadeia, a nova fase final não pode receber fechamento de janela.');
        $this->assertNotTrue($reloaded_new->executionTermBlocksProgression, 'Sem config na cadeia, a nova fase final não pode receber bloqueio de progressão.');
        $this->assertNull($reloaded_new->getFile('executionTermModel'), 'Sem modelo na cadeia, a nova fase final não pode receber documento-modelo.');
    }

    // ----------------------------------------------------------------
    // (4) Nova fase final com config própria não é sobrescrita
    // ----------------------------------------------------------------

    function testNewLastPhaseWithOwnConfigIsNotOverwritten()
    {
        [$admin, $first_phase, $last_phase] = $this->buildEditalWithTermRequirement();

        // Simula uma importação/criação que já traz a config no payload.
        $class = $first_phase->specializedClassName;
        $phase = new $class;
        $phase->owner = $first_phase->owner;
        $phase->ownerEntity = $first_phase->ownerEntity;
        $phase->parent = $first_phase;
        $phase->type = $first_phase->type;
        $phase->name = 'Publicação final do resultado';
        $phase->shortDescription = 'Fase final importada com config própria';
        $phase->isLastPhase = true;
        $phase->executionTermRequired = true;
        $phase->executionTermWindowOpen = new DateTime('2027-01-05 08:00:00');
        $phase->executionTermWindowClose = new DateTime('2027-02-05 18:00:00');
        $phase->executionTermBlocksProgression = false;
        $phase->setStatus(-1);
        $phase->save(true);

        $reloaded = $this->reload($phase);

        $this->assertEquals('2027-01-05 08:00:00', $reloaded->executionTermWindowOpen->format('Y-m-d H:i:s'), 'A config própria da nova fase final não pode ser sobrescrita pela cópia.');
        $this->assertEquals('2027-02-05 18:00:00', $reloaded->executionTermWindowClose->format('Y-m-d H:i:s'), 'A config própria da nova fase final não pode ser sobrescrita pela cópia.');
        $this->assertNotTrue($reloaded->executionTermBlocksProgression, 'O bloqueio de progressão da config própria (desligado) não pode ser sobrescrito pela cópia.');
    }
}
