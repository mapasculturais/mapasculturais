<?php

namespace Tests;

use DateTime;
use MapasCulturais\App;
use MapasCulturais\Entities\EvaluationMethodConfiguration;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\RegistrationEvaluation;
use MapasCulturais\Entities\User;
use OpportunityAppealPhase\Entities\RegistrationAppealReview;
use OpportunityAppealPhase\Module;
use Psr\Http\Message\ServerRequestInterface;
use Tests\Abstract\TestCase;
use Tests\Builders\PhasePeriods\ConcurrentEndingAfter;
use Tests\Builders\PhasePeriods\Open;
use Tests\Enums\EvaluationMethods;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RegistrationDirector;
use Tests\Traits\RequestFactory;
use Tests\Traits\UserDirector;

/**
 * Corretor designado: bloqueio de PATCH direto no slot e filtro da ficha da
 * inscrição conforme released_scope.formFields.
 */
class AppealDesignatedCorrectorGuardsTest extends TestCase
{
    use OpportunityBuilder,
        RegistrationDirector,
        RequestFactory,
        UserDirector;

    private function enableFlag(): void
    {
        $_ENV['APPEAL_SCORE_CORRECTION'] = 'true';
    }

    /**
     * @return array{
     *   admin: User,
     *   corrector: User,
     *   opportunity: Opportunity,
     *   registration: Registration,
     *   slot: RegistrationEvaluation,
     *   review: RegistrationAppealReview
     * }
     */
    private function createDesignatedCorrectorScenario(?array $form_fields = null): array
    {
        $this->enableFlag();

        $admin = $this->userDirector->createUser('admin');
        $slot_owner = $this->userDirector->createUser();
        $corrector = $this->userDirector->createUser();

        $this->login($admin);

        $this->opportunityBuilder
            ->reset(owner: $admin->profile, owner_entity: $admin->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->addEvaluationPhase(EvaluationMethods::technical)
                ->fillRequiredProperties()
                ->setEvaluationPeriod(new ConcurrentEndingAfter)
                ->save()
                ->config()
                    ->addSection('sec-1', 'Seção 1')
                    ->addCriterion('c-1', 'sec-1', 'Critério 1', 0, 10, 1)
                    ->addCriterion('c-2', 'sec-1', 'Critério 2', 0, 10, 1)
                    ->done()
                ->save()
                ->addValuer('Comissão', 'Avaliador', $slot_owner->profile)
                    ->done()
                ->done()
            ->save();

        $opportunity = $this->opportunityBuilder->getInstance();
        $registration = $this->registrationDirector->createSentRegistration($opportunity, data: []);

        $app = App::i();
        $app->disableAccessControl();

        $slot = new RegistrationEvaluation();
        $slot->registration = $registration;
        $slot->user = $slot_owner;
        $slot->setEvaluationData((object) ['c-1' => 4, 'c-2' => 6, 'obs' => 'orig']);
        $slot->status = RegistrationEvaluation::STATUS_SENT;
        $slot->sentTimestamp = new DateTime();
        $slot->save(true);

        $appeal_phase_class = $opportunity->getSpecializedClassName();
        /** @var Opportunity $appeal_phase */
        $appeal_phase = new $appeal_phase_class();
        $appeal_phase->parent = $opportunity;
        $appeal_phase->status = Opportunity::STATUS_APPEAL_PHASE;
        $appeal_phase->name = 'Recurso';
        $appeal_phase->ownerEntity = $opportunity->ownerEntity;
        $appeal_phase->owner = $opportunity->owner;
        $appeal_phase->isDataCollection = true;
        $appeal_phase->isAppealPhase = true;
        $appeal_phase->registrationFrom = new DateTime('-1 day');
        $appeal_phase->registrationTo = new DateTime('+1 day');
        $appeal_phase->save(true);

        $opportunity->appealPhase = $appeal_phase;
        $opportunity->save(true);

        $appeal_emc = new EvaluationMethodConfiguration();
        $appeal_emc->opportunity = $appeal_phase;
        $appeal_emc->type = 'continuous';
        $appeal_emc->save(true);
        $appeal_phase->evaluationMethodConfiguration = $appeal_emc;
        $appeal_phase->save(true);

        $scope = ['criteria' => ['c-1']];
        if ($form_fields !== null) {
            $scope['formFields'] = $form_fields;
        }

        $review = new RegistrationAppealReview();
        $review->originalEvaluation = $slot;
        $review->registration = $registration;
        $review->appealPhase = $appeal_phase;
        $review->slotOwnerUser = $slot_owner;
        $review->correctorUser = $corrector;
        $review->status = RegistrationAppealReview::STATUS_DESIGNATED;
        $review->correctionType = RegistrationAppealReview::CORRECTION_TYPE_OFFICIAL;
        $review->releasedScope = (object) $scope;
        $review->startsAt = new DateTime('-1 hour');
        $review->endsAt = new DateTime('+1 day');
        $review->originalValue = $slot->getEvaluationData();
        $review->originalScore = is_numeric($slot->result) ? (float) $slot->result : null;
        $review->save(true);

        $app->enableAccessControl();

        return compact('admin', 'corrector', 'opportunity', 'registration', 'slot', 'review');
    }

    /**
     * @return array{status: int, json: mixed}
     */
    private function dispatch(ServerRequestInterface $request): array
    {
        $app = App::i();
        $app->reset();
        $app->run($request, false);

        return [
            'status' => $app->response->getStatusCode(),
            'json' => json_decode((string) $app->response->getBody(), true),
        ];
    }

    function testDesignatedCorrectorCannotPatchSlotDirectly(): void
    {
        $scenario = $this->createDesignatedCorrectorScenario();
        $this->login($scenario['corrector']);

        $response = $this->dispatch(
            $this->requestFactory->PATCH('registrationevaluation', 'single', [$scenario['slot']->id], [
                'evaluationData' => ['c-1' => 10, 'c-2' => 6, 'obs' => 'bypass'],
            ])
        );

        $this->assertEquals(403, $response['status'], 'PATCH direto no slot: ' . json_encode($response['json']));
        $message = is_string($response['json']['data'] ?? null)
            ? $response['json']['data']
            : json_encode($response['json']);
        $this->assertStringContainsString('critérios e campos liberados', $message);
    }

    function testOpportunityAdminCanPatchSlotWithoutCorrectionFlowBlock(): void
    {
        $scenario = $this->createDesignatedCorrectorScenario();
        $this->login($scenario['admin']);

        $response = $this->dispatch(
            $this->requestFactory->PATCH('registrationevaluation', 'single', [$scenario['slot']->id], [
                'evaluationData' => ['c-1' => 5, 'c-2' => 6, 'obs' => 'gestor'],
            ])
        );

        $this->assertNotEquals(403, $response['status'], 'Gestor com @control não deve levar o bloqueio do fluxo de correção.');
    }

    function testDesignatedCorrectorMustUseCorrectionFlowHelper(): void
    {
        $scenario = $this->createDesignatedCorrectorScenario();
        /** @var Module $module */
        $module = App::i()->modules['OpportunityAppealPhase'];

        $this->assertTrue(
            $module->designatedCorrectorMustUseCorrectionFlow($scenario['slot'], $scenario['corrector'])
        );
        $this->assertFalse(
            $module->designatedCorrectorMustUseCorrectionFlow($scenario['slot'], $scenario['admin'])
        );
    }

    function testFilterRegistrationDataByReleasedFieldsStripsProponent(): void
    {
        /** @var Module $module */
        $module = App::i()->modules['OpportunityAppealPhase'];

        $data = [
            'owner' => ['id' => 99, 'name' => 'Proponente'],
            'agentsData' => ['owner' => ['id' => 99]],
            'agentRelations' => [['id' => 1]],
            'spaceSummary' => 'Espaço liberado',
        ];

        $module->filterRegistrationDataByReleasedFields($data, ['spaceSummary']);

        $this->assertNull($data['owner']);
        $this->assertSame(['owner' => null], $data['agentsData']);
        $this->assertSame([], $data['agentRelations']);
        $this->assertSame('Espaço liberado', $data['spaceSummary']);
    }

    function testRegistrationJsonSerializeHidesProponentForPartialFormScope(): void
    {
        $scenario = $this->createDesignatedCorrectorScenario(['spaceSummary']);
        $registration = App::i()->repo('Registration')->find($scenario['registration']->id);

        $this->login($scenario['admin']);
        $admin_view = $registration->jsonSerialize();
        $this->assertNotEmpty($admin_view['owner'] ?? null, 'Gestor enxerga o proponente no JSON da inscrição.');

        $this->login($scenario['corrector']);
        $corrector_view = $registration->jsonSerialize();

        $this->assertArrayHasKey('owner', $corrector_view);
        $this->assertNull($corrector_view['owner']);
        $this->assertSame(['owner' => null], $corrector_view['agentsData'] ?? null);
    }

    function testReleasedFormFieldsHelperReturnsFieldListForDesignatedCorrector(): void
    {
        $scenario = $this->createDesignatedCorrectorScenario(['spaceSummary']);
        /** @var Module $module */
        $module = App::i()->modules['OpportunityAppealPhase'];

        $released = $module->releasedFormFieldsForDesignatedCorrector(
            $scenario['registration'],
            $scenario['corrector']
        );

        $this->assertSame(['spaceSummary'], $released);
        $this->assertNull($module->releasedFormFieldsForDesignatedCorrector($scenario['registration'], $scenario['admin']));
    }
}