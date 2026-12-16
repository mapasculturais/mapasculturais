<?php

namespace Test;

use EvaluationMethodTechnical\Quotas;
use EvaluationMethodTechnical\QuotaRanking;
use EvaluationMethodTechnical\QuotaRankingHooks;
use MapasCulturais\API;
use MapasCulturais\ApiQuery;
use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\User;
use Tests\Abstract\TestCase;
use Tests\Builders\PhasePeriods\ConcurrentEndingAfter;
use Tests\Builders\PhasePeriods\Past;
use Tests\Directors\QuotaRegistrationDirector;
use Tests\Enums\EvaluationMethods;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RegistrationDirector;
use Tests\Traits\RequestFactory;
use Tests\Traits\RevisionCleanup;
use Tests\Traits\UserDirector;

/**
 * Classificação final com cotas gravada em segundo plano (quota_rank + quota_ranking_data)
 * e espelhada nas fases seguintes à avaliação técnica.
 */
class QuotaRankingTest extends TestCase
{
    use OpportunityBuilder,
        RegistrationDirector,
        RequestFactory,
        RevisionCleanup,
        UserDirector;

    protected QuotaRegistrationDirector $quotaRegistrationDirector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->quotaRegistrationDirector = new QuotaRegistrationDirector($this->opportunityBuilder, $this->registrationDirector);

        QuotaRanking::resetMarked();
        QuotaRankingHooks::resetCaches();
    }

    // ------------------------------------------------------------------
    // cenário
    // ------------------------------------------------------------------

    /**
     * Edital: fase 1 (cotas) → documental → técnica (4 vagas, 2 cotas, nota de corte 40) → fase simples seguinte
     *
     * @return array{first: Opportunity, technical: Opportunity, following: Opportunity}
     */
    private function createOpportunity(User $admin, bool $with_quotas = true): array
    {
        $builder = $this->opportunityBuilder
            ->reset(owner: $admin->profile, owner_entity: $admin->profile)
            ->fillRequiredProperties()
            ->setVacancies(4)
            ->firstPhase()
                ->setRegistrationPeriod(new Past)
                ->enableQuotaQuestion()
                ->save()
                ->createStep('Etapa 1')
                ->createOwnerField('raca', 'raca', 'Raça/Cor', required: false)
                ->createOwnerField('pessoaDeficiente', 'pessoaDeficiente', 'Pessoa com Deficiência', required: false)
                ->save()
                ->done()
            ->addEvaluationPhase(EvaluationMethods::documentary)
                ->setEvaluationPeriod(new ConcurrentEndingAfter)
                ->setAutoApplicationAllowed(true)
                ->save()
                ->done();

        $technical = $builder
            ->addEvaluationPhase(EvaluationMethods::technical)
                ->setEvaluationPeriod(new ConcurrentEndingAfter)
                ->setCutoffScore(40.0)
                ->save();

        if ($with_quotas) {
            $technical
                ->config()
                    ->quota()
                        ->addRule('Pessoas Negras', 1)
                            ->addRuleField('raca', ['Preta', 'Parda'])
                        ->addRule('Indígenas', 1)
                            ->addRuleField('raca', ['Indígena'])
                    ->done()
                ->done();
        }

        $technical->done()->save();

        $following = $this->opportunityBuilder
            ->addEvaluationPhase(EvaluationMethods::simple)
                ->setEvaluationPeriod(new ConcurrentEndingAfter)
                ->save()
                ->getInstance()
                ->opportunity;

        $first = $this->opportunityBuilder->save()->refresh()->getInstance();
        $technical_phase = $this->getTechnicalPhase($first);

        return ['first' => $first, 'technical' => $technical_phase, 'following' => $following->refreshed()];
    }

    private function getTechnicalPhase(Opportunity $opportunity): Opportunity
    {
        foreach ($opportunity->refreshed()->allPhases as $phase) {
            $em = $phase->evaluationMethodConfiguration;
            if ($em && $em->type->id === 'technical') {
                return $phase;
            }
        }

        $this->fail('Fase técnica não encontrada');
    }

    /**
     * Cria as inscrições, propaga para a fase técnica (copiando os campos de cota) e para a fase seguinte
     *
     * @return Registration[] inscrições da fase técnica
     */
    private function createRegistrations(array $scenario, array $first_phase_registrations): array
    {
        $technical = $scenario['technical'];
        $following = $scenario['following'];
        $first = $scenario['first'];
        $app = App::i();
        $repo = $app->repo('Registration');

        foreach ($first_phase_registrations as $registration) {
            $registration->setStatusToApproved(true);
            $this->detachFlushedRevisions();
        }

        $technical->syncRegistrations($first_phase_registrations);
        $this->processJobs();

        $technical_registrations = [];

        foreach ($first_phase_registrations as $registration) {
            $registration = $registration->refreshed();
            $technical_registration = $repo->findOneBy(['number' => $registration->number, 'opportunity' => $technical]);

            if (!$technical_registration) {
                continue;
            }

            foreach ($first->registrationFieldConfigurations as $field) {
                $field_name = $field->fieldName;
                if (isset($registration->$field_name)) {
                    $technical_registration->$field_name = $registration->$field_name;
                }
            }

            $technical_registration->range = $registration->range;
            $technical_registration->proponentType = $registration->proponentType;
            $technical_registration->appliedForQuota = $registration->appliedForQuota;
            $technical_registration->save(true);

            $app->conn->executeQuery(
                'UPDATE registration SET score = :score, eligible = true WHERE id = :id',
                ['id' => $technical_registration->id, 'score' => $registration->score]
            );

            $technical_registrations[] = $technical_registration->refreshed();
            $this->detachFlushedRevisions();
        }

        foreach ($technical_registrations as $registration) {
            $registration->setStatusToApproved(true);
            $this->detachFlushedRevisions();
        }

        $following->syncRegistrations($technical_registrations);
        $this->processJobs();

        /*
         * Aprovar uma inscrição consolida o resultado e zera a nota (não há avaliações no cenário):
         * regrava a nota original e o indicador de cota nas inscrições da técnica e da fase seguinte.
         */
        foreach ($first_phase_registrations as $registration) {
            $app->conn->executeQuery(
                'UPDATE registration SET score = :score, eligible = true WHERE number = :number AND opportunity_id IN (:technical, :following)',
                [
                    'score' => $app->conn->fetchOne('SELECT score FROM registration WHERE id = :id', ['id' => $registration->id]),
                    'number' => $registration->number,
                    'technical' => $technical->id,
                    'following' => $following->id,
                ]
            );
        }

        return $technical_registrations;
    }

    /**
     * Cenário pequeno (8 inscrições) para os testes ficarem rápidos:
     * 4 vagas, cota "Pessoas Negras" (1) e "Indígenas" (1), nota de corte 40.
     * As duas cotistas (Preta 70 e Indígena 60) ficam fora das 4 primeiras por nota,
     * então entram nas vagas substituindo inscrições da ampla concorrência.
     */
    private function smallScenarioData(): array
    {
        return [
            ['raca' => 'Branca', 'score' => 95.0],
            ['raca' => 'Branca', 'score' => 90.0],
            ['raca' => 'Branca', 'score' => 85.0],
            ['raca' => 'Branca', 'score' => 80.0],
            ['raca' => 'Preta', 'score' => 70.0],
            ['raca' => 'Indígena', 'score' => 60.0],
            ['raca' => 'Branca', 'score' => 30.0],
            ['raca' => 'Branca', 'score' => 20.0],
        ];
    }

    /**
     * @return array{admin: User, scenario: array, registrations: Registration[]}
     */
    private function createRankedScenario(): array
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $scenario = $this->createOpportunity($admin);
        $first_phase_registrations = $this->quotaRegistrationDirector->createRegistrationsFromData($this->smallScenarioData());
        $registrations = $this->createRegistrations($scenario, $first_phase_registrations);

        // zera qualquer marcação feita durante a montagem do cenário
        $this->resetRankingState();

        return ['admin' => $admin, 'scenario' => $scenario, 'registrations' => $registrations];
    }

    /**
     * No cenário não há avaliações: a primeira consolidação do resultado zera a nota gravada à mão
     * e (corretamente) marca a classificação. Consolida uma vez e zera a marcação, para que os testes
     * de "não marca" meçam só a mudança que fazem.
     *
     * @param Registration[] $registrations inscrições da fase técnica
     */
    private function settleConsolidation(array $registrations): void
    {
        foreach ($registrations as $registration) {
            App::i()->repo('Registration')->find($registration->id)->consolidateResult(true);
        }

        $this->resetRankingState();
    }

    private function resetRankingState(): void
    {
        $conn = App::i()->conn;
        $conn->executeQuery('DELETE FROM quota_ranking_state');
        $conn->executeQuery("DELETE FROM job WHERE name = :type", ['type' => 'RecalculateQuotaRanking']);
        QuotaRanking::resetMarked();
    }

    private function rankingRows(int $phase_id): array
    {
        $rows = App::i()->conn->fetchAllAssociative(
            'SELECT number, quota_rank, quota_ranking_data FROM registration WHERE opportunity_id = :id ORDER BY number',
            ['id' => $phase_id]
        );

        $result = [];
        foreach ($rows as $row) {
            $result[$row['number']] = [
                'rank' => $row['quota_rank'] === null ? null : (int) $row['quota_rank'],
                'data' => $row['quota_ranking_data'] === null ? null : json_decode($row['quota_ranking_data'], true),
            ];
        }

        return $result;
    }

    /**
     * Número de uma inscrição que existe na fase técnica e na fase seguinte
     */
    /**
     * Cria a fase de recurso da fase informada, pela mesma ação usada na tela
     */
    private function createAppealPhaseFor(Opportunity $parent): Opportunity
    {
        $app = App::i();

        // depois de montar o cenário os objetos ficam soltos do Doctrine (inclusive o usuário logado,
        // cujo perfil vira dono da nova fase): recarrega o usuário e a fase
        $this->login($app->repo('User')->find($app->user->id));
        $parent = $app->repo('Opportunity')->find($parent->id);

        $app->request = $this->requestFactory->mapasPOST('opportunity', 'createAppealPhase', [$parent->id], ['id' => $parent->id]);
        $app->response = new \Laminas\Diactoros\Response();
        $controller = $app->controller('opportunity');
        $controller->setRequestData(['id' => $parent->id]);

        try {
            $controller->callAction('POST', 'createAppealPhase', []);
        } catch (\MapasCulturais\Exceptions\Halt) {
        }

        $parent = $app->repo('Opportunity')->find($parent->id);
        $this->assertInstanceOf(Opportunity::class, $parent->appealPhase, 'A fase de recurso deve ter sido criada');

        return $parent->appealPhase;
    }

    private function numberInBothPhases(int $technical_id, int $following_id): string
    {
        $number = App::i()->conn->fetchOne(
            'SELECT t.number FROM registration t JOIN registration f ON f.number = t.number AND f.opportunity_id = :following
              WHERE t.opportunity_id = :technical ORDER BY t.number LIMIT 1',
            ['technical' => $technical_id, 'following' => $following_id]
        );

        $this->assertNotFalse($number, 'Deve existir uma inscrição nas duas fases');

        return (string) $number;
    }

    /**
     * Executa o job de recálculo da fila.
     *
     * Não usa processJobs(): App::executeJob() devolve (int) do id md5 do job, que vira 0 quando o
     * hash começa com letra, e o laço de processJobs() para no primeiro job. Aqui o job de recálculo
     * é posto na frente da fila e executado uma vez.
     */
    private function runQuotaRankingJob(): void
    {
        $app = App::i();
        $app->conn->executeQuery(
            "UPDATE job SET next_execution_timestamp = '2000-01-01 00:00:00' WHERE name = :name AND status = 0",
            ['name' => 'RecalculateQuotaRanking']
        );

        $user = $app->user;
        $app->executeJob('2100-01-01 00:00');
        $this->login($user);
    }

    private function state(int $phase_id): ?array
    {
        return QuotaRanking::getState($phase_id);
    }

    private function jobCount(): int
    {
        return (int) App::i()->conn->fetchOne("SELECT COUNT(*) FROM job WHERE name = :type", ['type' => 'RecalculateQuotaRanking']);
    }

    // ------------------------------------------------------------------
    // cálculo e gravação
    // ------------------------------------------------------------------

    function testRecalculateStoresPositionsInTheSameOrderAsTheQuotaCalculation()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();
        $technical = $scenario['technical'];

        $total = QuotaRanking::recalculate($technical->id);

        $expected = Quotas::instance($technical->id)->getRegistrationsOrderByScoreConsideringQuotas();
        $this->assertCount($total, $expected);
        $this->assertGreaterThan(0, $total);

        $rows = $this->rankingRows($technical->id);

        $position = 0;
        foreach ($expected as $registration) {
            $position++;
            $this->assertSame($position, $rows[$registration->number]['rank'], "Posição da inscrição {$registration->number}");
        }

        $ranks = array_filter(array_column($rows, 'rank'), fn($rank) => $rank !== null);
        sort($ranks);
        $this->assertSame(range(1, count($ranks)), $ranks, 'As posições devem ser contínuas, de 1 a N');
    }

    function testFollowingPhaseReceivesTheSamePositionAndReason()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();

        QuotaRanking::recalculate($scenario['technical']->id);

        $technical_rows = $this->rankingRows($scenario['technical']->id);
        $following_rows = $this->rankingRows($scenario['following']->id);

        $this->assertNotEmpty($following_rows);

        foreach ($following_rows as $number => $row) {
            $this->assertSame($technical_rows[$number]['rank'], $row['rank'], "Posição da inscrição {$number} na fase seguinte");
            $this->assertSame($technical_rows[$number]['data'], $row['data'], "Motivo da inscrição {$number} na fase seguinte");
        }
    }

    function testOrderingFollowingPhaseByQuotaRankMirrorsTheTechnicalPhaseOrder()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();
        $technical = $scenario['technical'];
        $following = $scenario['following'];

        QuotaRanking::recalculate($technical->id);

        $app = App::i();
        $controller = $app->controller('opportunity');

        $technical_order = array_map(
            fn($registration) => $registration['number'],
            $controller->apiFindRegistrations($technical, ['@select' => 'number', '@order' => '@quota'], true)->registrations
        );

        $following_query = new ApiQuery(Registration::class, [
            '@select' => 'number,quotaRank',
            'opportunity' => API::EQ($following->id),
            '@order' => 'quotaRank ASC',
        ]);
        $following_order = array_map(fn($registration) => $registration['number'], $following_query->find());

        $this->assertSame(
            array_values(array_intersect($technical_order, $following_order)),
            $following_order,
            'A fase seguinte deve ordenar exatamente como a classificação final da técnica'
        );
    }

    function testRankingDataExplainsPositionQuotasCutoffAndVacancies()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();
        $technical = $scenario['technical'];

        QuotaRanking::recalculate($technical->id);

        $rows = $this->rankingRows($technical->id);

        $within = 0;
        $below_cutoff = 0;
        $using_quota = 0;

        foreach ($rows as $row) {
            $data = $row['data'];
            $this->assertIsArray($data);

            foreach (['quotas', 'usingQuota', 'replacedBy', 'appliedForQuota', 'tiebreaker', 'region', 'range', 'withinVacancies', 'belowCutoff', 'technicalPhaseId'] as $key) {
                $this->assertArrayHasKey($key, $data, "Chave {$key} deve existir no motivo da posição");
            }

            $this->assertSame($technical->id, $data['technicalPhaseId']);

            $within += $data['withinVacancies'] ? 1 : 0;
            $below_cutoff += $data['belowCutoff'] ? 1 : 0;
            $using_quota += $data['usingQuota'] ? 1 : 0;
        }

        $this->assertSame(4, $within, 'Devem estar dentro das vagas exatamente as 4 vagas do edital');
        $this->assertGreaterThan(0, $below_cutoff, 'As inscrições com nota abaixo da nota de corte (40) devem ser marcadas');
        $this->assertGreaterThan(0, $using_quota, 'Deve haver inscrições ocupando vaga pela cota');

        foreach ($rows as $row) {
            if ($row['data']['belowCutoff']) {
                $this->assertFalse($row['data']['withinVacancies'], 'Quem está abaixo da nota de corte não ocupa vaga');
            }
        }
    }

    function testReplacedByPointsToTheQuotaRegistrationThatTookTheVacancy()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();
        $technical = $scenario['technical'];

        QuotaRanking::recalculate($technical->id);

        $rows = $this->rankingRows($technical->id);

        $replaced = array_filter($rows, fn($row) => !empty($row['data']['replacedBy']));
        $this->assertNotEmpty($replaced, 'No cenário ideal, cotistas substituem inscrições da ampla concorrência');

        foreach ($replaced as $number => $row) {
            $replacer_number = $row['data']['replacedBy']['number'];
            $this->assertSame('quota', $row['data']['replacedBy']['reason']);
            $this->assertArrayHasKey($replacer_number, $rows);
            $this->assertStringContainsString((string) $number, (string) $rows[$replacer_number]['data']['usingQuota'], 'O cotista deve registrar quem ele substituiu');
            $this->assertFalse($row['data']['withinVacancies'], 'Quem foi substituída perdeu a vaga');
        }
    }

    function testRecalculateTwiceWithoutChangesDoesNotRewriteRows()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();
        $technical = $scenario['technical'];

        QuotaRanking::recalculate($technical->id);
        $first = $this->rankingRows($technical->id);

        QuotaRanking::recalculate($technical->id);
        $second = $this->rankingRows($technical->id);

        $this->assertSame($first, $second);

        $conn = App::i()->conn;
        $xmin_before = $conn->fetchAllKeyValue('SELECT id, xmin::text FROM registration WHERE opportunity_id = :id', ['id' => $technical->id]);
        QuotaRanking::recalculate($technical->id);
        $xmin_after = $conn->fetchAllKeyValue('SELECT id, xmin::text FROM registration WHERE opportunity_id = :id', ['id' => $technical->id]);

        $this->assertSame($xmin_before, $xmin_after, 'Nenhuma linha deve ser reescrita quando nada mudou');
    }

    function testRegistrationLeavingTheListLosesThePositionInAllPhases()
    {
        ['scenario' => $scenario, 'registrations' => $registrations] = $this->createRankedScenario();
        $technical = $scenario['technical'];
        $following = $scenario['following'];

        QuotaRanking::recalculate($technical->id);

        $number = $this->numberInBothPhases($technical->id, $following->id);
        $removed_id = (int) App::i()->conn->fetchOne('SELECT id FROM registration WHERE opportunity_id = :o AND number = :n', ['o' => $technical->id, 'n' => $number]);

        $this->assertNotNull($this->rankingRows($technical->id)[$number]['rank']);
        $this->assertNotNull($this->rankingRows($following->id)[$number]['rank']);

        App::i()->conn->executeQuery('UPDATE registration SET status = :status WHERE id = :id', [
            'status' => Registration::STATUS_TRASH,
            'id' => $removed_id,
        ]);

        QuotaRanking::recalculate($technical->id);

        $this->assertNull($this->rankingRows($technical->id)[$number]['rank']);
        $this->assertNull($this->rankingRows($technical->id)[$number]['data']);
        $this->assertNull($this->rankingRows($following->id)[$number]['rank']);

        $ranks = array_filter(array_column($this->rankingRows($technical->id), 'rank'), fn($rank) => $rank !== null);
        sort($ranks);
        $this->assertSame(range(1, count($ranks)), $ranks, 'As posições continuam contínuas depois da saída');
    }

    function testFollowingPhaseRegistrationWithoutRankedCounterpartLosesStaleRank()
    {
        ['scenario' => $scenario, 'registrations' => $registrations] = $this->createRankedScenario();
        $technical = $scenario['technical'];
        $following = $scenario['following'];

        QuotaRanking::recalculate($technical->id);

        $conn = App::i()->conn;
        $number = $this->numberInBothPhases($technical->id, $following->id);

        $conn->executeQuery('UPDATE registration SET quota_rank = NULL, quota_ranking_data = NULL WHERE opportunity_id = :id AND number = :number', ['id' => $technical->id, 'number' => $number]);
        $conn->executeQuery('UPDATE registration SET quota_rank = 99, quota_ranking_data = :data WHERE opportunity_id = :id AND number = :number', ['id' => $following->id, 'number' => $number, 'data' => '{"x":1}']);

        QuotaRanking::copyToPhase($technical->id, $following->id);

        $row = $this->rankingRows($following->id)[$number];
        $this->assertNull($row['rank']);
        $this->assertNull($row['data']);
    }

    function testCopyFromPreviousRegistrationCopiesPositionAndReason()
    {
        ['scenario' => $scenario, 'registrations' => $registrations] = $this->createRankedScenario();
        $technical = $scenario['technical'];
        $following = $scenario['following'];

        QuotaRanking::recalculate($technical->id);

        $conn = App::i()->conn;
        $number = $this->numberInBothPhases($technical->id, $following->id);
        $technical_id = (int) $conn->fetchOne('SELECT id FROM registration WHERE opportunity_id = :o AND number = :n', ['o' => $technical->id, 'n' => $number]);
        $following_id = (int) $conn->fetchOne('SELECT id FROM registration WHERE opportunity_id = :o AND number = :n', ['o' => $following->id, 'n' => $number]);

        $conn->executeQuery('UPDATE registration SET quota_rank = NULL, quota_ranking_data = NULL WHERE id = :id', ['id' => $following_id]);

        QuotaRanking::copyFromPreviousRegistration($following_id, $technical_id);

        $this->assertSame($this->rankingRows($technical->id)[$number], $this->rankingRows($following->id)[$number]);
    }

    function testCopyFromPreviousRegistrationDoesNothingWhenPreviousHasNoPosition()
    {
        ['scenario' => $scenario, 'registrations' => $registrations] = $this->createRankedScenario();
        $technical = $scenario['technical'];
        $following = $scenario['following'];

        $conn = App::i()->conn;
        $number = $this->numberInBothPhases($technical->id, $following->id);
        $technical_id = (int) $conn->fetchOne('SELECT id FROM registration WHERE opportunity_id = :o AND number = :n', ['o' => $technical->id, 'n' => $number]);
        $following_id = (int) $conn->fetchOne('SELECT id FROM registration WHERE opportunity_id = :o AND number = :n', ['o' => $following->id, 'n' => $number]);

        QuotaRanking::copyFromPreviousRegistration($following_id, $technical_id);

        $this->assertNull($this->rankingRows($following->id)[$number]['rank']);
    }

    function testRecalculateDoesNothingForPhaseWithoutQuotasOrPointReward()
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $scenario = $this->createOpportunity($admin, with_quotas: false);
        $technical = $scenario['technical'];

        $this->assertFalse(QuotaRanking::isRankingActive($technical));
        $this->assertFalse(QuotaRanking::markDirtyForPhase($technical));
        $this->assertSame(0, QuotaRanking::recalculate($technical->id));
        $this->assertNull($this->state($technical->id), 'Nenhuma marcação deve ser criada');
        $this->assertSame(0, $this->jobCount());
    }

    function testRecalculateIgnoresPhaseThatIsNotTechnical()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();
        $first = $scenario['first'];
        $following = $scenario['following'];

        $this->assertFalse(QuotaRanking::isRankingActive($first));
        $this->assertFalse(QuotaRanking::isRankingActive($following));
        $this->assertSame(0, QuotaRanking::recalculate($following->id));
        $this->assertNull(QuotaRanking::technicalPhaseFor($first), 'A primeira fase vem antes da técnica');
        $this->assertSame($scenario['technical']->id, QuotaRanking::technicalPhaseFor($following)->id);
    }

    function testAppealPhasesOfTheTechnicalAndOfTheFollowingPhasesAlsoReceiveTheRanking()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();
        $technical = $scenario['technical'];
        $following = $scenario['following'];

        $technical_appeal = $this->createAppealPhaseFor($technical);
        $following_appeal = $this->createAppealPhaseFor($following);

        // o objeto da fase técnica criado no cenário não conhece os recursos criados depois: recarrega
        $technical = App::i()->repo('Opportunity')->find($technical->id);
        $ids = array_map(fn($phase) => $phase->id, QuotaRanking::followingPhases($technical));

        $this->assertContains($technical_appeal->id, $ids, 'O recurso da fase técnica recebe a classificação');
        $this->assertContains($following_appeal->id, $ids, 'O recurso da fase seguinte também');
        $this->assertContains($following->id, $ids);
        $this->assertNotContains($technical->id, $ids);

        // o recurso da técnica vem antes da fase seguinte, e o recurso de cada fase vem logo depois dela
        $this->assertLessThan(array_search($following->id, $ids), array_search($technical_appeal->id, $ids));
        $this->assertSame(array_search($following->id, $ids) + 1, array_search($following_appeal->id, $ids));
        $this->assertSame(array_values(array_unique($ids)), $ids, 'Nenhuma fase repetida');
    }

    function testPositionIsCopiedToTheRegistrationsOfTheAppealPhaseByNumber()
    {
        ['scenario' => $scenario, 'registrations' => $registrations] = $this->createRankedScenario();
        $technical = $scenario['technical'];
        $appeal = $this->createAppealPhaseFor($technical);

        // inscrição de recurso: mesmo número da inscrição principal, ainda sem posição
        $number = $this->numberInBothPhases($technical->id, $scenario['following']->id);
        $conn = App::i()->conn;
        $source = $conn->fetchAssociative('SELECT * FROM registration WHERE opportunity_id = :o AND number = :n', ['o' => $technical->id, 'n' => $number]);

        $appeal_registration_id = (int) $conn->fetchOne('SELECT nextval(pg_get_serial_sequence(\'registration\', \'id\'))');
        $columns = ['id' => $appeal_registration_id, 'opportunity_id' => $appeal->id] + array_diff_key($source, ['id' => 1, 'opportunity_id' => 1, 'quota_rank' => 1, 'quota_ranking_data' => 1]);
        $conn->insert('registration', $columns);

        QuotaRanking::recalculate($technical->id);

        $technical_row = $this->rankingRows($technical->id)[$number];
        $appeal_row = $this->rankingRows($appeal->id)[$number];

        $this->assertNotNull($technical_row['rank']);
        $this->assertSame($technical_row['rank'], $appeal_row['rank'], 'A inscrição do recurso recebe a mesma posição da principal');
        $this->assertSame($technical_row['data'], $appeal_row['data']);
    }

    function testFollowingPhasesStopBeforeAnotherTechnicalPhaseAndSkipTechnicalItself()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();

        $ids = array_map(fn($phase) => $phase->id, QuotaRanking::followingPhases($scenario['technical']));

        // as fases seguintes seguem a ordem do edital (a fase final de publicação, se existir, vem depois)
        $this->assertSame($scenario['following']->id, $ids[0], 'A primeira fase seguinte é a fase simples');
        $this->assertNotContains($scenario['technical']->id, $ids, 'A própria fase técnica não recebe cópia');
        $this->assertNotContains($scenario['first']->id, $ids);
        $this->assertSame(array_values(array_unique($ids)), $ids, 'Nenhuma fase repetida');
    }

    // ------------------------------------------------------------------
    // fila: marcação e job
    // ------------------------------------------------------------------

    function testMarkDirtyCreatesStateAndASingleJobPerPhase()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();
        $technical = $scenario['technical'];

        $this->assertNull($this->state($technical->id));

        QuotaRanking::markDirty($technical->id);
        QuotaRanking::markDirty($technical->id);
        QuotaRanking::markDirty($technical->id, false, true);

        $state = $this->state($technical->id);
        $this->assertNotNull($state['dirty_at']);
        $this->assertNull($state['computed_at']);
        $this->assertSame(1, $this->jobCount(), 'A fila nunca guarda dois jobs pendentes para a mesma fase');
        $this->assertTrue(QuotaRanking::isStale($technical->id));
    }

    function testMarkDirtyOncePerRequestDoesNotTouchTheStateAgain()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();
        $technical = $scenario['technical'];

        QuotaRanking::markDirty($technical->id);
        $first = $this->state($technical->id)['dirty_at'];

        usleep(10000);
        QuotaRanking::markDirty($technical->id);

        $this->assertSame($first, $this->state($technical->id)['dirty_at']);
    }

    function testUrgentMarkAnticipatesThePendingJob()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();
        $technical = $scenario['technical'];

        QuotaRanking::markDirty($technical->id);

        $conn = App::i()->conn;
        $scheduled = $conn->fetchOne("SELECT next_execution_timestamp FROM job WHERE name = 'RecalculateQuotaRanking'");
        $this->assertGreaterThan(time() + 20, strtotime($scheduled), 'O job normal é agendado com atraso para agrupar mudanças');

        QuotaRanking::markDirty($technical->id, true);

        $this->assertSame(1, $this->jobCount());
        $anticipated = $conn->fetchOne("SELECT next_execution_timestamp FROM job WHERE name = 'RecalculateQuotaRanking'");
        $this->assertLessThanOrEqual(time() + 2, strtotime($anticipated), 'O pedido urgente deve antecipar o job pendente');
    }

    function testJobRecalculatesAndClearsTheStaleState()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();
        $technical = $scenario['technical'];

        QuotaRanking::markDirty($technical->id, true);
        $this->runQuotaRankingJob();

        $state = $this->state($technical->id);
        $this->assertNotNull($state['computed_at']);
        $this->assertNull($state['computing_started_at']);
        $this->assertFalse(QuotaRanking::isStale($technical->id));
        $this->assertTrue(QuotaRanking::hasRanking($technical->id));
        $this->assertNotEmpty(array_filter(array_column($this->rankingRows($technical->id), 'rank')));
        $this->assertSame(0, $this->jobCount(), 'O job termina e sai da fila');
    }

    function testIsStaleComparesDirtyAndComputedTimestamps()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();
        $id = $scenario['technical']->id;
        $conn = App::i()->conn;

        $this->assertFalse(QuotaRanking::isStale($id), 'Sem estado, não está desatualizada');

        $conn->executeQuery("INSERT INTO quota_ranking_state (phase_id, dirty_at, computed_at) VALUES (:id, '2026-01-01 10:00:00', '2026-01-01 10:00:05')", ['id' => $id]);
        $this->assertFalse(QuotaRanking::isStale($id), 'Calculada depois da última mudança');

        $conn->executeQuery("UPDATE quota_ranking_state SET dirty_at = '2026-01-01 10:00:10' WHERE phase_id = :id", ['id' => $id]);
        $this->assertTrue(QuotaRanking::isStale($id), 'Mudou depois do último cálculo');

        $conn->executeQuery("UPDATE quota_ranking_state SET computed_at = NULL WHERE phase_id = :id", ['id' => $id]);
        $this->assertTrue(QuotaRanking::isStale($id), 'Nunca calculada, mas já marcada');
        $this->assertFalse(QuotaRanking::hasRanking($id));
    }

    function testStateTimestampsAreReturnedInUtcWithAnExplicitZone()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();
        $id = $scenario['technical']->id;
        $conn = App::i()->conn;

        // o banco guarda o horário sem fuso, na hora da sessão: a conversão para UTC não pode depender do fuso configurado
        $cases = [
            'America/Sao_Paulo' => '2026-01-01T13:00:05Z',
            'UTC' => '2026-01-01T10:00:05Z',
            'Asia/Tokyo' => '2026-01-01T01:00:05Z',
        ];

        foreach ($cases as $zone => $expected) {
            $conn->executeQuery("SET LOCAL TIME ZONE '{$zone}'");
            $conn->executeQuery('DELETE FROM quota_ranking_state WHERE phase_id = :id', ['id' => $id]);
            $conn->executeQuery(
                "INSERT INTO quota_ranking_state (phase_id, dirty_at, computed_at) VALUES (:id, '2026-01-01 10:00:00', '2026-01-01 10:00:05')",
                ['id' => $id]
            );

            $state = QuotaRanking::getState($id);

            $this->assertSame($expected, $state['computed_at_iso'], "computed_at_iso com o banco em {$zone}");
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $state['dirty_at_iso']);
            $this->assertNotNull($state['computed_at'], 'O campo original continua disponível');
        }

        // nunca calculada: não inventa horário
        $conn->executeQuery('DELETE FROM quota_ranking_state WHERE phase_id = :id', ['id' => $id]);
        $conn->executeQuery("INSERT INTO quota_ranking_state (phase_id, dirty_at) VALUES (:id, '2026-01-01 10:00:00')", ['id' => $id]);

        $state = QuotaRanking::getState($id);
        $this->assertNull($state['computed_at_iso']);
        $this->assertNotNull($state['dirty_at_iso']);
    }

    function testEnsureFreshEnqueuesOnlyWhenStale()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();
        $id = $scenario['technical']->id;

        $this->assertFalse(QuotaRanking::ensureFresh($id));
        $this->assertSame(0, $this->jobCount());

        App::i()->conn->executeQuery("INSERT INTO quota_ranking_state (phase_id, dirty_at) VALUES (:id, clock_timestamp())", ['id' => $id]);

        $this->assertTrue(QuotaRanking::ensureFresh($id));
        $this->assertTrue(QuotaRanking::ensureFresh($id));
        $this->assertSame(1, $this->jobCount());
    }

    // ------------------------------------------------------------------
    // gatilhos
    // ------------------------------------------------------------------

    function testConsolidationMarksOnlyWhenScoreOrEligibilityChanged()
    {
        ['scenario' => $scenario, 'registrations' => $registrations] = $this->createRankedScenario();
        $technical = $scenario['technical'];
        $registration = $registrations[0];

        // nada mudou e o desempate não usa critérios de avaliação
        QuotaRankingHooks::onResultConsolidated($registration, 70.0, true, 70.0, true);
        $this->assertNull($this->state($technical->id));

        // nota mudou
        QuotaRankingHooks::onResultConsolidated($registration, 70.0, true, 71.5, true);
        $this->assertNotNull($this->state($technical->id)['dirty_at']);

        $this->resetRankingState();

        // indicador de cota mudou
        QuotaRankingHooks::onResultConsolidated($registration, 70.0, false, 70.0, true);
        $this->assertNotNull($this->state($technical->id)['dirty_at']);

        $this->resetRankingState();

        // nota nova onde antes não havia
        QuotaRankingHooks::onResultConsolidated($registration, null, null, 10.0, false);
        $this->assertNotNull($this->state($technical->id)['dirty_at']);
    }

    function testConsolidationInPhaseWithoutRankingDoesNotMark()
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $scenario = $this->createOpportunity($admin, with_quotas: false);
        $first_phase_registrations = $this->quotaRegistrationDirector->createRegistrationsFromData(array_slice($this->smallScenarioData(), 0, 2));
        $registrations = $this->createRegistrations($scenario, $first_phase_registrations);
        $this->resetRankingState();

        QuotaRankingHooks::onResultConsolidated($registrations[0], 10.0, true, 20.0, true);

        $this->assertNull($this->state($scenario['technical']->id));
    }

    function testSavingTheTechnicalConfigurationMarksTheRanking()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();
        $technical = $scenario['technical'];

        $this->assertNull($this->state($technical->id));

        $this->assertTrue(QuotaRankingHooks::onTechnicalConfigurationSaved($technical->evaluationMethodConfiguration));

        $this->assertNotNull($this->state($technical->id)['dirty_at']);
        $this->assertSame(1, $this->jobCount());
    }

    function testSavingTheConfigurationOfAPhaseWithoutRankingDoesNotMark()
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $scenario = $this->createOpportunity($admin, with_quotas: false);
        $this->resetRankingState();

        $this->assertFalse(QuotaRankingHooks::onTechnicalConfigurationSaved($scenario['technical']->evaluationMethodConfiguration));
        $this->assertNull($this->state($scenario['technical']->id));
        $this->assertSame(0, $this->jobCount());
    }

    function testSavingTheConfigurationOfANonTechnicalPhaseDoesNotMark()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();

        $documentary = $scenario['first']->refreshed()->allPhases;
        $other = null;
        foreach ($documentary as $phase) {
            $em = $phase->evaluationMethodConfiguration;
            if ($em && $em->type->id !== 'technical') {
                $other = $em;
                break;
            }
        }

        $this->assertNotNull($other, 'Deve existir uma fase de avaliação que não é técnica');
        $this->assertFalse(QuotaRankingHooks::onTechnicalConfigurationSaved($other));
        $this->assertNull($this->state($scenario['technical']->id));
    }

    function testChangingQuotaFieldOfAFirstPhaseRegistrationMarks()
    {
        ['scenario' => $scenario, 'registrations' => $registrations] = $this->createRankedScenario();
        $technical = $scenario['technical'];
        $first = $scenario['first'];

        $field = $this->opportunityBuilder->getFieldName('raca', $first);
        $first_registration = App::i()->repo('Registration')->findOneBy(['number' => $registrations[0]->number, 'opportunity' => $first]);

        $first_registration->$field = $first_registration->$field === 'Preta' ? 'Parda' : 'Preta';
        $first_registration->save(true);

        $this->assertNotNull($this->state($technical->id)['dirty_at'], 'Campo de cota alterado na primeira fase deve marcar a técnica');
    }

    function testChangingARegistrationFieldThatIsNotUsedInQuotasDoesNotMark()
    {
        ['scenario' => $scenario, 'registrations' => $registrations] = $this->createRankedScenario();
        $first = $scenario['first'];

        // em produção a primeira fase não tem nota; o cenário tem, e salvar a inscrição copiaria essa nota para a técnica
        App::i()->conn->executeQuery('UPDATE registration SET score = NULL WHERE opportunity_id = :id', ['id' => $first->id]);
        $this->settleConsolidation($registrations);

        $first_registration = App::i()->repo('Registration')->findOneBy(['number' => $registrations[0]->number, 'opportunity' => $first]);
        // o UPDATE acima não atualiza o objeto já carregado, que ainda guarda a nota antiga
        App::i()->em->refresh($first_registration);

        $first_registration->projectName = 'Outro nome de projeto';
        QuotaRanking::resetMarked();

        $first_registration->save(true);

        $this->assertNull($this->state($scenario['technical']->id), 'Mudança irrelevante para a classificação não marca');
    }

    function testStaleChangedMetadataFromCreationIsNotTreatedAsANewChange()
    {
        ['scenario' => $scenario, 'registrations' => $registrations] = $this->createRankedScenario();
        $first = $scenario['first'];

        $field = $this->opportunityBuilder->getFieldName('raca', $first);
        $registration = App::i()->repo('Registration')->findOneBy(['number' => $registrations[0]->number, 'opportunity' => $first]);

        // uma mudança real de campo de cota aparece como nova
        $registration->$field = $registration->$field === 'Preta' ? 'Parda' : 'Preta';
        $this->assertContains($field, QuotaRankingHooks::newlyChangedMetadata($registration));

        // depois de vista, deixa de aparecer, embora o objeto continue guardando a mudança
        QuotaRankingHooks::rememberChangedMetadata($registration);
        $this->assertNotContains($field, QuotaRankingHooks::newlyChangedMetadata($registration));

        // uma nova mudança do mesmo campo volta a aparecer
        $registration->$field = $registration->$field === 'Preta' ? 'Indígena' : 'Preta';
        $this->assertContains($field, QuotaRankingHooks::newlyChangedMetadata($registration));
    }

    function testStatusChangeBetweenNormalStatusesDoesNotMark()
    {
        ['scenario' => $scenario, 'registrations' => $registrations] = $this->createRankedScenario();
        $this->settleConsolidation($registrations);

        $registration = App::i()->repo('Registration')->find($registrations[0]->id);
        App::i()->em->refresh($registration);
        QuotaRankingHooks::rememberChangedMetadata($registration);

        $registration->setStatusToNotApproved(true);
        $registration->setStatusToWaitlist(true);

        $this->assertNull($this->state($scenario['technical']->id), 'Selecionada/suplente/não selecionada não mudam a classificação');
    }

    function testOnlyLeavingOrEnteringTheListChangesTheRankingMembership()
    {
        // sai da lista (lixeira, arquivada) ou volta para ela
        $this->assertTrue(QuotaRankingHooks::statusChangesListMembership(Registration::STATUS_APPROVED, Registration::STATUS_TRASH));
        $this->assertTrue(QuotaRankingHooks::statusChangesListMembership(Registration::STATUS_SENT, -2));
        $this->assertTrue(QuotaRankingHooks::statusChangesListMembership(Registration::STATUS_TRASH, Registration::STATUS_SENT));

        // entre os demais status nada muda
        $this->assertFalse(QuotaRankingHooks::statusChangesListMembership(Registration::STATUS_SENT, Registration::STATUS_APPROVED));
        $this->assertFalse(QuotaRankingHooks::statusChangesListMembership(Registration::STATUS_APPROVED, Registration::STATUS_WAITLIST));
        $this->assertFalse(QuotaRankingHooks::statusChangesListMembership(Registration::STATUS_DRAFT, Registration::STATUS_SENT));
        $this->assertFalse(QuotaRankingHooks::statusChangesListMembership(Registration::STATUS_TRASH, -2));
    }

    function testValueChangedIgnoresOrderNullAndEmptyAndFalsyEligibility()
    {
        $this->assertFalse(QuotaRankingHooks::valueChanged('agentsData', ['a' => 1, 'b' => ['x' => 1, 'y' => 2]], ['b' => ['y' => 2, 'x' => 1], 'a' => 1]), 'Ordem de chaves não é mudança');
        $this->assertFalse(QuotaRankingHooks::valueChanged('range', null, ''), 'null e vazio são iguais');
        $this->assertFalse(QuotaRankingHooks::valueChanged('proponentType', null, null));
        $this->assertFalse(QuotaRankingHooks::valueChanged('eligible', null, false), 'null e false são iguais');
        $this->assertFalse(QuotaRankingHooks::valueChanged('eligible', true, true));

        $this->assertTrue(QuotaRankingHooks::valueChanged('agentsData', ['a' => 1], ['a' => 2]));
        $this->assertTrue(QuotaRankingHooks::valueChanged('range', 'Curta', 'Longa'));
        $this->assertTrue(QuotaRankingHooks::valueChanged('range', null, 'Curta'));
        $this->assertTrue(QuotaRankingHooks::valueChanged('eligible', false, true));
    }

    function testOpportunityConfigurationChangeDetection()
    {
        // vagas, considerar cotistas na lista geral e pergunta de cotas mudaram
        $this->assertTrue(QuotaRankingHooks::opportunityConfigurationChanged([], ['vacancies']));
        $this->assertTrue(QuotaRankingHooks::opportunityConfigurationChanged([], ['considerQuotasInGeneralList']));
        $this->assertTrue(QuotaRankingHooks::opportunityConfigurationChanged([], ['name', 'enableQuotasQuestion']));

        // faixas mudaram de verdade
        $this->assertTrue(QuotaRankingHooks::opportunityConfigurationChanged(['registrationRanges' => [[['label' => 'A', 'limit' => 3]], [['label' => 'A', 'limit' => 5]]]], []));

        // nada relevante: nome, descrição, mesma faixa com chaves em outra ordem
        $this->assertFalse(QuotaRankingHooks::opportunityConfigurationChanged([], []));
        $this->assertFalse(QuotaRankingHooks::opportunityConfigurationChanged([], ['shortDescription', 'name']));
        $this->assertFalse(QuotaRankingHooks::opportunityConfigurationChanged(['registrationRanges' => [[['label' => 'A', 'limit' => 3]], [['limit' => 3, 'label' => 'A']]]], []));
        $this->assertFalse(QuotaRankingHooks::opportunityConfigurationChanged(['name' => ['a', 'b']], []));
    }

    function testOpportunityTargetsIgnoresPhasesThatAreNotTheFirstOne()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();

        $this->assertSame([], QuotaRankingHooks::opportunityTargets($scenario['technical']), 'Só a primeira fase conta');
        $this->assertSame([], QuotaRankingHooks::opportunityTargets($scenario['following']));
    }

    function testPublishingResultsSchedulesTheRankingOnlyWhenStaleOrNeverCalculated()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();
        $technical = $scenario['technical'];
        $following = $scenario['following'];

        $this->assertFalse(QuotaRanking::hasRanking($technical->id));

        // nunca calculada: a publicação agenda o cálculo urgente
        $this->assertTrue(QuotaRankingHooks::onResultsPublished($following));
        $this->assertNotNull($this->state($technical->id));
        $this->assertSame(1, $this->jobCount());

        $this->runQuotaRankingJob();
        $this->assertTrue(QuotaRanking::hasRanking($technical->id));
        $this->assertFalse(QuotaRanking::isStale($technical->id));

        // em dia: publicar de novo não agenda nada
        $this->resetRankingStateKeepingComputed($technical->id, stale: false);
        $this->assertFalse(QuotaRankingHooks::onResultsPublished($following));
        $this->assertSame(0, $this->jobCount());

        // desatualizada: agenda de novo
        $this->resetRankingStateKeepingComputed($technical->id, stale: true);
        $this->assertTrue(QuotaRankingHooks::onResultsPublished($following));
        $this->assertSame(1, $this->jobCount());
    }

    function testPublishingResultsOfAPhaseWithoutRankingDoesNothing()
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $scenario = $this->createOpportunity($admin, with_quotas: false);
        $this->resetRankingState();

        $this->assertFalse(QuotaRankingHooks::onResultsPublished($scenario['following']));
        $this->assertFalse(QuotaRankingHooks::onResultsPublished($scenario['first']));
        $this->assertSame(0, $this->jobCount());
    }

    private function resetRankingStateKeepingComputed(int $phase_id, bool $stale): void
    {
        $conn = App::i()->conn;
        $conn->executeQuery('DELETE FROM job WHERE name = :type', ['type' => 'RecalculateQuotaRanking']);

        $dirty = $stale ? '2026-01-01 10:00:10' : '2026-01-01 10:00:00';
        $conn->executeQuery(
            "INSERT INTO quota_ranking_state (phase_id, dirty_at, computed_at) VALUES (:id, :dirty, '2026-01-01 10:00:05')
             ON CONFLICT (phase_id) DO UPDATE SET dirty_at = :dirty, computed_at = '2026-01-01 10:00:05', computing_started_at = NULL",
            ['id' => $phase_id, 'dirty' => $dirty]
        );
        QuotaRanking::resetMarked();
    }

    // ------------------------------------------------------------------
    // privacidade
    // ------------------------------------------------------------------

    function testRankingDataIsOnlyReturnedToWhoControlsOrEvaluatesThePhase()
    {
        ['scenario' => $scenario, 'admin' => $admin] = $this->createRankedScenario();
        $technical = $scenario['technical'];
        $following = $scenario['following'];

        QuotaRanking::recalculate($technical->id);

        $param = API::EQ($following->id);

        $this->assertTrue(QuotaRankingHooks::canViewRankingData($param), 'Administrador vê o motivo');
        $this->assertTrue(QuotaRankingHooks::canViewRankingData(null), 'Administrador vê o motivo mesmo sem fase definida');

        $query = fn() => new ApiQuery(Registration::class, [
            '@select' => 'id,number,quotaRank,quotaRankingData',
            'opportunity' => $param,
        ]);

        // pela ApiQuery, quem controla a fase recebe o motivo e a posição
        $rows = $query()->find();
        $this->assertNotEmpty($rows);
        $this->assertArrayHasKey('quotaRankingData', $rows[0], 'Quem controla a fase recebe o motivo');
        $this->assertArrayHasKey('quotaRank', $rows[0]);

        $sample = [
            ['id' => 1, 'number' => 'a', 'quotaRank' => 1, 'quotaRankingData' => ['quotas' => ['Pessoas Negras']]],
            ['id' => 2, 'number' => 'b', 'quotaRank' => 2, 'quotaRankingData' => ['quotas' => []]],
        ];

        // administrador: o filtro não remove nada
        $result = $sample;
        QuotaRankingHooks::filterRankingData($result, $param);
        $this->assertSame($sample, $result);

        // usuário comum: sai o motivo (dado sensível) e fica a posição (pública)
        $this->login($this->userDirector->createUser());
        $this->assertFalse(QuotaRankingHooks::canViewRankingData($param));
        $this->assertFalse(QuotaRankingHooks::canViewRankingData(null), 'Sem fase definida, usuário comum não vê');
        $this->assertFalse(QuotaRankingHooks::canViewRankingData('IN(1,2)'), 'Consulta de várias fases, usuário comum não vê');
        $this->assertFalse(QuotaRankingHooks::canViewRankingData('EQ(0)'), 'Fase inexistente, usuário comum não vê');

        $result = $sample;
        QuotaRankingHooks::filterRankingData($result, $param);
        foreach ($result as $index => $row) {
            $this->assertArrayNotHasKey('quotaRankingData', $row, 'O motivo traz dado sensível e não vai para usuário sem permissão');
            $this->assertSame($sample[$index]['quotaRank'], $row['quotaRank'], 'A posição é pública');
            $this->assertSame($sample[$index]['number'], $row['number']);
        }

        // visitante: mesma regra
        App::i()->auth->logout();
        $this->assertFalse(QuotaRankingHooks::canViewRankingData($param));
        $result = $sample;
        QuotaRankingHooks::filterRankingData($result, $param);
        foreach ($result as $row) {
            $this->assertArrayNotHasKey('quotaRankingData', $row, 'Visitante nunca recebe o motivo');
        }

        // resultado vazio ou sem a chave: nada a fazer
        $empty = [];
        QuotaRankingHooks::filterRankingData($empty, $param);
        $this->assertSame([], $empty);

        $without_key = [['id' => 1, 'quotaRank' => 1]];
        QuotaRankingHooks::filterRankingData($without_key, $param);
        $this->assertSame([['id' => 1, 'quotaRank' => 1]], $without_key);
    }

    function testStatusAndRecalculateRoutesRequirePermission()
    {
        ['scenario' => $scenario] = $this->createRankedScenario();
        $technical = $scenario['technical'];
        $following = $scenario['following'];
        $app = App::i();

        // usuário comum não controla a fase
        $this->login($this->userDirector->createUser());
        $this->assertFalse($following->canUser('@control'));
        $this->assertFalse(QuotaRankingHooks::canViewRankingData(API::EQ($following->id)));
        $this->assertNull($this->state($technical->id), 'Nada é marcado por quem não tem permissão');

        // gestor
        $this->login($scenario['first']->owner->user);
        $this->assertTrue($following->canUser('@control'));

        QuotaRanking::markDirty($technical->id, true, true);
        $this->assertSame(1, $this->jobCount());
    }
}
