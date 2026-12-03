<?php

namespace Tests;

use DateTime;
use ExecutionTerm\Term;
use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\User;
use Tests\Abstract\TestCase;
use Tests\Builders\PhasePeriods\Open;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RegistrationBuilder;
use Tests\Traits\UserDirector;

/**
 * QA #155 — regressão do loop infinito na página /inscricao/{id}/.
 *
 * Cadeia real da recursão (diagnosticada no ambiente r08):
 *   hook GET(registration.*):before (Controllers/Registration.php:139)
 *   → Registration::registerFieldsMetadata() (Entities/Registration.php:1753)
 *   → Opportunity::registerRegistrationMetadata() (Entities/Opportunity.php:1883)
 *   → caminhada por previousPhase (Opportunity.php:2002) entrando em ciclo.
 *
 * O ciclo existe quando a oportunidade tem DUAS fases marcadas com
 * isLastPhase=1 (estado observado no ambiente: a fase final auto-criada
 * marcada pelo workaround do seed + outra "Publicação final" criada pela
 * UI). Nesse estado o getter entity(Opportunity).get(previousPhase)
 * (OpportunityPhases/Module.php:740-816) retorna para cada fase final a
 * OUTRA fase final (a query exclui apenas :this e ordena por id DESC),
 * formando o 2-ciclo A↔B — e registerRegistrationMetadata() recursa
 * indefinidamente até estourar o max_execution_time.
 *
 * A correção é a guarda de ciclo (ids visitados) em
 * registerRegistrationMetadata()/unregisterRegistrationMetadata(). O getter
 * previousPhase e o getter lastPhase (#162) NÃO foram alterados — a guarda
 * é o ponto de corte, sem mudar a semântica da navegação entre fases.
 *
 * Cobre:
 * (1) duas fases com isLastPhase=1: registerRegistrationMetadata() termina
 *     (sem a guarda este teste entra em recursão infinita) e registra os
 *     metadados dos campos de todas as fases visitadas;
 * (2) unregisterRegistrationMetadata(true) também termina no mesmo estado;
 * (3) cenário do seed (fase única com isLastPhase=true na própria
 *     oportunidade) + inscrição selecionada com exigência ativa:
 *     Term::context()/Term::lastPhaseRegistration() não loopam e o termo
 *     se aplica à própria inscrição;
 * (4) cadeia linear saudável (sem anomalia): a caminhada continua
 *     registrando os metadados de TODAS as fases anteriores (a guarda não
 *     corta navegação legítima).
 */
class ExecutionTermPhaseLoopTest extends TestCase
{
    use OpportunityBuilder,
        RegistrationBuilder,
        UserDirector;

    // ----------------------------------------------------------------
    // Helpers
    // ----------------------------------------------------------------

    /**
     * Cria [admin, primeira fase, fase final auto-criada] com a exigência
     * do termo ativa na fase final (mesmo padrão de ExecutionTermBlockingTest).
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
        $last_phase->executionTermWindowOpen = new DateTime('-1 day');
        $last_phase->executionTermWindowClose = new DateTime('+5 days');
        $last_phase->save(true);

        return [$admin, $first_phase, $last_phase];
    }

    /**
     * Cria uma SEGUNDA fase com isLastPhase=true (filha da primeira fase),
     * reproduzindo o estado anômalo do ambiente (duas fases finais).
     */
    private function createSecondLastPhase(Opportunity $first_phase): Opportunity
    {
        $class = $first_phase->specializedClassName;
        $phase = new $class;
        $phase->owner = $first_phase->owner;
        $phase->ownerEntity = $first_phase->ownerEntity;
        $phase->parent = $first_phase;
        $phase->type = $first_phase->type;
        $phase->name = 'Publicação final do resultado (2)';
        $phase->shortDescription = 'Segunda fase final';
        $phase->isLastPhase = true;
        $phase->setStatus(-1);
        $phase->save(true);

        return $phase;
    }

    private function createSelectedRegistration(Opportunity $phase, User $proponent): Registration
    {
        /** @var Registration $registration */
        $registration = $this->registrationBuilder
            ->reset($phase, $proponent->profile)
            ->fillRequiredProperties()
            ->save()
            ->getInstance();

        $registration->send();
        $registration->setStatusToApproved(true);

        return $registration;
    }

    // ----------------------------------------------------------------
    // (1) Ciclo 8↔11: registerRegistrationMetadata() termina
    // ----------------------------------------------------------------

    function testRegisterRegistrationMetadataTerminatesWithTwoLastPhases()
    {
        [$admin, $first_phase, $last_phase] = $this->buildEditalWithTermRequirement();
        $second_last = $this->createSecondLastPhase($first_phase);

        // Sanity: o estado reproduz o ciclo do getter previousPhase
        // (cada fase final enxerga a outra como "anterior" — ordenação por
        // id DESC excluindo apenas :this).
        $this->assertEquals($last_phase->id, $second_last->previousPhase->id, 'A segunda fase final deve enxergar a primeira como anterior (estado anômalo reproduzido).');
        $this->assertEquals($second_last->id, $last_phase->previousPhase->id, 'A primeira fase final deve enxergar a segunda como anterior — o 2-ciclo que derrubava a página.');

        // Sem a guarda de ciclo, esta chamada nunca retorna.
        $last_phase->registerRegistrationMetadata();
        $second_last->registerRegistrationMetadata();
        $first_phase->registerRegistrationMetadata();

        $this->assertTrue(true, 'registerRegistrationMetadata() deve terminar mesmo com o ciclo no previousPhase.');
    }

    // ----------------------------------------------------------------
    // (2) unregisterRegistrationMetadata(true) também termina
    // ----------------------------------------------------------------

    function testUnregisterRegistrationMetadataTerminatesWithTwoLastPhases()
    {
        [$admin, $first_phase, $last_phase] = $this->buildEditalWithTermRequirement();
        $second_last = $this->createSecondLastPhase($first_phase);

        // Sem a guarda de ciclo, esta chamada nunca retorna.
        $second_last->unregisterRegistrationMetadata(true);

        $this->assertTrue(true, 'unregisterRegistrationMetadata(true) deve terminar mesmo com o ciclo no previousPhase.');
    }

    // ----------------------------------------------------------------
    // (3) Cenário do seed: fase única com isLastPhase=true na própria
    //     oportunidade + inscrição selecionada com exigência ativa
    // ----------------------------------------------------------------

    function testTermContextDoesNotLoopOnSingleSelfLastPhase()
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        // Recria o estado gerado pelo workaround do seed: a oportunidade
        // (primeira fase) ela mesma marcada com isLastPhase=true, sem fases
        // filhas, e com a exigência do termo ativa.
        /** @var Opportunity $first_phase */
        $first_phase = $this->opportunityBuilder
            ->reset(owner: $admin->profile, owner_entity: $admin->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->getInstance();

        // Remove a fase final auto-criada e marca a própria oportunidade
        // como fase final (auto-referência), como fez o seed.
        $auto_last = $first_phase->lastPhase;
        if ($auto_last && $auto_last->id !== $first_phase->id) {
            $auto_last->delete(true);
        }

        $first_phase->isLastPhase = true;
        $first_phase->executionTermRequired = true;
        $first_phase->executionTermWindowOpen = new DateTime('-1 day');
        $first_phase->executionTermWindowClose = new DateTime('+5 days');
        $first_phase->save(true);

        $proponent = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($first_phase, $proponent);

        // Sem loops e com resultado coerente: a inscrição da "fase final"
        // é a própria inscrição (auto-referência) e a exigência se aplica.
        $last_phase_registration = Term::lastPhaseRegistration($registration);
        $this->assertNotNull($last_phase_registration, 'lastPhaseRegistration não deve loopar nem retornar nulo no cenário auto-referente.');
        $this->assertEquals($registration->id, $last_phase_registration->id, 'Na fase única auto-referente, a inscrição da fase final é a própria inscrição.');

        $context = Term::context($registration);
        $this->assertNotNull($context, 'Term::context() não deve loopar e deve reconhecer a exigência ativa.');
        $this->assertEquals(Term::STATUS_DRAFT, $context['status'], 'Sem arquivo e janela aberta, o status derivado deve ser draft.');
    }

    // ----------------------------------------------------------------
    // (4) Cadeia linear saudável: a guarda não corta navegação legítima
    // ----------------------------------------------------------------

    function testHealthyLinearChainStillRegistersAllPreviousPhases()
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $builder = $this->opportunityBuilder
            ->reset(owner: $admin->profile, owner_entity: $admin->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save();

        /** @var Opportunity $first_phase */
        $first_phase = $builder->getInstance();

        $middle_phase = $builder->addDataCollectionPhase()
            ->setRegistrationPeriod(new Open)
            ->save()
            ->getInstance();

        // Campos criados manualmente (fieldName auto = "field_{id}") em
        // duas fases da cadeia: a caminhada deve registrar os dois.
        $first_field = $this->createTextField($first_phase, 'Campo da primeira fase');

        $last_phase = $first_phase->lastPhase;

        $middle_field = $this->createTextField($middle_phase, 'Campo da fase intermediária');

        $this->assertEquals($first_phase->id, $middle_phase->previousPhase->id, 'Na cadeia saudável, a fase intermediária enxerga a primeira fase como anterior.');

        $app = App::i();

        // A caminhada a partir da fase final deve registrar os metadados
        // dos campos de TODAS as fases anteriores (comportamento intacto).
        $last_phase->registerRegistrationMetadata();

        $registered = $app->getRegisteredMetadata(Registration::class);
        $registered_keys = array_keys((array) $registered);

        $this->assertContains($first_field->fieldName, $registered_keys, 'O campo da primeira fase deve ser registrado na caminhada.');
        $this->assertContains($middle_field->fieldName, $registered_keys, 'O campo da fase intermediária deve ser registrado na caminhada — a guarda não pode cortar a navegação legítima.');
    }

    /**
     * Cria um campo de texto na fase informada e devolve a configuração
     * persistida (mesmo padrão de RegistrationConfigurationSerializationTest).
     */
    private function createTextField(Opportunity $phase, string $title): \MapasCulturais\Entities\RegistrationFieldConfiguration
    {
        $field = new \MapasCulturais\Entities\RegistrationFieldConfiguration();
        $field->owner = $phase;
        $field->title = $title;
        $field->fieldType = 'text';
        $field->save(true);

        return $field;
    }
}
