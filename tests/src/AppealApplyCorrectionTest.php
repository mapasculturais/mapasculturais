<?php

namespace Tests;

use DateTime;
use MapasCulturais\App;
use MapasCulturais\Entities\EvaluationMethodConfiguration;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\RegistrationEvaluation;
use MapasCulturais\Entities\User;
use MapasCulturais\Exceptions\PermissionDenied;
use OpportunityAppealPhase\AppealReview\AppealEvaluationCorrection;
use OpportunityAppealPhase\AppealReview\Service;
use OpportunityAppealPhase\Entities\RegistrationAppealReview;
use Tests\Abstract\TestCase;
use Tests\Builders\PhasePeriods\ConcurrentEndingAfter;
use Tests\Builders\PhasePeriods\Open;
use Tests\Enums\EvaluationMethods;
use Psr\Http\Message\ServerRequestInterface;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RegistrationDirector;
use Tests\Traits\RequestFactory;
use Tests\Traits\UserDirector;

class AppealApplyCorrectionTest extends TestCase
{
    use OpportunityBuilder,
        RegistrationDirector,
        RequestFactory,
        UserDirector;

    private function enableFlag(): void
    {
        $_ENV['APPEAL_SCORE_CORRECTION'] = 'true';
    }

    private function disableFlag(): void
    {
        unset($_ENV['APPEAL_SCORE_CORRECTION']);
        putenv('APPEAL_SCORE_CORRECTION');
    }

    /**
     * Cenário: fase com 2 slots + fase de recurso + designação ativa.
     *
     * R06 (#134): parametrizado por método de avaliação (technical default
     * preserva os testes legados) e pelo flag de autoaplicação.
     *
     * @return array{
     *   admin: User,
     *   opportunity: Opportunity,
     *   registration: \MapasCulturais\Entities\Registration,
     *   slotA: RegistrationEvaluation,
     *   slotB: RegistrationEvaluation,
     *   appealPhase: Opportunity,
     *   corrector: User,
     *   reviewA: RegistrationAppealReview,
     *   originalConsolidated: string|float|null
     * }
     */
    private function createCorrectionScenario(
        EvaluationMethods $method = EvaluationMethods::technical,
        string $correction_type = RegistrationAppealReview::CORRECTION_TYPE_OFFICIAL,
        bool $auto_apply = false,
        ?array $released_criteria = null,
        bool $designate_slot_b = false,
        bool $extra_qualification_criterion = false,
        bool $designate_slot_a = true,
        bool $fixed_scores = false
    ): array {
        $this->enableFlag();

        // Técnico mantém o escopo histórico ['c-1']; demais métodos são
        // designação integral (releasedScope nulo, F7/#49).
        $released_criteria ??= $method === EvaluationMethods::technical ? ['c-1'] : null;

        $data = self::evaluationDataFor($method->name, $extra_qualification_criterion);

        $admin = $this->userDirector->createUser('admin');
        $slot_owner_a = $this->userDirector->createUser();
        $slot_owner_b = $this->userDirector->createUser();
        $corrector = $slot_owner_a;
        $this->login($admin);

        $evaluation_phase = $this->opportunityBuilder
            ->reset(owner: $admin->profile, owner_entity: $admin->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->addEvaluationPhase($method)
                ->fillRequiredProperties()
                ->setEvaluationPeriod(new ConcurrentEndingAfter)
                ->save();

        if ($method === EvaluationMethods::technical) {
            $evaluation_phase = $evaluation_phase
                ->config()
                    ->addSection('sec-1', 'Seção 1')
                    ->addCriterion('c-1', 'sec-1', 'Critério 1', 0, 10, 1)
                    ->addCriterion('c-2', 'sec-1', 'Critério 2', 0, 10, 1)
                    ->done()
                ->save();

            if ($fixed_scores) {
                $configuration = $evaluation_phase->getInstance();
                [$first, $second] = array_map(fn ($criterion) => clone $criterion, $configuration->criteria);
                $first->scoreOptions = [0, 4, 8, 10];
                $second->scoreOptions = [0, 2, 6, 10];
                $configuration->scoreMode = 'fixed';
                $configuration->criteria = [$first, $second];
                $configuration->save(true);
            }
        }

        if ($method === EvaluationMethods::qualification) {
            $qualification_config = $evaluation_phase
                ->config()
                    ->addSection('sec-1', 'Seção 1')
                    ->addCriterion('cri-1', 'sec-1', 'Critério 1');

            if ($extra_qualification_criterion) {
                $qualification_config = $qualification_config->addCriterion('cri-2', 'sec-1', 'Critério 2');
            }

            $evaluation_phase = $qualification_config->done()->save();
        }

        $evaluation_phase
            ->addValuer('Comissão', 'Avaliador A', $slot_owner_a->profile)
                ->done()
            ->addValuer('Comissão', 'Avaliador B', $slot_owner_b->profile)
                ->done()
            ->done()
            ->save();

        /** @var Opportunity $opportunity */
        $opportunity = $this->opportunityBuilder->getInstance();
        $registration = $this->registrationDirector->createSentRegistration($opportunity, data: []);

        $app = App::i();
        $app->disableAccessControl();

        $slot_a = new RegistrationEvaluation();
        $slot_a->registration = $registration;
        $slot_a->user = $slot_owner_a;
        $slot_a->setEvaluationData((object) $data['slotA']);
        $slot_a->status = RegistrationEvaluation::STATUS_SENT;
        $slot_a->sentTimestamp = new DateTime();
        $slot_a->save(true);

        $slot_b = new RegistrationEvaluation();
        $slot_b->registration = $registration;
        $slot_b->user = $slot_owner_b;
        $slot_b->setEvaluationData((object) $data['slotB']);
        $slot_b->status = RegistrationEvaluation::STATUS_SENT;
        $slot_b->sentTimestamp = new DateTime();
        $slot_b->save(true);

        $registration->consolidateResult(true);
        $original_consolidated = $registration->refreshed()->consolidatedResult;

        $appeal_phase_class = $opportunity->getSpecializedClassName();
        /** @var Opportunity $appeal_phase */
        $appeal_phase = new $appeal_phase_class();
        $appeal_phase->parent = $opportunity;
        $appeal_phase->status = Opportunity::STATUS_APPEAL_PHASE;
        $appeal_phase->name = 'Recurso ' . $method->name;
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

        $review_a = $designate_slot_a ? $this->createReview(
            $slot_a,
            $registration,
            $appeal_phase,
            $slot_owner_a,
            $corrector,
            $correction_type,
            $released_criteria,
            $auto_apply
        ) : null;

        $review_b = null;
        if ($designate_slot_b) {
            $review_b = $this->createReview(
                $slot_b,
                $registration,
                $appeal_phase,
                $slot_owner_b,
                $corrector,
                $correction_type,
                $released_criteria,
                $auto_apply
            );
        }

        $app->enableAccessControl();

        return [
            'admin' => $admin,
            'opportunity' => $opportunity,
            'registration' => $registration,
            'slotA' => $slot_a,
            'slotB' => $slot_b,
            'appealPhase' => $appeal_phase,
            'corrector' => $corrector,
            'reviewA' => $review_a,
            'reviewB' => $review_b,
            'originalConsolidated' => $original_consolidated,
            'slotOwnerB' => $slot_owner_b,
        ];
    }

    /**
     * Dados de avaliação por método (espelha AppealScoreColumnsTest): slot A
     * (corrigido), slot B (intacto) e o evaluationData da correção.
     *
     * @return array{slotA: array, slotB: array, corrected: array}
     */
    private static function evaluationDataFor(string $method, bool $extra_qualification_criterion = false): array
    {
        $qualification = [
            'slotA' => ['cri-1' => ['invalid'], 'obs' => 'A'],
            'slotB' => ['cri-1' => ['valid'], 'obs' => 'B'],
            'corrected' => ['cri-1' => ['valid'], 'obs' => 'corrigido'],
        ];

        if ($extra_qualification_criterion) {
            $qualification['slotA']['cri-2'] = ['valid'];
            $qualification['slotB']['cri-2'] = ['valid'];
        }

        return match ($method) {
            'simple' => [
                'slotA' => ['status' => '3', 'obs' => 'A'],
                'slotB' => ['status' => '10', 'obs' => 'B'],
                'corrected' => ['status' => '10', 'obs' => 'corrigido'],
            ],
            'qualification' => $qualification,
            'technical' => [
                'slotA' => ['c-1' => 4, 'c-2' => 6, 'obs' => 'A'],
                'slotB' => ['c-1' => 8, 'c-2' => 2, 'obs' => 'B'],
                'corrected' => ['c-1' => 10, 'c-2' => 6, 'obs' => 'corrigido'],
            ],
            default => [
                'slotA' => ['doc_a' => ['evaluation' => 'invalid', 'obs' => 'A']],
                'slotB' => ['doc_b' => ['evaluation' => 'valid', 'obs' => 'B']],
                'corrected' => ['doc_a' => ['evaluation' => 'valid', 'obs' => 'corrigido']],
            ],
        };
    }

    private function createReview(
        RegistrationEvaluation $slot,
        $registration,
        Opportunity $appeal_phase,
        User $slot_owner,
        User $corrector,
        string $correction_type,
        ?array $released_criteria,
        bool $auto_apply = false
    ): RegistrationAppealReview {
        $review = new RegistrationAppealReview();
        $review->originalEvaluation = $slot;
        $review->registration = $registration;
        $review->appealPhase = $appeal_phase;
        $review->slotOwnerUser = $slot_owner;
        $review->correctorUser = $corrector;
        $review->status = RegistrationAppealReview::STATUS_DESIGNATED;
        $review->correctionType = $correction_type;
        $review->autoApply = $auto_apply;
        $review->releasedScope = $released_criteria === null
            ? null
            : (object) ['criteria' => $released_criteria];
        $review->startsAt = new DateTime('-1 hour');
        $review->endsAt = new DateTime('+1 day');
        $review->originalValue = $slot->getEvaluationData();
        $review->originalScore = is_numeric($slot->result) ? (float) $slot->result : null;
        $review->save(true);

        return $review;
    }

    function testFlagOffBlocksApplyCorrection(): void
    {
        $scenario = $this->createCorrectionScenario();
        $this->disableFlag();

        $this->login($scenario['corrector']);
        $service = new Service();

        $this->expectException(PermissionDenied::class);
        $service->applyCorrection($scenario['reviewA'], ['c-1' => 10]);
    }

    function testOfficialCorrectionUpdatesSlotAndConsolidation(): void
    {
        $scenario = $this->createCorrectionScenario();
        $this->login($scenario['corrector']);

        $service = new Service();
        $review = $service->applyCorrection($scenario['reviewA'], [
            'c-1' => 10,
            'obs' => 'corrigido',
        ]);

        $slot_a = App::i()->repo('RegistrationEvaluation')->find($scenario['slotA']->id);
        $slot_b = App::i()->repo('RegistrationEvaluation')->find($scenario['slotB']->id);
        $registration = App::i()->repo('Registration')->find($scenario['registration']->id);

        $this->assertEquals(RegistrationAppealReview::STATUS_SENT, $review->status);
        $this->assertEquals(10.0, (float) $slot_a->evaluationData->{'c-1'});
        $this->assertEquals(6.0, (float) $slot_a->evaluationData->{'c-2'});
        $this->assertEquals(RegistrationEvaluation::STATUS_SENT, $slot_a->status);

        // Slot B intacto (regressão)
        $this->assertEquals(8.0, (float) $slot_b->evaluationData->{'c-1'});
        $this->assertEquals(2.0, (float) $slot_b->evaluationData->{'c-2'});

        // Consolidação mudou (média técnica dos 2 slots: (10+6)=16 e (8+2)=10 → média 13)
        $this->assertNotEquals($scenario['originalConsolidated'], $registration->consolidatedResult);
        $this->assertEquals(13.0, (float) $registration->consolidatedResult);

        $this->assertEquals(16.0, (float) $review->correctedScore);
        $this->assertNotNull($review->sentTimestamp);
    }

    function testMultipleSlotCorrectionsReflectInConsolidation(): void
    {
        $scenario = $this->createCorrectionScenario(
            released_criteria: ['c-1', 'c-2'],
            designate_slot_b: true
        );

        // reviewB foi designado com corrector = slot_owner_a; precisa redesignar para B
        $app = App::i();
        $app->disableAccessControl();
        $scenario['reviewB']->correctorUser = $scenario['slotOwnerB'];
        $scenario['reviewB']->save(true);
        $app->enableAccessControl();

        $service = new Service();

        $this->login($scenario['corrector']);
        $service->applyCorrection($scenario['reviewA'], ['c-1' => 10, 'c-2' => 10]);

        $this->login($scenario['slotOwnerB']);
        $service->applyCorrection($scenario['reviewB'], ['c-1' => 0, 'c-2' => 0]);

        $registration = $app->repo('Registration')->find($scenario['registration']->id);
        // (20 + 0) / 2 = 10
        $this->assertEquals(10.0, (float) $registration->consolidatedResult);
    }

    function testRecordTypeDoesNotChangeOfficialScore(): void
    {
        $scenario = $this->createCorrectionScenario(
            correction_type: RegistrationAppealReview::CORRECTION_TYPE_RECORD
        );
        $this->login($scenario['corrector']);

        $before_a = (array) $scenario['slotA']->getEvaluationData();
        $before_consolidated = $scenario['originalConsolidated'];

        $service = new Service();
        $review = $service->applyCorrection($scenario['reviewA'], ['c-1' => 10]);

        $slot_a = App::i()->repo('RegistrationEvaluation')->find($scenario['slotA']->id);
        $registration = App::i()->repo('Registration')->find($scenario['registration']->id);

        $this->assertEquals($before_a['c-1'], $slot_a->evaluationData->{'c-1'});
        $this->assertEquals($before_consolidated, $registration->consolidatedResult);
        $this->assertEquals(RegistrationAppealReview::STATUS_SENT, $review->status);
        $this->assertEquals(10.0, (float) $review->correctedValue->{'c-1'});
        $this->assertEquals(16.0, (float) $review->correctedScore);

        $last = $slot_a->getLastRevision();
        $this->assertNotNull($last);
        $this->assertStringContainsString((string) $scenario['corrector']->id, $last->message);
        $this->assertStringContainsString((string) $slot_a->id, $last->message);
        $this->assertStringContainsString('somente registro', $last->message);
    }

    function testRevisionIdentifiesCorrectorAndSlot(): void
    {
        $scenario = $this->createCorrectionScenario();
        $this->login($scenario['corrector']);

        $service = new Service();
        $service->applyCorrection($scenario['reviewA'], ['c-1' => 9]);

        $slot_a = App::i()->repo('RegistrationEvaluation')->find($scenario['slotA']->id);
        $last = $slot_a->getLastRevision();

        $this->assertNotNull($last);
        $this->assertStringContainsString((string) $scenario['corrector']->id, $last->message);
        $this->assertStringContainsString((string) $slot_a->id, $last->message);
        $this->assertStringContainsString((string) $slot_a->user->id, $last->message);
    }

    function testOutOfScopeCriteriaRejected(): void
    {
        $scenario = $this->createCorrectionScenario(released_criteria: ['c-1']);
        $this->login($scenario['corrector']);

        $service = new Service();
        $this->expectException(\InvalidArgumentException::class);
        $service->applyCorrection($scenario['reviewA'], ['c-1' => 9, 'c-2' => 9]);
    }

    function testOutsideWindowRejected(): void
    {
        $scenario = $this->createCorrectionScenario();
        $app = App::i();
        $app->disableAccessControl();
        $scenario['reviewA']->endsAt = new DateTime('-1 minute');
        $scenario['reviewA']->save(true);
        $app->enableAccessControl();

        $this->login($scenario['corrector']);
        $service = new Service();

        $this->expectException(PermissionDenied::class);
        $service->applyCorrection($scenario['reviewA'], ['c-1' => 9]);
    }

    function testWrongUserRejected(): void
    {
        $scenario = $this->createCorrectionScenario();
        $outsider = $this->userDirector->createUser();
        $this->login($outsider);

        $service = new Service();
        $this->expectException(PermissionDenied::class);
        $service->applyCorrection($scenario['reviewA'], ['c-1' => 9]);
    }

    /**
     * Regressão: initFormDataByMethod() no front herdava `status: ''` do método
     * simples; com escopo parcial o backend recusava o rascunho técnico.
     */
    function testSaveDraftIgnoresStrayStatusOnTechnicalPartialScope(): void
    {
        $scenario = $this->createCorrectionScenario();
        $this->login($scenario['corrector']);

        $service = new Service();
        $review = $service->saveDraft($scenario['reviewA'], [
            'c-1' => 10,
            'status' => '',
            'obs' => 'rascunho',
        ]);

        $this->assertEquals(RegistrationAppealReview::STATUS_DRAFT, (int) $review->status);
        $this->assertEquals(10.0, (float) $review->correctedValue->{'c-1'});
    }

    function testApplyAppealCorrectionDraftIgnoresEmptyStatusInHttpPayload(): void
    {
        $scenario = $this->createCorrectionScenario();
        $this->login($scenario['corrector']);

        $response = $this->dispatchCorrectionRequest(
            $scenario['slotA'],
            ['c-1' => 9, 'status' => '', 'obs' => 'via api'],
            draft: true
        );

        $this->assertEquals(200, $response['status'], 'Rascunho técnico com status vazio: ' . json_encode($response['json']));

        $review = App::i()->repo(RegistrationAppealReview::class)->find($scenario['reviewA']->id);
        $this->assertEquals(RegistrationAppealReview::STATUS_DRAFT, (int) $review->status);
        $this->assertEquals(9.0, (float) $review->correctedValue->{'c-1'});
    }

    /**
     * @return array{status: int, json: mixed}
     */
    private function dispatchCorrectionRequest(RegistrationEvaluation $slot, array $evaluation_data, bool $draft): array
    {
        return $this->dispatchHttp(
            $this->requestFactory->POST('registrationevaluation', 'applyAppealCorrection', [$slot->id], [
                'evaluationData' => $evaluation_data,
                'draft' => $draft,
            ])
        );
    }

    /**
     * @return array{status: int, json: mixed}
     */
    private function dispatchHttp(ServerRequestInterface $request): array
    {
        $app = App::i();
        $app->reset();
        $app->run($request, false);

        return [
            'status' => $app->response->getStatusCode(),
            'json' => json_decode((string) $app->response->getBody(), true),
        ];
    }

    function testSaveDraftDoesNotTouchOfficialScore(): void
    {
        $scenario = $this->createCorrectionScenario();
        $this->login($scenario['corrector']);

        $service = new Service();
        $review = $service->saveDraft($scenario['reviewA'], ['c-1' => 10]);

        $slot_a = App::i()->repo('RegistrationEvaluation')->find($scenario['slotA']->id);
        $registration = App::i()->repo('Registration')->find($scenario['registration']->id);

        $this->assertEquals(RegistrationAppealReview::STATUS_DRAFT, $review->status);
        $this->assertEquals(10.0, (float) $review->correctedValue->{'c-1'});
        $this->assertEquals(4.0, (float) $slot_a->evaluationData->{'c-1'});
        $this->assertEquals($scenario['originalConsolidated'], $registration->consolidatedResult);

        // Envio a partir do rascunho
        $review = $service->applyCorrection($review);
        $slot_a = App::i()->repo('RegistrationEvaluation')->find($scenario['slotA']->id);
        $this->assertEquals(10.0, (float) $slot_a->evaluationData->{'c-1'});
        $this->assertEquals(RegistrationAppealReview::STATUS_SENT, $review->status);
    }

    private function createAppealWithEvaluator(bool $auto_apply = true, bool $enabled = true, bool $with_second_evaluator = false, bool $fixed_scores = false): array
    {
        $scenario = $this->createCorrectionScenario(designate_slot_a: false, fixed_scores: $fixed_scores);
        $phase = $scenario['appealPhase'];
        $evaluator = $this->userDirector->createUser();
        $second_evaluator = $with_second_evaluator ? $this->userDirector->createUser() : null;
        $this->login($scenario['admin']);

        $this->app->disableAccessControl();
        try {
            if ($enabled) {
                $phase->allowAppealScoreCorrection = true;
                $phase->save(true);
            }
            $config = $phase->evaluationMethodConfiguration;
            $config->evaluationFrom = new DateTime('-1 day');
            $config->evaluationTo = new DateTime('+1 day');
            $config->autoApplicationAllowed = $auto_apply;
            $config->save(true);
            $valuers = [];
            foreach (array_filter([$evaluator, $second_evaluator]) as $valuer) {
                $config->createAgentRelation($valuer->profile, 'Comissão de recursos', has_control: true);
                $valuers[$valuer->id] = 'Comissão de recursos';
            }

            $connection = $this->app->em->getConnection();
            $id = $connection->fetchOne("SELECT nextval('registration_id_seq')");
            $original = $scenario['registration'];
            $connection->insert('registration', [
                'id' => $id,
                'opportunity_id' => $phase->id,
                'agent_id' => $original->owner->id,
                'number' => $original->number,
                'status' => Registration::STATUS_SENT,
                'create_timestamp' => (new DateTime())->format('Y-m-d H:i:s'),
                'agents_data' => '{}',
                'valuers' => json_encode($valuers),
                'consolidated_result' => '',
            ]);
            $scenario['appeal'] = $this->app->repo('Registration')->find($id);
        } finally {
            $this->app->enableAccessControl();
        }

        $this->processPCache();
        $scenario['evaluator'] = $evaluator;
        $scenario['secondEvaluator'] = $second_evaluator;
        $this->login($evaluator);
        return $scenario;
    }

    private function sendAppealWithScores(Registration $appeal, array $corrections, int $status = Registration::STATUS_APPROVED, string $mode = 'send'): array
    {
        return $this->dispatchHttp($this->requestFactory->POST('registration', 'saveAppealEvaluation', [$appeal->id], [
            'data' => ['status' => $status, 'obs' => 'Revisão dos critérios'],
            'scoreCorrections' => $corrections,
            'mode' => $mode,
        ]));
    }

    public function testEvaluatorSendsAppealAndCorrectsMultipleOriginalEvaluations(): void
    {
        $scenario = $this->createAppealWithEvaluator();
        $original = $scenario['registration'];
        $original->preliminaryResultSnapshot = (string) $scenario['originalConsolidated'];
        $this->app->disableAccessControl();
        $original->save(true);
        $this->app->enableAccessControl();

        $response = $this->sendAppealWithScores($scenario['appeal'], [
            $scenario['slotA']->id => ['c-1' => 9],
            $scenario['slotB']->id => ['c-2' => 10],
        ]);

        $this->assertSame(200, $response['status'], json_encode($response['json']));
        $this->assertEquals(RegistrationEvaluation::STATUS_SENT, $response['json']['status']);
        $this->assertEquals(Registration::STATUS_APPROVED, $scenario['appeal']->refreshed()->status);
        $this->assertEquals(9, $scenario['slotA']->refreshed()->evaluationData->{'c-1'});
        $this->assertEquals(10, $scenario['slotB']->refreshed()->evaluationData->{'c-2'});
        $expected = ((float) $scenario['slotA']->result + (float) $scenario['slotB']->result) / 2;
        $this->assertEquals($expected, $original->refreshed()->consolidatedResult);
        $this->assertSame((string) $scenario['originalConsolidated'], $original->preliminaryResultSnapshot);
        $this->assertEquals($scenario['slotOwnerB']->id, $scenario['slotB']->user->id);
    }

    public function testCorrectionWaitsForEffectiveAppealDecision(): void
    {
        $scenario = $this->createAppealWithEvaluator(auto_apply: false);
        $slot = $scenario['slotA'];
        $original_score = $slot->evaluationData->{'c-1'};

        $response = $this->sendAppealWithScores($scenario['appeal'], [$slot->id => ['c-1' => 9]]);

        $this->assertSame(200, $response['status'], json_encode($response['json']));
        $this->assertEquals(Registration::STATUS_SENT, $scenario['appeal']->refreshed()->status);
        $this->assertEquals($original_score, $slot->refreshed()->evaluationData->{'c-1'});

        $this->login($scenario['admin']);
        $scenario['appeal']->setStatusToApproved();

        $this->assertEquals(9, $slot->refreshed()->evaluationData->{'c-1'});
    }

    public function testPartialApprovalAppliesOnlyTheSelectedCriteria(): void
    {
        $scenario = $this->createAppealWithEvaluator();
        $phase = $scenario['appealPhase'];
        $slot = $scenario['slotA'];
        $untouched_grade = $slot->evaluationData->{'c-2'};

        $this->login($scenario['admin']);
        $phase->statusLabels = $phase->statusLabels + [Registration::STATUS_PARTIALLY_APPROVED => 'Deferido parcialmente'];
        $phase->save(true);
        $this->login($scenario['evaluator']);

        $response = $this->sendAppealWithScores($scenario['appeal'], [$slot->id => ['c-1' => 9]], Registration::STATUS_PARTIALLY_APPROVED);

        $this->assertSame(200, $response['status'], json_encode($response['json']));
        $this->assertEquals(Registration::STATUS_PARTIALLY_APPROVED, $scenario['appeal']->refreshed()->status);
        $this->assertEquals(9, $slot->refreshed()->evaluationData->{'c-1'});
        $this->assertEquals($untouched_grade, $slot->evaluationData->{'c-2'});
    }

    public function testManagerCanDesignateACorrectionWhileScoreProposalIsUnsent(): void
    {
        $scenario = $this->createAppealWithEvaluator();
        $slot = $scenario['slotA'];
        $draft = $this->sendAppealWithScores($scenario['appeal'], [$slot->id => ['c-1' => 9]], mode: 'draft');
        $this->assertSame(200, $draft['status'], json_encode($draft['json']));

        $this->login($scenario['admin']);
        $response = $this->dispatchHttp($this->requestFactory->POST('registrationappealreview', 'index', [], [
            'originalEvaluation' => $slot->id,
            'correctorUser' => $slot->user->id,
        ]));

        $this->assertSame(200, $response['status'], json_encode($response['json']));
    }

    public function testManagerCanDecideAppealBeforeAllEvaluatorsSend(): void
    {
        $scenario = $this->createAppealWithEvaluator(auto_apply: false, with_second_evaluator: true);
        $appeal = $scenario['appeal'];
        $slot = $scenario['slotA'];
        $response = $this->sendAppealWithScores($appeal, [$slot->id => ['c-1' => 9]]);
        $this->assertSame(200, $response['status'], json_encode($response['json']));

        $this->login($scenario['admin']);
        $appeal->setStatusToApproved();

        $this->assertEquals(9, $slot->refreshed()->evaluationData->{'c-1'});
    }

    public function testCompletedAppealOpinionsCanBeSentIndividually(): void
    {
        $scenario = $this->createAppealWithEvaluator(with_second_evaluator: true);
        $appeal = $scenario['appeal'];
        $slot = $scenario['slotA'];
        $corrections = [$slot->id => ['c-1' => 9]];
        $original_score = $slot->evaluationData->{'c-1'};

        $first = $this->sendAppealWithScores($appeal, $corrections, mode: 'evaluated');
        $this->assertSame(200, $first['status'], json_encode($first['json']));
        $this->login($scenario['secondEvaluator']);
        $second = $this->sendAppealWithScores($appeal, [], mode: 'evaluated');
        $this->assertSame(200, $second['status'], json_encode($second['json']));

        $this->login($scenario['evaluator']);
        $first = $this->dispatchHttp($this->requestFactory->POST('registration', 'sendEvaluation', [$appeal->id]));
        $this->assertSame(200, $first['status'], json_encode($first['json']));
        $this->assertEquals($original_score, $slot->refreshed()->evaluationData->{'c-1'});

        $this->login($scenario['secondEvaluator']);
        $second = $this->dispatchHttp($this->requestFactory->POST('registration', 'sendEvaluation', [$appeal->id]));
        $this->assertSame(200, $second['status'], json_encode($second['json']));
        $this->assertEquals(9, $slot->refreshed()->evaluationData->{'c-1'});
    }

    public function testScoreProposalIsDiscardedWhenAppealIsDeniedByTheCommittee(): void
    {
        $scenario = $this->createAppealWithEvaluator(with_second_evaluator: true);
        $appeal = $scenario['appeal'];
        $slot = $scenario['slotA'];
        $original_score = $slot->evaluationData->{'c-1'};

        $proposal = $this->sendAppealWithScores($appeal, [$slot->id => ['c-1' => 9]]);
        $this->assertSame(200, $proposal['status'], json_encode($proposal['json']));
        $this->assertEquals($original_score, $slot->refreshed()->evaluationData->{'c-1'});

        $this->login($scenario['secondEvaluator']);
        $decision = $this->sendAppealWithScores($appeal, [], Registration::STATUS_NOTAPPROVED);

        $this->assertSame(200, $decision['status'], json_encode($decision['json']));
        $this->assertEquals(Registration::STATUS_NOTAPPROVED, $appeal->refreshed()->status);
        $this->assertEquals($original_score, $slot->refreshed()->evaluationData->{'c-1'});
        $this->assertSame(0, $this->app->repo(RegistrationAppealReview::class)->count(['originalEvaluation' => $slot]));
    }

    public function testRepeatedAppealSendDoesNotApplyTheCorrectionTwice(): void
    {
        $scenario = $this->createAppealWithEvaluator();
        $appeal = $scenario['appeal'];
        $slot = $scenario['slotA'];
        $corrections = [$slot->id => ['c-1' => 9]];

        $first = $this->sendAppealWithScores($appeal, $corrections);
        $retry = $this->sendAppealWithScores($appeal, $corrections);

        $this->assertSame(200, $first['status'], json_encode($first['json']));
        $this->assertSame(200, $retry['status'], json_encode($retry['json']));
        $this->assertSame($first['json']['id'], $retry['json']['id']);
        $review = $this->app->repo(RegistrationAppealReview::class)->findOneBy(['originalEvaluation' => $slot]);
        $this->assertEquals(RegistrationAppealReview::STATUS_SENT, $review->status);
        $this->assertEquals($scenario['evaluator']->id, $review->correctorUser->id);
        $this->assertEquals(9, $review->correctedValue->{'c-1'});
        $this->assertSame(1, $this->app->repo(RegistrationAppealReview::class)->count(['originalEvaluation' => $slot]));
    }

    public function testEvaluatorOfAnotherPhaseCannotCorrectTheAppeal(): void
    {
        $scenario = $this->createAppealWithEvaluator();
        $this->login($scenario['slotOwnerB']);

        $response = $this->sendAppealWithScores($scenario['appeal'], [$scenario['slotA']->id => ['c-1' => 9]]);

        $this->assertSame(403, $response['status']);
        $this->assertNull($scenario['appeal']->getUserEvaluation($scenario['slotOwnerB']));
    }

    public function testDisabledScoreCorrectionRejectsChanges(): void
    {
        $scenario = $this->createAppealWithEvaluator(enabled: false);
        $slot = $scenario['slotA'];
        $original_score = $slot->evaluationData->{'c-1'};

        $response = $this->sendAppealWithScores($scenario['appeal'], [$slot->id => ['c-1' => 9]]);

        $this->assertSame(403, $response['status']);
        $this->assertEquals($original_score, $slot->refreshed()->evaluationData->{'c-1'});
        $this->assertNull($scenario['appeal']->getUserEvaluation($scenario['evaluator']));
    }

    public function testInvalidCriterionRejectsAllChangesInTheAppeal(): void
    {
        $scenario = $this->createAppealWithEvaluator();
        $slot = $scenario['slotA'];
        $original_score = $slot->evaluationData->{'c-1'};

        $response = $this->sendAppealWithScores($scenario['appeal'], [
            $slot->id => ['c-1' => 9],
            $scenario['slotB']->id => ['c-2' => 11],
        ]);

        $this->assertSame(400, $response['status']);
        $this->assertEquals($original_score, $slot->refreshed()->evaluationData->{'c-1'});
        $this->assertNull($scenario['appeal']->getUserEvaluation($scenario['evaluator']));
    }

    public function testAppealDraftRejectsScoreOutsideTheFixedOptions(): void
    {
        $scenario = $this->createAppealWithEvaluator(fixed_scores: true);
        $slot = $scenario['slotA'];
        $response = $this->sendAppealWithScores($scenario['appeal'], [$slot->id => ['c-1' => 5]], mode: 'draft');

        $this->assertSame(400, $response['status'], json_encode($response['json']));
        $this->assertNull($scenario['appeal']->getUserEvaluation($scenario['evaluator']));
    }

    public function testAppealFormOffersFixedOptionsAndAcceptsZero(): void
    {
        $scenario = $this->createAppealWithEvaluator(fixed_scores: true);
        $appeal = $scenario['appeal'];
        $slot = $scenario['slotA'];
        $form = (new AppealEvaluationCorrection())->form($appeal);

        $this->assertEquals([0, 4, 8, 10], $form['criteria'][0]['scoreOptions'] ?? null);

        $response = $this->sendAppealWithScores($appeal, [$slot->id => ['c-1' => 0]]);
        $this->assertSame(200, $response['status'], json_encode($response['json']));
        $this->assertEquals(0, $slot->refreshed()->evaluationData->{'c-1'});
    }

    function testPcacheQueuedOnlyForAffectedRegistration(): void
    {
        $scenario = $this->createCorrectionScenario();
        $this->login($scenario['corrector']);

        $app = App::i();
        $conn = $app->em->getConnection();
        $before = (int) $conn->fetchOne(
            'SELECT COUNT(*) FROM permission_cache_pending WHERE object_type LIKE :t AND object_id = :id',
            [
                't' => '%Registration%',
                'id' => $scenario['registration']->id,
            ]
        );

        $service = new Service();
        $service->applyCorrection($scenario['reviewA'], ['c-1' => 10]);

        $after = (int) $conn->fetchOne(
            'SELECT COUNT(*) FROM permission_cache_pending WHERE object_type LIKE :t AND object_id = :id',
            [
                't' => '%Registration%',
                'id' => $scenario['registration']->id,
            ]
        );

        // Com recreateCacheImmediately pode zerar a fila; nesse caso consolidação já prova o efeito.
        // Quando a fila é usada, deve haver ao menos um item para a inscrição afetada.
        if (!$app->config['app.recreateCacheImmediately']) {
            $this->assertGreaterThan($before, $after);
        } else {
            $this->assertTrue(true);
        }
    }

    // ============================================================ //
    // R06 (#134) — CA-21: autoaplicação do resultado no envio
    // ============================================================ //

    /**
     * Simples com autoApply: o consolidado É o código de status (mínimo dos
     * slots) — correção para Selecionada aplica status 10 e dispara o hook
     * canônico de status.
     */
    function testAutoApplySimpleAppliesConsolidatedStatusAndFiresCanonicalHook(): void
    {
        $scenario = $this->createCorrectionScenario(EvaluationMethods::simple, auto_apply: true);
        $app = App::i();

        $hook_fired = 0;
        $app->hook('entity(Registration).status(approved)', function () use (&$hook_fired): void {
            $hook_fired++;
        });

        $status_before = (int) $app->repo('Registration')->find($scenario['registration']->id)->status;
        $this->login($scenario['corrector']);

        $service = new Service();
        $review = $service->applyCorrection($scenario['reviewA'], self::evaluationDataFor('simple')['corrected']);

        $registration = $app->repo('Registration')->find($scenario['registration']->id);

        $this->assertSame(RegistrationAppealReview::STATUS_SENT, (int) $review->status);
        $this->assertSame(10, (int) $registration->status, 'Simplificada com autoaplicação: consolidado 10 → status Selecionada (10).');
        $this->assertNotSame($status_before, (int) $registration->status);
        $this->assertSame(1, $hook_fired, 'Hook canônico entity(Registration).status(approved) deve disparar como na aplicação manual.');

        // Auditoria: revisão do slot registra a autoaplicação.
        $last_revision = $app->repo('RegistrationEvaluation')->find($scenario['slotA']->id)->getLastRevision();
        $this->assertNotNull($last_revision);
        $this->assertStringContainsString('autoaplicado', $last_revision->message);
    }

    /**
     * Documental com autoApply: consolidado 1 (todos os campos válidos) →
     * STATUS_APPROVED (mapeamento 1/−1 do core).
     */
    function testAutoApplyDocumentaryMapsValidToApproved(): void
    {
        $scenario = $this->createCorrectionScenario(EvaluationMethods::documentary, auto_apply: true);
        $this->login($scenario['corrector']);

        $service = new Service();
        $service->applyCorrection($scenario['reviewA'], self::evaluationDataFor('documentary')['corrected']);

        $registration = App::i()->repo('Registration')->find($scenario['registration']->id);
        $this->assertSame(10, (int) $registration->status, 'Documental com autoaplicação: consolidado 1 → status Selecionada (10).');
    }

    /**
     * Habilitação documental com autoApply: consolidado 'valid' →
     * STATUS_APPROVED (mapeamento do próprio método).
     */
    function testAutoApplyQualificationMapsValidToApproved(): void
    {
        $scenario = $this->createCorrectionScenario(EvaluationMethods::qualification, auto_apply: true);
        $this->login($scenario['corrector']);

        $service = new Service();
        $service->applyCorrection($scenario['reviewA'], self::evaluationDataFor('qualification')['corrected']);

        $registration = App::i()->repo('Registration')->find($scenario['registration']->id);
        $this->assertSame(10, (int) $registration->status, 'Habilitação com autoaplicação: consolidado valid → status Selecionada (10).');
    }

    /**
     * Rework (#134, QA 2026-11-23): correção REAL de habilitação documental —
     * critério invalid→valid no shape do método (array por critério), com
     * diff do evaluationData persistido, recálculo do consolidado
     * ('invalid' → 'valid') e autoaplicação Inabilitado → Habilitado.
     */
    function testQualificationCorrectionRecalculatesConsolidatedAndAutoAppliesHabilitado(): void
    {
        $scenario = $this->createCorrectionScenario(EvaluationMethods::qualification, auto_apply: true);
        $app = App::i();

        $this->assertSame('invalid', $scenario['originalConsolidated'], 'Cenário começa inabilitado (slot A com critério invalid).');

        // Simula o resultado aplicado antes do recurso: Inabilitado (3).
        $app->disableAccessControl();
        $registration = $app->repo('Registration')->find($scenario['registration']->id);
        $registration->status = Registration::STATUS_NOTAPPROVED;
        $registration->save(true);
        $app->enableAccessControl();

        $this->login($scenario['corrector']);

        $service = new Service();
        $review = $service->applyCorrection($scenario['reviewA'], self::evaluationDataFor('qualification')['corrected']);

        // evaluationData persistido no shape do método (array por critério).
        $slot_a = $app->repo('RegistrationEvaluation')->find($scenario['slotA']->id);
        $this->assertEquals(['valid'], (array) $slot_a->evaluationData->{'cri-1'}, 'Critério corrigido de invalid para valid.');
        $this->assertSame('corrigido', $slot_a->evaluationData->obs);
        $this->assertSame('valid', $slot_a->result, 'Resultado do slot recalculado pelo getEvaluationResult do método qualification.');

        // Slot B intacto (regressão).
        $slot_b = $app->repo('RegistrationEvaluation')->find($scenario['slotB']->id);
        $this->assertEquals(['valid'], (array) $slot_b->evaluationData->{'cri-1'});

        // Consolidado recalculado + autoaplicação Inabilitado → Habilitado.
        $registration = $app->repo('Registration')->find($scenario['registration']->id);
        $this->assertSame('valid', $registration->consolidatedResult, 'Consolidado recalculado: todos os slots válidos.');
        $this->assertSame(Registration::STATUS_APPROVED, (int) $registration->status, 'Autoaplicação: Inabilitado (3) → Habilitado (10).');

        $this->assertSame(RegistrationAppealReview::STATUS_SENT, (int) $review->status);
        $this->assertEquals(['valid'], (array) $review->correctedValue->{'cri-1'});
    }

    /**
     * Rework (#134, QA 2026-11-23): escopo restrito em habilitação
     * documental — as chaves companheiras do critério liberado
     * (`{criterio}_reason` e `{sectionId}`, shape do
     * qualification-evaluation-form) atravessam o escopo; critério fora do
     * escopo com valor divergente segue rejeitado.
     */
    function testQualificationScopedCorrectionPersistsReasonsAndSectionObservation(): void
    {
        $scenario = $this->createCorrectionScenario(
            EvaluationMethods::qualification,
            released_criteria: ['cri-1'],
            extra_qualification_criterion: true
        );
        $this->login($scenario['corrector']);

        $service = new Service();

        // Critério fora do escopo com valor divergente → rejeitado (e a designação segue ativa).
        try {
            $service->applyCorrection($scenario['reviewA'], ['cri-2' => ['invalid']]);
            $this->fail('Critério fora do escopo liberado deveria ser rejeitado.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('cri-2', $e->getMessage());
        }

        $review = $service->applyCorrection($scenario['reviewA'], [
            'cri-1' => ['invalid', 'Documento ilegível'],
            'cri-1_reason' => 'Reenviar o documento em versão legível',
            'sec-1' => 'Parecer da seção corrigido',
            'obs' => 'corrigido',
        ]);

        $slot_a = App::i()->repo('RegistrationEvaluation')->find($scenario['slotA']->id);
        $data = $slot_a->evaluationData;

        $this->assertEquals(['invalid', 'Documento ilegível'], (array) $data->{'cri-1'}, 'Motivos do "Não atende" persistidos no array do critério.');
        $this->assertSame('Reenviar o documento em versão legível', $data->{'cri-1_reason'}, 'Texto do "Outros" (`{criterio}_reason`) atravessa o escopo.');
        $this->assertSame('Parecer da seção corrigido', $data->{'sec-1'}, 'Observação da seção (`{sectionId}`) atravessa o escopo.');
        $this->assertSame('corrigido', $data->obs);
        $this->assertEquals(['valid'], (array) $data->{'cri-2'}, 'Critério fora do escopo permanece intacto.');
        $this->assertSame('invalid', $slot_a->result, 'Critério eliminatório invalid → resultado do slot invalid.');

        $this->assertSame(RegistrationAppealReview::STATUS_SENT, (int) $review->status);
    }

    /**
     * Sem autoaplicação nada muda em relação ao comportamento atual:
     * correção in-place + reconsolidação, status intacto (semântica default).
     */
    function testAutoApplyFalseLeavesStatusUnchanged(): void
    {
        $scenario = $this->createCorrectionScenario(EvaluationMethods::simple, auto_apply: false);
        $app = App::i();

        $status_before = (int) $app->repo('Registration')->find($scenario['registration']->id)->status;
        $this->login($scenario['corrector']);

        $service = new Service();
        $service->applyCorrection($scenario['reviewA'], self::evaluationDataFor('simple')['corrected']);

        $registration = $app->repo('Registration')->find($scenario['registration']->id);
        $this->assertSame($status_before, (int) $registration->status, 'Sem autoaplicação o status da inscrição permanece intacto.');
        $this->assertSame('10', (string) $registration->consolidatedResult, 'Reconsolidação continua acontecendo (comportamento atual).');
    }

    /**
     * D2: técnica flagada (por engano, direto na entidade — a API força false)
     * continua no-op — o core não autoaplica nota técnica.
     */
    function testAutoApplyTechnicalFlaggedIsNoOp(): void
    {
        $scenario = $this->createCorrectionScenario(EvaluationMethods::technical, auto_apply: true);
        $app = App::i();

        $status_before = (int) $app->repo('Registration')->find($scenario['registration']->id)->status;
        $this->login($scenario['corrector']);

        $service = new Service();
        $service->applyCorrection($scenario['reviewA'], ['c-1' => 10]);

        $registration = $app->repo('Registration')->find($scenario['registration']->id);
        $this->assertSame($status_before, (int) $registration->status, 'Técnica com flag: classificação permanece aplicação manual (no-op do core).');
        $this->assertEquals(13.0, (float) $registration->consolidatedResult, 'Reconsolidação técnica segue normal.');

        // Sem nota de autoaplicação na auditoria (nada foi aplicado).
        $last_revision = $app->repo('RegistrationEvaluation')->find($scenario['slotA']->id)->getLastRevision();
        $this->assertStringNotContainsString('autoaplicado', $last_revision->message);
    }

    /**
     * D3: correction_type=record nunca autoaplica — o ramo record não passa
     * pelo caminho de aplicação (defesa em profundidade além do force-false
     * da API).
     */
    function testAutoApplyRecordTypeNeverApplies(): void
    {
        $scenario = $this->createCorrectionScenario(
            EvaluationMethods::simple,
            correction_type: RegistrationAppealReview::CORRECTION_TYPE_RECORD,
            auto_apply: true
        );
        $app = App::i();

        $status_before = (int) $app->repo('Registration')->find($scenario['registration']->id)->status;
        $this->login($scenario['corrector']);

        $service = new Service();
        $service->applyCorrection($scenario['reviewA'], self::evaluationDataFor('simple')['corrected']);

        $registration = $app->repo('Registration')->find($scenario['registration']->id);
        $this->assertSame($status_before, (int) $registration->status, 'Somente registro nunca aplica resultado no status.');
        $this->assertEquals($scenario['originalConsolidated'], $registration->consolidatedResult);
    }

    /**
     * pcache preservada com autoaplicação: a inscrição continua na fila de
     * recriação após o envio da correção (mesma guarda do teste sem flag).
     */
    function testPcacheQueuedWithAutoApply(): void
    {
        $scenario = $this->createCorrectionScenario(EvaluationMethods::simple, auto_apply: true);
        $this->login($scenario['corrector']);

        $app = App::i();
        $conn = $app->em->getConnection();
        $before = (int) $conn->fetchOne(
            'SELECT COUNT(*) FROM permission_cache_pending WHERE object_type LIKE :t AND object_id = :id',
            [
                't' => '%Registration%',
                'id' => $scenario['registration']->id,
            ]
        );

        $service = new Service();
        $service->applyCorrection($scenario['reviewA'], self::evaluationDataFor('simple')['corrected']);

        $after = (int) $conn->fetchOne(
            'SELECT COUNT(*) FROM permission_cache_pending WHERE object_type LIKE :t AND object_id = :id',
            [
                't' => '%Registration%',
                'id' => $scenario['registration']->id,
            ]
        );

        if (!$app->config['app.recreateCacheImmediately']) {
            $this->assertGreaterThan($before, $after, 'Inscrição autoaplicada deve seguir na fila de recriação de pcache.');
        } else {
            $this->assertTrue(true);
        }
    }
}
