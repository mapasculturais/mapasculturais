<?php

namespace Test;

use MapasCulturais\App;
use MapasCulturais\Entities\EvaluationMethodConfiguration;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\RegistrationEvaluation;
use MapasCulturais\Exceptions\PermissionDenied;
use Tests\Abstract\TestCase;
use Tests\Builders\PhasePeriods\ConcurrentEndingAfter;
use Tests\Builders\PhasePeriods\Open;
use Tests\Enums\EvaluationMethods;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RegistrationDirector;
use Tests\Traits\UserDirector;

class EvaluationCriteriaDeletionTest extends TestCase
{
    use OpportunityBuilder,
        RegistrationDirector,
        UserDirector;

    private function getDistributedValuerNames($opportunity, Registration $registration): array
    {
        $valuer_user_ids = array_keys($registration->valuers);
        $valuer_names = [];

        $committee_relations = $opportunity->evaluationMethodConfiguration->getAgentRelationsGrouped()['Comissão'] ?? [];
        foreach ($committee_relations as $relation) {
            if (in_array($relation->agent->user->id, $valuer_user_ids)) {
                $valuer_names[] = $relation->agent->name;
            }
        }

        return $valuer_names;
    }

    private function setupTechnicalPhaseWithTwoCriteria(): array
    {
        $owner = $this->userDirector->createUser();
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $app = App::i();
        $app->disableAccessControl();

        $evaluation_phase_builder = $this->opportunityBuilder
            ->reset(owner: $owner->profile, owner_entity: $owner->profile)
            ->fillRequiredProperties()
            ->save()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->addEvaluationPhase(EvaluationMethods::technical)
                ->setEvaluationPeriod(new ConcurrentEndingAfter)
                ->setCommitteeValuersPerRegistration('Comissão', 1)
                ->save()
                ->config()
                    ->addSection('sec1', 'Seção 1')
                    ->addCriterion('cri1', 'sec1', 'Critério 1', 0, 10, 1)
                    ->addCriterion('cri2', 'sec1', 'Critério 2', 0, 10, 1)
                    ->done()
                ->save()
                ->addValuers(1, 'Comissão');

        $opportunity = $evaluation_phase_builder->done()->getInstance();
        $config = $opportunity->evaluationMethodConfiguration;

        $registration = $this->registrationDirector->createSentRegistration($opportunity, data: []);
        $config->redistributeCommitteeRegistrations();
        $registration = $registration->refreshed();

        $app->enableAccessControl();

        return [$evaluation_phase_builder, $config, $registration, $owner, $admin];
    }

    private function setupQualificationPhaseWithTwoCriteria(): array
    {
        $owner = $this->userDirector->createUser();
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $app = App::i();
        $app->disableAccessControl();

        $evaluation_phase_builder = $this->opportunityBuilder
            ->reset(owner: $owner->profile, owner_entity: $owner->profile)
            ->fillRequiredProperties()
            ->save()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->addEvaluationPhase(EvaluationMethods::qualification)
                ->setEvaluationPeriod(new ConcurrentEndingAfter)
                ->setCommitteeValuersPerRegistration('Comissão', 1)
                ->save()
                ->config()
                    ->addSection('sec1', 'Seção 1')
                    ->addCriterion('cri1', 'sec1', 'Critério 1')
                    ->addCriterion('cri2', 'sec1', 'Critério 2')
                    ->done()
                ->save()
                ->addValuers(1, 'Comissão');

        $opportunity = $evaluation_phase_builder->done()->getInstance();
        $config = $opportunity->evaluationMethodConfiguration;

        $registration = $this->registrationDirector->createSentRegistration($opportunity, data: []);
        $config->redistributeCommitteeRegistrations();
        $registration = $registration->refreshed();

        $app->enableAccessControl();

        return [$evaluation_phase_builder, $config, $registration, $owner, $admin];
    }

    private function removeCriterionFromConfig(EvaluationMethodConfiguration $config, string $criterion_id): void
    {
        $config = $config->refreshed();
        $config->criteria = array_values(array_filter(
            (array) $config->criteria,
            fn($criterion) => $criterion->id !== $criterion_id
        ));
        $config->save(true);
    }

    private function getEvaluationPhaseByType(Opportunity $first_phase, string $type_id): Opportunity
    {
        foreach ($first_phase->allPhases as $phase) {
            $emc = $phase->evaluationMethodConfiguration;
            if ($emc && $emc->type->id === $type_id) {
                return $phase;
            }
        }

        $this->fail("Fase de avaliação “{$type_id}” não encontrada.");
    }

    /**
     * Edital com fase documental + técnica; avaliação só na documental (regressão ES #2679/2681).
     *
     * @return array{Opportunity, EvaluationMethodConfiguration, EvaluationMethodConfiguration, object, object}
     */
    private function setupDocumentaryAndTechnicalPhasesWithDocumentaryEvaluation(): array
    {
        $owner = $this->userDirector->createUser();
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $app = App::i();
        $app->disableAccessControl();

        $this->opportunityBuilder
            ->reset(owner: $owner->profile, owner_entity: $owner->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->addEvaluationPhase(EvaluationMethods::documentary)
                ->setEvaluationPeriod(new ConcurrentEndingAfter)
                ->save()
                ->done()
            ->addEvaluationPhase(EvaluationMethods::technical)
                ->setEvaluationPeriod(new ConcurrentEndingAfter)
                ->setCommitteeValuersPerRegistration('Comissão', 1)
                ->save()
                ->config()
                    ->addSection('sec1', 'Seção 1')
                    ->addCriterion('cri1', 'sec1', 'Critério 1', 0, 10, 1)
                    ->addCriterion('cri2', 'sec1', 'Critério 2', 0, 10, 1)
                    ->done()
                ->save()
                ->addValuers(1, 'Comissão')
            ->done()
            ->save()
            ->refresh();

        $first_phase = $this->opportunityBuilder->getInstance();
        $documentary_phase = $this->getEvaluationPhaseByType($first_phase, 'documentary');
        $technical_phase = $this->getEvaluationPhaseByType($first_phase, 'technical');
        $documentary_config = $documentary_phase->evaluationMethodConfiguration;
        $technical_config = $technical_phase->evaluationMethodConfiguration;

        $registration_first = $this->registrationDirector->createSentRegistration($first_phase, data: []);
        $documentary_phase->syncRegistrations([$registration_first]);
        $this->processJobs();

        $documentary_registration = $app->repo('Registration')->findOneBy([
            'opportunity' => $documentary_phase,
            'number' => $registration_first->number,
        ]);
        $this->assertInstanceOf(Registration::class, $documentary_registration);

        $app->conn->executeStatement(
            'INSERT INTO registration_evaluation (id, registration_id, user_id, status, evaluation_data, is_tiebreaker, create_timestamp)
             VALUES (nextval(\'registration_evaluation_id_seq\'), :registration_id, :user_id, :status, :evaluation_data::json, false, NOW())',
            [
                'registration_id' => $documentary_registration->id,
                'user_id' => $admin->id,
                'status' => RegistrationEvaluation::STATUS_DRAFT,
                'evaluation_data' => '[]',
            ]
        );

        $app->enableAccessControl();

        return [$first_phase, $documentary_config, $technical_config, $owner, $admin];
    }

    function testGestorCanDeleteTechnicalCriterionWhenOnlyDocumentaryPhaseHasEvaluations(): void
    {
        [$first_phase, $documentary_config, $technical_config, $owner] = $this->setupDocumentaryAndTechnicalPhasesWithDocumentaryEvaluation();

        $documentary_config = $documentary_config->refreshed();
        $technical_config = $technical_config->refreshed();

        $this->assertTrue(
            $documentary_config->hasStartedEvaluations(),
            'A fase documental deve registrar avaliações iniciadas'
        );
        $this->assertFalse(
            $technical_config->hasStartedEvaluations(),
            'A fase técnica não deve herdar avaliações da fase documental'
        );

        $this->login($owner);

        $this->removeCriterionFromConfig($technical_config, 'cri2');

        $remaining_ids = array_map(
            fn($criterion) => $criterion->id,
            (array) $technical_config->refreshed()->criteria
        );
        $this->assertSame(['cri1'], $remaining_ids);
        $this->assertTrue($first_phase->canUser('@control', $owner));
    }

    function testHasStartedEvaluationsDetectsDraftEvaluation(): void
    {
        [$evaluation_phase_builder, $config, $registration, $owner, $admin] = $this->setupTechnicalPhaseWithTwoCriteria();

        $this->assertFalse($config->hasStartedEvaluations());

        $this->login($admin);
        $valuer_name = $this->getDistributedValuerNames($config->opportunity, $registration)[0];

        $evaluation_phase_builder->withValuer('Comissão', $valuer_name)
            ->evaluation($registration)
                ->setCriterionScore('cri1', 5.0)
                ->save()
                ->done();

        $this->assertTrue($config->refreshed()->hasStartedEvaluations());
    }

    function testNonAdminCannotDeleteTechnicalCriterionWithStartedEvaluation(): void
    {
        [$evaluation_phase_builder, $config, $registration, $owner, $admin] = $this->setupTechnicalPhaseWithTwoCriteria();
        $this->login($admin);
        $valuer_name = $this->getDistributedValuerNames($config->opportunity, $registration)[0];

        $evaluation_phase_builder->withValuer('Comissão', $valuer_name)
            ->evaluation($registration)
                ->setCriterionScore('cri1', 8.0)
                ->setCriterionScore('cri2', 2.0)
                ->save()
                ->done();

        $this->login($owner);

        $this->assertException(PermissionDenied::class, function () use ($config) {
            $this->removeCriterionFromConfig($config, 'cri2');
        });
    }

    function testAdminDeletesTechnicalCriterionAndRemovesFromEvaluations(): void
    {
        [$evaluation_phase_builder, $config, $registration, $owner, $admin] = $this->setupTechnicalPhaseWithTwoCriteria();
        $this->login($admin);
        $valuer_name = $this->getDistributedValuerNames($config->opportunity, $registration)[0];

        $evaluation_phase_builder->withValuer('Comissão', $valuer_name)
            ->evaluation($registration)
                ->setCriterionScore('cri1', 8.0)
                ->setCriterionScore('cri2', 2.0)
                ->save()
                ->send()
                ->done();

        $this->login($admin);

        $this->removeCriterionFromConfig($config, 'cri2');

        $evaluation = App::i()->repo('RegistrationEvaluation')->findOneBy(['registration' => $registration]);
        $data = (array) $evaluation->evaluationData;

        $this->assertArrayNotHasKey('cri2', $data, 'Critério removido deve sair do evaluation_data');
        $this->assertEquals('8', (string) $evaluation->result, 'Resultado deve considerar apenas critérios restantes');
        $this->assertEquals('8.00', (string) $registration->refreshed()->consolidatedResult);
    }

    function testNonAdminCannotDeleteQualificationCriterionWithStartedEvaluation(): void
    {
        [$evaluation_phase_builder, $config, $registration, $owner, $admin] = $this->setupQualificationPhaseWithTwoCriteria();
        $this->login($admin);
        $valuer_name = $this->getDistributedValuerNames($config->opportunity, $registration)[0];

        $evaluation_phase_builder->withValuer('Comissão', $valuer_name)
            ->evaluation($registration)
                ->setQualified('cri1')
                ->setQualified('cri2')
                ->save()
                ->done();

        $this->login($owner);

        $this->assertException(PermissionDenied::class, function () use ($config) {
            $this->removeCriterionFromConfig($config, 'cri2');
        });
    }

    function testAdminDeletesQualificationCriterionAndRemovesFromEvaluations(): void
    {
        [$evaluation_phase_builder, $config, $registration, $owner, $admin] = $this->setupQualificationPhaseWithTwoCriteria();
        $this->login($admin);
        $valuer_name = $this->getDistributedValuerNames($config->opportunity, $registration)[0];

        $evaluation_phase_builder->withValuer('Comissão', $valuer_name)
            ->evaluation($registration)
                ->setQualified('cri1')
                ->setQualified('cri2')
                ->save()
                ->send()
                ->done();

        $this->login($admin);

        $this->removeCriterionFromConfig($config, 'cri2');

        $evaluation = App::i()->repo('RegistrationEvaluation')->findOneBy(['registration' => $registration]);
        $data = (array) $evaluation->evaluationData;

        $this->assertArrayNotHasKey('cri2', $data, 'Critério removido deve sair do evaluation_data');
        $this->assertEquals('valid', (string) $evaluation->result);
        $this->assertEquals('valid', (string) $registration->refreshed()->consolidatedResult);
    }

    function testAdminDeletesTechnicalSectionAndRemovesCriteriaFromEvaluations(): void
    {
        [$evaluation_phase_builder, $config, $registration, $owner, $admin] = $this->setupTechnicalPhaseWithTwoCriteria();
        $this->login($admin);
        $valuer_name = $this->getDistributedValuerNames($config->opportunity, $registration)[0];

        $evaluation_phase_builder->withValuer('Comissão', $valuer_name)
            ->evaluation($registration)
                ->setCriterionScore('cri1', 6.0)
                ->setCriterionScore('cri2', 4.0)
                ->save()
                ->done();

        $evaluation = App::i()->repo('RegistrationEvaluation')->findOneBy(['registration' => $registration]);
        $evaluation->status = RegistrationEvaluation::STATUS_EVALUATED;
        $evaluation->save(true);

        $this->login($admin);

        $config = $config->refreshed();
        $config->criteria = [];
        $config->sections = [];
        $config->save(true);

        $evaluation = App::i()->repo('RegistrationEvaluation')->findOneBy([
            'registration' => $registration,
            'status' => RegistrationEvaluation::STATUS_EVALUATED,
        ]);
        $data = (array) $evaluation->evaluationData;

        $this->assertArrayNotHasKey('cri1', $data);
        $this->assertArrayNotHasKey('cri2', $data);
    }
}
