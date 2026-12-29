<?php
namespace OpportunityPhases;

use MapasCulturais\API;
use MapasCulturais\ApiQuery;
use MapasCulturais\App;
use MapasCulturais\Connection;
use MapasCulturais\Definitions;
use MapasCulturais\Entities;
use MapasCulturais\Entities\EvaluationMethodConfiguration;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Exceptions;
use MapasCulturais\i;
use Opportunities\Jobs\UpdateSummaryCaches;

class Module extends \MapasCulturais\Module{

    /**
     * Contador de profundidade da cascata síncrona de syncRegistrations.
     *
     * Defesa em profundidade contra loops patológicos entre fases (spec §3.6 —
     * Guard anti-loop). A arquitetura de fases é uma lista linear finita (não
     * um grafo cíclico), mas se a resolução de nextPhase/getNextMainPhase
     * retornar uma fase que fecha um ciclo (ex.: metadado corrompido), a
     * recursão síncrona em syncRegistrations nunca terminaria.
     *
     * Este contador aborta a cascata quando a profundidade excede
     * count(allPhases) + 1. É incrementado antes de cada propagação recursiva
     * e decrementado em seguida (try/finally garante o balanceamento mesmo sob
     * exceção), retornando sempre a 0 ao fim de cada evento de sync.
     *
     * Escopo: processo / PHP request. Cada execução do job SyncPhaseRegistrations
     * é um evento de sync independente — o contador nasce em 0.
     *
     * @var int
     */
    private static int $syncCascadeDepth = 0;

    /**
     * Retorna o oportunidade principal
     *
     * @return Opportunity
     */
    static function getBaseOpportunity(Opportunity $opportunity = null){
        if(is_null($opportunity)){
            $opportunity = self::getRequestedOpportunity();
        }

        if(!$opportunity){
            return null;
        }

        if($opportunity->isOpportunityPhase){
            $opportunity = $opportunity->parent;
        }

        return $opportunity;
    }

    /**
     * Retorna o oportunidade/fase que está sendo visualizado
     *
     * @return Opportunity
     */
    static function getRequestedOpportunity(){
        $app = App::i();

        $opportunity = $app->view->controller->requestedEntity;

        if(!$opportunity){
            return null;
        }

        return $opportunity;
    }

    /**
     * Retorna a última fase do oportunidade
     *
     * @param Opportunity $opportunity
     * @return Opportunity
     */
    static function getLastCreatedPhase(Opportunity $opportunity) {
        $app = App::i();

        $base_opportunity = self::getBaseOpportunity($opportunity);

        $params = [
            '@select'=>'id',
            'parent' => "EQ({$base_opportunity->id})",
            'status' => 'GTE(-1)',
            '@permissions' => 'view',
            '@order' => 'registrationFrom DESC',
            '@limit' => 1
        ];

        $app->applyHook('entity(Opportunity).getLastCreatedPhase:params', [$base_opportunity, &$params]);

        $query = new ApiQuery(Opportunity::class, $params);

        if ($ids = $query->findIds()) {
            $last_phase = $app->repo('Opportunity')->find($ids[0]);
        } else {
            $last_phase = $base_opportunity;
        }

        return $last_phase;
    }

    /**
     * Retorna a última fase que teve seu período de inscrição terminado
     * @param Opportunity $base_opportunity
     * @return Opportunity
     */
    static function getLastCompletedPhase(Opportunity $base_opportunity){
        $now = new \DateTime;

        if($base_opportunity->registrationTo > $now){
            return null;
        }

        $result = $base_opportunity;
        $phases = self::getPhases($base_opportunity);

        foreach($phases as $phase){
            if($phase->registrationTo <= $now){
                $result = $phase;
            }
        }

        return $result;
    }

    public static function isAppealPhaseOpportunity(Opportunity $phase): bool
    {
        return (bool) $phase->isAppealPhase || $phase->status === Opportunity::STATUS_APPEAL_PHASE;
    }

    /**
     * Checks whether the appeal phase associated with the given phase affects sync.
     * The flag is stored on the appeal phase entity itself (set via UI checkbox).
     * Returns false by default (neutral behavior) unless explicitly enabled.
     */
    public static function appealPhaseAffectsSync(Opportunity $phase): bool
    {
        $appeal_phase = $phase->appealPhase;
        if (!$appeal_phase) {
            return false;
        }
        return (bool) ($appeal_phase->appealPhaseAffectsSync ?? false);
    }

    /**
     * Próxima fase na linha principal do edital, ignorando fases de recurso.
     */
    public static function getNextMainPhase(Opportunity $phase): ?Opportunity
    {
        $walker = $phase;
        while ($next = $walker->nextPhase) {
            if (self::isAppealPhaseOpportunity($next)) {
                $walker = $next;
                continue;
            }
            return $next;
        }

        return null;
    }

    /**
     * Limite máximo de profundidade para a cascata de syncRegistrations.
     *
     * Regra (spec §3.6): count(allPhases) + 1. O "+1" é a margem de segurança
     * sobre o número total de fases da oportunidade — suficiente para percorrer
     * toda a cadeia linear e ainda detectar um ciclo patológico.
     *
     * A cascata via getNextMainPhase só percorre fases principais (ignora
     * recurso), mas count(allPhases) é um limite superior conservador que
     * abrange toda a árvore de fases.
     *
     * @param Opportunity $phase Qualquer fase da oportunidade (usa firstPhase).
     * @return int Sempre >= 1.
     */
    public static function getSyncCascadeLimit(Opportunity $phase): int
    {
        $firstPhase = $phase->firstPhase;
        $allPhases = $firstPhase->allPhases ?? [];

        return max(1, count($allPhases) + 1);
    }

    /**
     * Profundidade atual da cascata síncrona de syncRegistrations.
     *
     * Exposto para testes de fronteira (spec §5.5 — T-LOOP-OK / T-LOOP-ABORT).
     *
     * @return int
     */
    public static function getSyncCascadeDepth(): int
    {
        return self::$syncCascadeDepth;
    }

    /**
     * Reseta o contador de profundidade da cascata.
     *
     * Uso destinado a testes que precisam garantir estado limpo entre
     * cenários. Em produção o contador é auto-balanceado por try/finally.
     */
    public static function resetSyncCascadeDepth(): void
    {
        self::$syncCascadeDepth = 0;
    }

    /**
     * Fases principais após a fase informada (coleta, mérito, publicação etc.), ignorando recursos.
     *
     * @return Opportunity[]
     */
    public static function getDownstreamMainPhases(Opportunity $phase): array
    {
        $phases = [];
        $walker = $phase;

        while ($next = self::getNextMainPhase($walker)) {
            $phases[] = $next;
            $walker = $next;
        }

        return $phases;
    }

    /**
     * Repara os ponteiros bidirecionais entre duas inscrições de fases consecutivas.
     */
    public static function repairPhaseRegistrationPointers(Registration $previous, Registration $current): bool
    {
        $changed = false;

        if ((int) $previous->nextPhaseRegistrationId !== (int) $current->id) {
            $previous->nextPhaseRegistrationId = $current->id;
            $previous->__skipQueuingPCacheRecreation = true;
            $previous->skipSync = true;
            $previous->save(true);
            $changed = true;
        }

        if ((int) $current->previousPhaseRegistrationId !== (int) $previous->id) {
            $current->previousPhaseRegistrationId = $previous->id;
            $current->__skipQueuingPCacheRecreation = true;
            $current->skipSync = true;
            $current->save(true);
            $changed = true;
        }

        return $changed;
    }

    /**
     * Remove ponteiros next/previous que apontam para a inscrição informada.
     *
     * Evita deixar elos para IDs deletados (card conta a ficha seguinte; listagem some).
     */
    public static function unlinkPhaseRegistrationPointers(Registration $registration): void
    {
        $app = App::i();
        $repo = $app->repo('Registration');
        $id = (int) $registration->id;
        $id_str = (string) $id;

        $clear_next = function (Registration $entity) use ($id): void {
            if ((int) $entity->nextPhaseRegistrationId !== $id) {
                return;
            }

            $entity->nextPhaseRegistrationId = null;
            $entity->__skipQueuingPCacheRecreation = true;
            $entity->skipSync = true;
            $entity->save(true);
        };

        $clear_previous = function (Registration $entity) use ($id): void {
            if ((int) $entity->previousPhaseRegistrationId !== $id) {
                return;
            }

            $entity->previousPhaseRegistrationId = null;
            $entity->__skipQueuingPCacheRecreation = true;
            $entity->skipSync = true;
            $entity->save(true);
        };

        if ($prev_id = $registration->previousPhaseRegistrationId) {
            if ($prev = $repo->find($prev_id)) {
                $clear_next($prev);
            }
        }

        if ($next_id = $registration->nextPhaseRegistrationId) {
            if ($next = $repo->find($next_id)) {
                $clear_previous($next);
            }
        }

        // Cobre elos unilaterais/corrompidos que não estão refletidos nos metadados locais.
        $conn = $app->em->getConnection();
        $rows = $conn->fetchAll(
            "SELECT object_id, key
             FROM registration_meta
             WHERE key IN ('nextPhaseRegistrationId', 'previousPhaseRegistrationId')
               AND value = :id",
            ['id' => $id_str]
        );

        foreach ($rows as $row) {
            $entity = $repo->find((int) $row['object_id']);
            if (!$entity) {
                $conn->executeQuery(
                    'DELETE FROM registration_meta WHERE object_id = :oid AND key = :key',
                    ['oid' => $row['object_id'], 'key' => $row['key']]
                );
                continue;
            }

            if ($row['key'] === 'nextPhaseRegistrationId') {
                $clear_next($entity);
            } else {
                $clear_previous($entity);
            }
        }
    }

    /**
     * Apaga inscrição limpando ponteiros de fase.
     *
     * Quando a inscrição removida aponta para fases de prestação seguintes, também as remove:
     * o removeOrphan da fase intermediária não as limpa (prestação final olha a publicação).
     */
    public static function deleteRegistrationCleaningPhasePointers(
        Registration $registration,
        bool $cascade_reporting_phases = true
    ): void {
        $app = App::i();
        $repo = $app->repo('Registration');

        $reporting_ids = [];
        if ($cascade_reporting_phases) {
            $next_id = $registration->nextPhaseRegistrationId;
            while ($next_id) {
                $next = $repo->find($next_id);
                if (!$next) {
                    break;
                }

                $opportunity = $next->opportunity;
                if ($opportunity->isLastPhase) {
                    break;
                }

                if ($opportunity->isReportingPhase || $opportunity->isFinalReportingPhase) {
                    $reporting_ids[] = (int) $next->id;
                    $next_id = $next->nextPhaseRegistrationId;
                    continue;
                }

                break;
            }
        }

        self::unlinkPhaseRegistrationPointers($registration);
        $registration->skipSync = true;
        $registration->__skipQueuingPCacheRecreation = true;
        $registration->delete(true);

        foreach ($reporting_ids as $reporting_id) {
            $app->em->clear();
            $downstream = $repo->find($reporting_id);
            if (!$downstream) {
                continue;
            }

            self::unlinkPhaseRegistrationPointers($downstream);
            $downstream->skipSync = true;
            $downstream->__skipQueuingPCacheRecreation = true;
            $downstream->delete(true);
        }
    }

    /**
     * Repara a cadeia de ponteiros entre fases principais (ignorando recursos) até a fase alvo.
     */
    public static function repairRegistrationChainForNumber(Opportunity $target_opportunity, string $number): void
    {
        $app = App::i();
        $repo = $app->repo('Registration');

        $first_phase = $target_opportunity->firstPhase;
        $phases = [$first_phase];

        foreach (self::getDownstreamMainPhases($first_phase) as $phase) {
            $phases[] = $phase;
            if ($phase->id === $target_opportunity->id) {
                break;
            }
        }

        for ($i = 0, $count = count($phases) - 1; $i < $count; $i++) {
            $previous = $repo->findOneBy([
                'opportunity' => $phases[$i],
                'number' => $number,
            ]);

            $current = $repo->findOneBy([
                'opportunity' => $phases[$i + 1],
                'number' => $number,
            ]);

            if ($previous && $current) {
                self::repairPhaseRegistrationPointers($previous, $current);
            }
        }
    }

    /**
     * Remove inscrições do mesmo number em todas as fases principais posteriores à fase de origem.
     * Usado ao abrir recurso para retirar a inscrição de coleta, mérito e publicação enquanto o recurso está em andamento.
     *
     * Quando informada, a inscrição de recurso substitui o ponteiro nextPhaseRegistrationId das
     * inscrições que apontavam para a fase removida, evitando elo quebrado ou apontando para id deletado.
     * A própria inscrição de recurso, quando apontava para a fase removida, fica sem próxima fase.
     */
    public static function removeDownstreamRegistrations(Registration $parent_registration, ?Registration $appeal_registration = null): void
    {
        $app = App::i();
        $parent_phase = $parent_registration->opportunity;
        $parent_registration_id = $parent_registration->id;

        if (!$appeal_registration && ($appeal_phase = $parent_phase->appealPhase)) {
            $appeal_registration = $app->repo('Registration')->findOneBy([
                'opportunity' => $appeal_phase,
                'number' => $parent_registration->number,
            ]);
        }

        $appeal_registration_id = $appeal_registration?->id;

        // compara por id: o em->clear() do laço troca a instância das inscrições recarregadas
        $redirect_next = function (Registration $registration, int $downstream_id) use ($appeal_registration_id): void {
            if ((int) $registration->nextPhaseRegistrationId !== $downstream_id) {
                return;
            }

            $is_appeal_registration = $registration->id === $appeal_registration_id;
            $registration->nextPhaseRegistrationId = $is_appeal_registration ? null : $appeal_registration_id;
            $registration->__skipQueuingPCacheRecreation = true;
            $registration->skipSync = true;
            $registration->save(true);
        };

        $app->disableAccessControl();

        try {
            foreach (self::getDownstreamMainPhases($parent_phase) as $phase) {
                $downstream = $app->repo('Registration')->findOneBy([
                    'opportunity' => $phase,
                    'number' => $parent_registration->number,
                ]);

                if (!$downstream) {
                    continue;
                }

                $downstream_id = $downstream->id;

                if ($prev_id = $downstream->previousPhaseRegistrationId) {
                    $prev = $app->repo('Registration')->find($prev_id);
                    if ($prev) {
                        $redirect_next($prev, $downstream_id);
                    }
                }

                $redirect_next($parent_registration, $downstream_id);

                if ($appeal_registration_id && ($appeal = $app->repo('Registration')->find($appeal_registration_id))) {
                    $redirect_next($appeal, $downstream_id);
                }

                $downstream->skipSync = true;
                $downstream->__skipQueuingPCacheRecreation = true;
                $downstream->delete(true);
                $app->em->clear();

                $parent_registration = $app->repo('Registration')->find($parent_registration_id);
            }
        } finally {
            $app->enableAccessControl();
        }
    }

    /**
     * Condição DQL para inscrições da fase anterior que qualificam avanço à fase seguinte.
     *
     * Fase avaliativa com recurso:
     * - bloqueia enquanto existir recurso enviado aguardando resultado (status 1);
     * - rascunho de recurso (status 0) não bloqueia;
     * - deferido (10) ou deferido parcialmente (9) no recurso qualifica independentemente do status na fase de origem;
     * - indeferido/inválido no recurso qualifica apenas se a fase de origem tiver status 10;
     * - sem recurso, qualifica com status 10 na fase de origem.
     *
     * Demais fases: qualifica com status 10 (selecionada) ou recurso deferido na fase de recurso.
     *
     * @return array{0: string, 1: array<string, Opportunity>}
     */
    public static function getPreviousPhaseQualificationDql(string $alias, Opportunity $previous_phase): array
    {
        if (!self::appealPhaseAffectsSync($previous_phase)) {
            return ["{$alias}.status = 10", []];
        }

        $params = [];
        $appeal_phase = $previous_phase->appealPhase;

        if (!$appeal_phase) {
            return ["{$alias}.status = 10", []];
        }

        $params['appeal_phase'] = $appeal_phase;

        $pending = "EXISTS (
            SELECT ap_pending.id FROM MapasCulturais\Entities\Registration ap_pending
            WHERE ap_pending.opportunity = :appeal_phase
            AND ap_pending.number = {$alias}.number
            AND ap_pending.status NOT IN (0, 2, 3, 9, 10)
        )";

        $deferred = "EXISTS (
            SELECT ap_def.id FROM MapasCulturais\Entities\Registration ap_def
            WHERE ap_def.opportunity = :appeal_phase
            AND ap_def.number = {$alias}.number
            AND ap_def.status IN (9, 10)
        )";

        $condition = "NOT {$pending} AND ({$deferred} OR {$alias}.status = 10)";

        return [$condition, $params];
    }

    /**
     * Próxima fase na sequência do edital para validação de datas, ignorando fases de recurso.
     * (Recursos são laterais à linha principal; não devem limitar o término das avaliações anteriores.)
     */
    public static function getNextPhaseForDateValidation(EvaluationMethodConfiguration $emc): EvaluationMethodConfiguration|Opportunity|null
    {
        $phase = $emc->opportunity;
        $value = null;
        while (!$value && ($phase = $phase->nextPhase)) {
            if ($phase->isAppealPhase) {
                continue;
            }
            if ($phase->isDataCollection || $phase->isLastPhase) {
                $value = $phase;
            } elseif ($childEmc = $phase->evaluationMethodConfiguration) {
                $value = $childEmc;
            }
        }

        return $value;
    }

    /**
     * Data de término usada como limite superior na validação entre fases (fim de avaliação ou de coleta, conforme existir).
     *
     * @param Opportunity|EvaluationMethodConfiguration|null $phase
     */
    public static function getPhaseEndUpperBoundForValidation(EvaluationMethodConfiguration|Opportunity|null $phase): ?\DateTime
    {
        if ($phase === null) {
            return null;
        }
        if ($phase instanceof EvaluationMethodConfiguration) {
            return $phase->evaluationTo;
        }
        if ($phase->isLastPhase) {
            return $phase->publishTimestamp;
        }
        if ($emc = $phase->evaluationMethodConfiguration) {
            if ($emc->evaluationTo) {
                return $emc->evaluationTo;
            }
        }

        return $phase->registrationTo;
    }

    /**
     * Move para a coleta a configuração de avaliação que ficou numa fase sem formulário e sem inscrições, e exclui essa fase.
     *
     * @return array{moved: int, deferred: array<int, string>} fichas movidas e, por oportunidade, o erro da redistribuição deixada para o job
     */
    public static function moveEvaluationConfigurationsFromEmptyPhasesToDataCollection(App $app): array
    {
        $conn = $app->em->getConnection();
        $conn->beginTransaction();

        try {
            // a fase anterior segue o critério do getter previousPhase, registrado em _init
            $phases = $conn->fetchAllAssociative("
                SELECT
                    phase.id AS phase_id,
                    root.id AS root_id,
                    root.subsite_id,
                    owner_agent.user_id,
                    emc.id AS emc_id,
                    (
                        EXISTS (
                            SELECT 1 FROM registration r
                            WHERE r.opportunity_id = root.id AND r.status > :draft)
                        AND EXISTS (
                            SELECT 1 FROM evaluationmethodconfiguration_meta m
                            WHERE m.object_id = emc.id
                                AND m.key = 'distributionConfiguration'
                                AND m.value <> 'deactivate')
                    ) AS must_redistribute
                FROM opportunity phase
                    JOIN opportunity root ON root.id = phase.parent_id
                    JOIN agent owner_agent ON owner_agent.id = root.agent_id
                    JOIN evaluation_method_configuration emc ON emc.opportunity_id = phase.id
                WHERE
                    phase.status > :trash
                    AND EXISTS (
                        SELECT 1 FROM opportunity_meta m
                        WHERE m.object_id = phase.id AND m.key = 'isDataCollection' AND m.value = '0')
                    AND NOT EXISTS (
                        SELECT 1 FROM opportunity_meta m
                        WHERE m.object_id = phase.id
                            AND m.value IS NOT NULL
                            AND m.key IN ('isLastPhase', 'isAppealPhase', 'isReportingPhase', 'isExecutionPhase'))
                    AND NOT EXISTS (
                        SELECT 1 FROM opportunity_meta m
                        WHERE m.object_id = phase.id AND m.key = 'appealPhase')
                    AND NOT EXISTS (SELECT 1 FROM registration r WHERE r.opportunity_id = phase.id)
                    AND NOT EXISTS (SELECT 1 FROM opportunity child WHERE child.parent_id = phase.id)
                    AND NOT EXISTS (SELECT 1 FROM evaluation_method_configuration e WHERE e.opportunity_id = root.id)
                    AND NOT EXISTS (
                        SELECT 1 FROM registration r
                        WHERE r.opportunity_id = root.id AND r.status = :approved)
                    AND root.id = (
                        SELECT previous.id
                        FROM opportunity previous
                        WHERE (previous.id = root.id OR previous.parent_id = root.id)
                            AND previous.id < phase.id
                            AND previous.id <> (
                                SELECT final_phase.id
                                FROM opportunity final_phase
                                    JOIN opportunity_meta fm ON fm.object_id = final_phase.id
                                WHERE final_phase.parent_id = root.id
                                    AND final_phase.status > :trash
                                    AND fm.key = 'isLastPhase'
                                    AND fm.value = '1'
                                LIMIT 1)
                            AND previous.status > :trash
                            AND NOT EXISTS (
                                SELECT 1 FROM opportunity_meta m
                                WHERE m.object_id = previous.id
                                    AND m.value IS NOT NULL
                                    AND m.key IN ('isAppealPhase', 'isReportingPhase', 'isExecutionPhase'))
                        ORDER BY previous.id DESC
                        LIMIT 1)
                FOR UPDATE OF phase
            ", [
                'trash' => Entities\Opportunity::STATUS_TRASH,
                'draft' => Entities\Registration::STATUS_DRAFT,
                'approved' => Entities\Registration::STATUS_APPROVED,
            ]);

            foreach ($phases as $phase) {
                $moved = $conn->executeStatement('
                    UPDATE evaluation_method_configuration SET opportunity_id = :root WHERE id = :emc
                ', ['root' => $phase['root_id'], 'emc' => $phase['emc_id']]);

                if ($moved != 1) {
                    throw new \Exception("Configuração de avaliação {$phase['emc_id']} não foi movida para a oportunidade {$phase['root_id']}");
                }

                $deleted = $conn->executeStatement('
                    DELETE FROM opportunity phase
                    WHERE phase.id = :phase
                        AND NOT EXISTS (SELECT 1 FROM registration r WHERE r.opportunity_id = phase.id)
                        AND NOT EXISTS (SELECT 1 FROM opportunity child WHERE child.parent_id = phase.id)
                ', ['phase' => $phase['phase_id']]);

                if ($deleted != 1) {
                    throw new \Exception("Fase {$phase['phase_id']} não foi excluída");
                }
            }

            $conn->commit();
        } catch (\Throwable $e) {
            $conn->rollBack();
            throw $e;
        }

        $deferred = [];

        foreach ($phases as $phase) {
            if ($phase['must_redistribute']) {
                // sem limpar, o Doctrine pode devolver a ficha ainda ligada à fase excluída
                $app->em->clear();
                $emc = $app->repo('EvaluationMethodConfiguration')->find($phase['emc_id']);

                try {
                    $emc->redistributeCommitteeRegistrations();
                } catch (\Throwable $e) {
                    $deferred[$phase['root_id']] = $e->getMessage();

                    $app->enqueueJob(
                        \Opportunities\Jobs\RedistributeCommitteeRegistrations::SLUG,
                        ['evaluationMethodConfiguration' => $emc],
                        'now',
                        user: $phase['user_id'],
                        subsite: $phase['subsite_id'],
                    );
                }
            }

            $app->enqueueEntityToPCacheRecreation($app->repo('Opportunity')->find($phase['root_id']));
        }

        $app->persistPCachePendingQueue();

        return ['moved' => count($phases), 'deferred' => $deferred];
    }

    /**
     * Retorna a fase atual
     * @param Opportunity $base_opportunity
     * @return Opportunity
     */
    static function getCurrentPhase(Opportunity $base_opportunity){
        $now = new \DateTime;

        $result = $base_opportunity;
        $phases = self::getPhases($base_opportunity);

        foreach($phases as $phase){
            if($phase->registrationTo > $now){
                continue;
            }
            $result = $phase;
        }

        return $result;
    }

    /**
     * Retorna a fase anterior a fase informada
     *
     * @param Opportunity $phase
     * @return Opportunity a fase anterior
     */
    static function getPreviousPhase(Opportunity $phase){
        if (!$phase->isOpportunityPhase) {
            return null;
        }

        $base_opportunity = self::getBaseOpportunity($phase);

        $phases = self::getPhases($base_opportunity);

        $result = $base_opportunity;

        foreach($phases as $p){
            if ($p->registrationFrom && $phase->registrationFrom) {
                if ($p->registrationFrom < $phase->registrationFrom) {
                    $result = $p;
                }
            } else if ($p->createTimestamp != $phase->createTimestamp) {
                if ($p->createTimestamp < $phase->createTimestamp) {
                    $result = $p;
                }
            } else {
                if ($p->id < $phase->id) {
                    $result = $p;
                }
            }
        }

        return $result;
    }


    /**
     * Retorna as fases do oportunidade informado
     *
     * @param Opportunity $opportunity
     * @return Opportunity[]
     */
    static function getPhases(Opportunity $opportunity){
        if ($opportunity->canUser('@control')) {
            $status = [0,-1];
        } else {
            $status = -1;
        }

        $app = App::i();
        $phases = $app->repo('Opportunity')->findBy([
            'parent' => $opportunity,
            'status' => $status
        ],['registrationTo' => 'ASC', 'id' => 'ASC']);

        $phases = array_filter($phases, function($item) {
            if($item->isOpportunityPhase){
                return $item;
            }
        });

        return $phases;
    }

    static function getPreviousPhaseRegistration($registration){
        $app = App::i();
        $previous = null;

        if($prev_id = $registration->previousPhaseRegistrationId){
            $previous = $app->repo('Registration')->find($prev_id);
        }

        return $previous;
    }

    function _init () {
        $app = App::i();
        $self = $this;
        $registration_repository = $app->repo('Registration');

        $app->hook("entity(Registration).<<insert|send>>:before", function(){
            if($this->previousPhase && !$this->opportunity->isDataCollection){
              $this->sentTimestamp = $this->previousPhase->sentTimestamp;
            }
        });

        $app->hook("entity(Registration).status(<<*>>)", function(){
            if($this->previousPhase && !$this->opportunity->isDataCollection && $this->status > 0){
                $this->sentTimestamp = $this->previousPhase->sentTimestamp;
            }
        });

        // Redireciona o usuario sempre para a primeira fase
        $app->hook("GET(opportunity.<<single|edit>>):<<*>>", function() use ($app) {
            $entity = $this->requestedEntity;
            if(!$entity->isFirstPhase){
                $url = $app->createUrl("opportunity",$this->action,[$entity->firstPhase->id]);
                $app->redirect($url);
            }
        });

        $app->hook('view.partial(singles/registration-edit--categories).params', function(&$params, &$template) use ($app) {
            if($this->controller->requestedEntity->opportunity->isOpportunityPhase && !$this->controller->requestedEntity->preview) {
                $template = '_empty';
                return;
            }
        });

        $app->hook('view.partial(singles/registration-edit--agents).params', function(&$params, &$template) use ($app) {
            if($this->controller->requestedEntity->opportunity->isOpportunityPhase) {
                $template = '_empty';
                return;
            }
        });

        $app->view->enqueueStyle('app', 'plugin-opportunity-phases', 'css/opportunity-phases.css');

        /**
         * Getters das oportuniddes
         */

        $app->hook('entity(Opportunity).get(isFirstPhase)', function(&$value) {
            /** @var Opportunity $this */
           $value = !$this->parent;
        });

        $app->hook('entity(Opportunity).get(firstPhase)', function(&$value) {
            /** @var Opportunity $this */
            $value = $this->parent ? $this->parent : $this;
        });

        $app->hook('entity(Opportunity).get(previousPhase)', function(&$value) use ($app) {
            /** @var Opportunity $this */
            $first_phase = $this->firstPhase;
            if(!$first_phase->id) {
                return;
            }
            if($this->isNew()) {
                if($this->isReportingPhase) {
                    $value = $first_phase->lastPhase;
                    while($next_phase = $value->nextPhase) {
                        $value = $next_phase;
                    }
                } else {
                    $value = $first_phase->lastPhase->previousPhase;
                }
                return;
            }
            if($this->isFirstPhase) {
                return null;
            }

            if($this->isAppealPhase) {
                $value = $this->parent;
                return;
            }

            if(!$this->isLastPhase) {
                $this->enableCacheGetterResult('previousPhase');
            }

            $last_phase = $this->isLastPhase ? $this : $this->lastPhase;

            $complement = "";
            if($this->isLastPhase) {
                $complement = "o.id <> :this AND";
            } else {
                if(!$this->isLastPhase) {
                    $complement = "o.id < :this AND";
                }
                if(!$this->isReportingPhase) {
                    $complement = "o.id <> :last AND o.id < :this AND";
                }
            }

            $query = $app->em->createQuery("
                SELECT o
                FROM MapasCulturais\Entities\Opportunity o
                LEFT JOIN o.__metadata om WITH om.key = 'isAppealPhase'
                LEFT JOIN o.__metadata orp WITH orp.key = 'isReportingPhase'
                LEFT JOIN o.__metadata om2 WITH om2.key = 'isExecutionPhase'
                WHERE
                    {$complement}
                    (
                        o.id = :parent OR
                        (o.parent = :parent AND o.id <> :this)
                    )
                    AND om.value IS NULL
                    AND orp.value IS NULL
                    AND om2.value IS NULL
                    AND o.status > -10
                ORDER BY o.id DESC");

            $query->setMaxResults(1);
            
            $params = [
                "parent" => $first_phase,
                "this" => $this,
            ];

            if(!$this->isReportingPhase && !$this->isLastPhase) {
                $params["last"] = $last_phase;
            }

            $query->setParameters($params);

            $value = $query->getOneOrNullResult();
        });

        $app->hook('entity(Opportunity).get(previousPhases)', function(&$value) use ($app) {
            /** @var Opportunity $this */
            $first_phase = $this->firstPhase;
            if(!$first_phase->id) {
                return;
            }
            if($this->isNew()) {
                $value = $first_phase->lastPhase->previousPhases;
                return;
            }
            if($this->isFirstPhase) {
                $value = [];
                return;
            }

            if(!$this->isLastPhase) {
                $this->enableCacheGetterResult('previousPhases');
            }

            $class = Opportunity::class;
            if($this->isLastPhase) {
                $query = $app->em->createQuery("
                    SELECT o
                    FROM $class o
                    WHERE
                        (o.id = :parent OR
                        (o.parent = :parent AND o.id <> :this))
                        AND o.status > -10
                    ORDER BY CASE WHEN o.registrationFrom IS NULL THEN 1 ELSE 0 END ASC, o.registrationFrom ASC, o.id ASC");
            } else {
                $query = $app->em->createQuery("
                    SELECT o
                    FROM $class o
                    WHERE
                        (o.id = :parent OR
                        (o.parent = :parent AND o.registrationFrom <= (SELECT this.registrationFrom FROM $class this WHERE this.id = :this) AND o.id <> :this))
                        AND o.status > -10
                    ORDER BY o.registrationFrom ASC");
            }
                
            $query->setParameters([
                "parent" => $first_phase,
                "this" => $this
            ]);

            $value = $query->getResult();
        });

        $app->hook('entity(Opportunity).get(nextPhase)', function(&$value) use ($app) {
            /** @var Opportunity $this */
            $first_phase = $this->firstPhase;
            if(!$first_phase->id) {
                return;
            }
            if($this->isNew()) {
                if($this->isReportingPhase) {
                    $value = null;
                } else {
                    $value = $first_phase->lastPhase;
                }

                return;
            }

            $this->enableCacheGetterResult('nextPhase');

            $class = Opportunity::class;
            $last_phase = $this->lastPhase;

            $query = $app->em->createQuery("
                SELECT o
                FROM $class o
                WHERE
                    o.parent = :parent AND
                    o.id > :this AND
                    o.id <> :lastPhase AND
                    o.status > -10
                ORDER BY o.id ASC");

            $query->setMaxResults(1);
            $query->setParameters([
                "parent" => $first_phase,
                "this" => $this,
                "lastPhase" => $last_phase
            ]);

            if($result = $query->getOneOrNullResult()) {
                $value = $result;
            } else if(!$this->isReportingPhase) {
                $value = $last_phase;
            }

        });

        $app->hook('entity(Opportunity).get(nextPhases)', function(&$value) use ($app) {
            /** @var Opportunity $this */
            $first_phase = $this->firstPhase;
            if(!$first_phase->id) {
                return;
            }
            if($this->isNew()) {
                $value = [$first_phase->lastPhase];
                return;
            }

            if($this->isLastPhase) {
                $value = [];
                return;
            }

            $this->enableCacheGetterResult('nextPhases');

            $class = Opportunity::class;
            $last_phase = $this->lastPhase;

            $query = $app->em->createQuery("
                SELECT o
                FROM $class o
                WHERE
                    o.parent = :parent AND
                    o.id > :this AND
                    o.id <> :lastPhase AND
                    o.status > -10
                ORDER BY o.id ASC");

            $query->setParameters([
                "parent" => $first_phase,
                "this" => $this,
                "lastPhase" => $last_phase
            ]);

            $value = $query->getResult();
            $value[] = $last_phase;
        });

        /**
         * Retornar a lista de fases de coleta de dados, independentemente de se a coleta de dados está ou não habilitada.
         */
        $app->hook('entity(Opportunity).get(allPhases)', function(&$values) use ($app) {
            /** @var Opportunity $this */

            $first_phase = $this->firstPhase;
            if(!$first_phase->id) {
                return;
            }

            $this->enableCacheGetterResult('allPhases');

            $values = [$first_phase];
            $class = Opportunity::class;
            $query = $app->em->createQuery("
                SELECT o
                FROM $class o
                WHERE o.parent = :parent AND o.status = -1
                ORDER BY o.registrationFrom ASC, o.id ASC");

            $query->setParameters([
                "parent" => $first_phase,
            ]);

            $last_phase = null;
            $reporting_phases = [];

            foreach($query->getResult() as $opp) {
                if ($opp->isReportingPhase) {
                    $reporting_phases[] = $opp;
                } elseif ($opp->isLastPhase) {
                    $last_phase = $opp;
                } else {
                    $values[] = $opp;
                }
            }

            if($last_phase) {
                $values[] = $last_phase;
            }

            /**
             * Adiciona as fases de prestação de informações ao final da lista de fases.
             */
            if ($reporting_phases) {
                $values = array_merge($values, $reporting_phases);
            }
        });

        /**
         * retorna a lista de fases de coleta de dados e avaliação
         */
        $app->hook('entity(Opportunity).get(phases)', function (&$value) use($app) {
            /** @var Opportunity $this */

            $this->enableCacheGetterResult('phases');

            $result = [];
            $can_control = $this->firstPhase->canUser('@control');
            $app->disableAccessControl();

            $firstPhase = $this->firstPhase;


            if($opportunity_phases = $firstPhase->allPhases){
                foreach($opportunity_phases as $key => $opportunity){
                    $mout_simplify = "id,name,summary,currentUserPermissions,relatedAgents,agentRelations";

                    $emc = $opportunity->evaluationMethodConfiguration;
                    if($opportunity->isDataCollection || $opportunity->isFirstPhase || $opportunity->isLastPhase){
                        $app->applyHook('module(OpportunityPhases).dataCollectionPhaseData', [&$mout_simplify]);

                        $item = $opportunity->simplify("{$mout_simplify},type,publishedRegistrations,publishTimestamp,registrationFrom,registrationTo,isContinuousFlow,hasEndDate,hidePhaseDates,isDataCollection,isFirstPhase,isLastPhase,isReportingPhase,isLastReportingPhase,files,statusLabels");
                        $item->appealPhase = $opportunity->appealPhase;

                        $item->registrationSteps = [];
                        foreach ($opportunity->registrationSteps as $step) {
                            $simplifiedStep = $step->simplify("id,name,displayOrder,metadata");
                            $item->registrationSteps[] = $simplifiedStep;
                        }

                        if($emc){
                            $item->evaluationMethodConfiguration = $emc->simplify("id,name,evaluationFrom,evaluationTo,useCommitteeGroups,evaluateSelfApplication,sealExemptionConfig,canEditSealConfig");
                            $item->evaluationMethodConfiguration->appealPhase = $emc->appealPhase;
                        }

                        $result[] = $item;
                    }

                    if($emc){
                        $emc_simplify = $can_control
                            ? "id,name,summary,currentUserPermissions,relatedAgents,agentRelations"
                            : "id,name,summary,currentUserPermissions";

                        if($opportunity->isDataCollection){
                            $emc_simplify.=",ownerId";
                        }

                        $app->applyHook('module(OpportunityPhases).evaluationPhaseData', [&$emc_simplify]);

                        $emc_fields = $can_control
                            ? "{$emc_simplify},type,opportunity,infos,evaluationFrom,evaluationTo,relatedAgents,agentRelations"
                            : "{$emc_simplify},type,opportunity,infos,evaluationFrom,evaluationTo";
                        $item = $emc->simplify($emc_fields);
                        if($appeal_phase = $emc->appealPhase) {
                            $item->appealPhase = $appeal_phase;
                            $item->opportunity = $opportunity->simplify('id,isFirstPhase,isLastPhase,isReportingPhase,isLastReportingPhase,isContinuousFlow,hasEndDate,hidePhaseDates,files,statusLabels,relatedAgents,agentRelations');
                            $item->opportunity->appealPhase = (object) $appeal_phase->jsonSerialize();
                            $item->opportunity->appealPhase->relatedAgents = $appeal_phase->relatedAgents;
                            $item->opportunity->appealPhase->agentRelations = $appeal_phase->agentRelations;
                            if ($appeal_phase->evaluationMethodConfiguration) {
                                $item->opportunity->appealPhase->evaluationMethodConfiguration = (object) $appeal_phase->evaluationMethodConfiguration->jsonSerialize();
                                if ($can_control) {
                                    $item->opportunity->appealPhase->evaluationMethodConfiguration->relatedAgents = $appeal_phase->evaluationMethodConfiguration->relatedAgents;
                                    $item->opportunity->appealPhase->evaluationMethodConfiguration->agentRelations = $appeal_phase->evaluationMethodConfiguration->agentRelations;
                                }
                            }
                        }
                        

                        $result[] = $item;
                    }
                }
            }

            $app->enableAccessControl();

            $value = $result;
        });

        $app->hook('entity(Opportunity).get(countEvaluations)', function(&$value) use ($app) {
            /** @var Opportunity $this */

            $this->enableCacheGetterResult('countEvaluations');

            $conn = $app->em->getConnection();

            $v = 0;
            if($result = $conn->fetchAll( "SELECT COUNT(*) AS qtd FROM evaluations WHERE opportunity_id = {$this->id}")){
                $v = $result[0]['qtd'];
            }

            $value = $v;

        });

        $app->hook('entity(Opportunity).get(lastCreatedPhase)', function(&$value) {
            /** @var Opportunity $this */

            $this->enableCacheGetterResult('lastCreatedPhase');

            $first_phase = $this->firstPhase;
            $value = Module::getLastCreatedPhase($first_phase);
        });

        $app->hook('entity(Opportunity).get(lastPhase)', function(&$value) use ($app) {
             /** @var Opportunity $this */

            $this->enableCacheGetterResult('lastPhase');

             $first_phase = $this->firstPhase;
             if(!$first_phase->id) {
                 return null;
             }

             if($this->isNew()) {
                 return $first_phase->lastPhase;
             }

             if($this->isLastPhase){
                return $this;
             }

             $class = Opportunity::class;

             $query = $app->em->createQuery("
                 SELECT o
                 FROM $class o
                 JOIN o.__metadata m WITH m.key = 'isLastPhase' AND m.value = '1'
                 WHERE o.parent = :parent AND o.status > -10"
                );

             $query->setMaxResults(1);
             $query->setParameters([
                 "parent" => $first_phase,
             ]);

             $value = $query->getOneOrNullResult();

             return;
        });

        $app->hook('entity(Registration).get(lastPhase)', function(&$value) use ($app) {
            /** @var Registration $this */
            $opportunity = $this->opportunity->isLastPhase ? $this->opportunity : $this->opportunity->lastPhase;
            $value = $app->repo('Registration')->findOneBy(['number' => $this->number, 'opportunity' => $opportunity]);
        });

        /**
         * Getters das fases de avaliação
         */

         $app->hook('entity(EvaluationMethodConfiguration).get(previousPhase)', function(&$value, $app) {
            /** @var EvaluationMethodConfiguration $this */

            $this->enableCacheGetterResult('previousPhase');

            $previous_phase = $this->opportunity;
            if ($previous_phase->isDataCollection) {
                $value = $previous_phase;
            } else {
                while(!$value && ($previous_phase = $previous_phase->previousPhase)) {
                    if ($emc = $previous_phase->evaluationMethodConfiguration) {
                        $value = $emc;
                    } elseif ($previous_phase->isDataCollection) {
                        $value = $previous_phase;
                    }
                }
            }
         });

         $app->hook('entity(EvaluationMethodConfiguration).get(nextPhase)', function(&$value) use($app) {
            /** @var EvaluationMethodConfiguration $this */

            $this->enableCacheGetterResult('nextPhase');

            $phase = $this->opportunity;
            while(!$value && ($phase = $phase->nextPhase)) {
                if ($phase->isDataCollection || $phase->isLastPhase) {
                    $value = $phase;
                } else if ($emc = $phase->evaluationMethodConfiguration) {
                    $value = $emc;
                }
            }
         });

        /**
         * Getters das inscrições
         */

        $app->hook('entity(Registration).get(previousPhase)', function(&$value) use($registration_repository) {
            /** @var Registration $this */

            $this->enableCacheGetterResult('previousPhase');

            if($this->previousPhaseRegistrationId) {
                $value = $registration_repository->find($this->previousPhaseRegistrationId);
            }

            if($value == $this) {
                $value = null;
            }
        });

        $app->hook('entity(Registration).get(nextPhase)', function(&$value) use($registration_repository) {
            /** @var Registration $this */

            $this->enableCacheGetterResult('nextPhase');

            if ($this->nextPhaseRegistrationId) {
                $value = $registration_repository->find($this->nextPhaseRegistrationId);
            }

            if($value == $this) {
                $value = null;
            }
        });

        $app->hook('entity(Registration).get(appealPhase)', function(&$value) use($registration_repository) {
            /** @var Registration $this */

            $this->enableCacheGetterResult('appealPhase');

            if($appeal_phase = $this->opportunity->appealPhase) {
                $value = $registration_repository->findOneBy([
                    'opportunity' => $appeal_phase, 
                    'number' => $this->number
                ]);
            }
        });

        /** @var \MapasCulturais\Connection $conn */
        $conn = $app->em->getConnection();

        $app->hook('entity(Registration).get(<<projectName|field_*>>)', function(&$value, $field_name) use($conn, $app) {
            /** @var Registration $this */

            if(!$this->canUser('viewPrivateData')) {
                return;
            }

            if(!isset($value) || $value === null || $value === '' || $value === []){
                $app->disableAccessControl();
                $reg = $conn->fetchAssociative("SELECT object_id, value FROM registration_meta WHERE key = '{$field_name}' AND object_id in (SELECT id FROM registration WHERE number = '{$this->number}')");

                if($reg && $this->id != $reg['object_id']){
                    $value = $reg['value'];
                    if($def = $this->getRegisteredMetadata($field_name)){
                        if(is_callable($def->unserialize)){
                            $registration = $app->repo('Registration')->find($reg['object_id']);
                            $cb = $def->unserialize;
                            $value = $cb($value, $registration, $def);
                        }
                    }
                }
                $app->enableAccessControl();
            }
        });

        $app->hook('entity(Registration).get(isFirstPhase)', function(&$value) {
            /** @var Registration $this */
            $value = $this->opportunity->isFirstPhase ? true : false;
        });

        $app->hook('entity(Registration).get(firstPhase)', function(&$value) use($registration_repository) {
            /** @var Registration $this */

            $this->enableCacheGetterResult('firstPhase');

            $opportunity = $this->opportunity;

            $value = $registration_repository->findOneBy(['opportunity' => $opportunity->firstPhase, 'number' => $this->number]);

        });

        /**
         * NOVAS ROTAS
         */

        $app->hook('API(opportunity.phases)', function() use($app) {
            /** @var \MapasCulturais\Controller $this */

            $opportunity = $app->repo('Opportunity')->find($this->data['@opportunity']);
            $result = $opportunity->phases;

            $this->json($result);
        });

        $app->hook('API(opportunity.phase)', function() use($app) {

            $opportunity = $app->repo('Opportunity')->find($this->data['@opportunity']);
            $result = $opportunity->simplify('summary','publishedRegistrations');
            $result->evaluationOpen = $opportunity->evaluationMethodConfiguration->evaluationOpen;
            $this->json($result);
        });

        // rota
        $app->hook('ALL(opportunity.syncRegistrations)', function() use($app, $self) {
            /** @var \MapasCulturais\Controllers\Opportunity $this */
            $opportunity = $this->requestedEntity;

            $opportunity->enqueueRegistrationSync();

           $app->enqueueOrReplaceJob(UpdateSummaryCaches::SLUG, [
                'opportunity' => $opportunity,
                'evaluationMethodConfiguration' => $opportunity->evaluationMethodConfiguration?: null
            ], '90 seconds');

            $this->finish(['message' => i::__('Sincronização das inscrições enfileirada para processamento em segundo plano')]);
        });

        // action para importar as inscrições da última fase concluida
        $app->hook('ALL(opportunity.importPreviousPhaseRegistrations)', function() use($app, $self) {
            /** @var \MapasCulturais\Controllers\Opportunity $this */
            $opportunity = $this->requestedEntity;

            $opportunity->enqueueRegistrationSync();

            $this->finish(['message' => i::__('Sincronização das inscrições enfileirada para processamento em segundo plano')]);
        });

        /**
         * Permissões
         */

        $app->hook('entity(Opportunity).canUser(view)', function($user, &$result){
            /** @var Opportunity $this */
            if($this->isOpportunityPhase && $this->status === -1){
                $result = true;
            }
        });

        $app->hook('entity(Registration).canUser(view)', function($user, &$result){
            /** @var Registration $this */
            if($result){
                return;
            }

            if($next_phase_registration = $this->nextPhase){
                $result = $next_phase_registration->canUser('view', $user);
            }

            if(!$result && ($appeal_phase = $this->appealPhase)) {
                $result = $appeal_phase->canUser('view', $user);
            }
        });

        $app->hook('entity(Registration).canUser(viewPrivateData)', function($user, &$result) use($app, $registration_repository){
            /** @var Registration $this */
            if($result){
                return;
            }
            
            if(!$result) {
                if($appeal_phase = $this->opportunity->appealPhase) {

                    $registration_appeal_phase = $registration_repository->findOneBy([
                        'opportunity' => $appeal_phase, 
                        'number' => $this->number
                    ]);

                    if($registration_appeal_phase) {
                        $result = $registration_appeal_phase->canUser('viewPrivateData', $user);
                    }
                }
            }
        });


        /**
         * Demais hooks
         */

        /**
         * Serialização das oportunidades para incluir o nome da fase
         * por exemplo:
         * - Período de inscrição (quando não há uma fase de avaliação seguinte)
         * - Período de inscrição / Avaliação documental
         * - Nome da fase de coleta de dados
         * - Nome da fase de coleta de dados / Avaliação técnica
         * - Avaliação técnica (quando a fase de avaliação não sucede )
         */

        $app->hook('entity(Opportunity).jsonSerialize', function (&$data) {
            $current_phase = $this->firstPhase;
            $num = 0;
            $phases = $this->firstPhase->allPhases;

            foreach($phases as $current_phase) {
                if($current_phase->isDataCollection) {
                    $num++;
                }
                if($current_phase->evaluationMethodConfiguration) {
                    $num++;
                }

                if($current_phase->equals($this)) {
                    break;
                }
            }

            if($this->evaluationMethodConfiguration && $this->isDataCollection) {
                $phase_name = $this->isFirstPhase ? i::__('Período de inscrição') : $this->name;

                $num_1 = $num - 1;
                $name = "{$num_1}. {$phase_name} / {$num}. {$this->evaluationMethodConfiguration->name}";

            } else if ($this->evaluationMethodConfiguration) {
                $name = "{$num}. {$this->evaluationMethodConfiguration->name}";
            } else if ($this->isLastPhase) {
                $name = "{$num}. " . i::__('Publicação final do resultado');
            } else {
                $name = "{$num}. {$this->name}";
            }

            $data['phaseName'] = $name;
        });

        /** enfileira job para sincronização das inscrições em segundo plano */
        $app->hook('Entities\Opportunity::enqueueRegistrationSync', function($value, array $registrations = []) use($app) {
            
            // Não deve sincronizar as inscrições em fase de recurso
            if (self::isAppealPhaseOpportunity($this)) {
                return false;
            }

            $data = [
                'opportunity' => $this,
                'registrations' => $registrations
            ];

            $app->enqueueOrReplaceJob(Jobs\SyncPhaseRegistrations::SLUG, $data);
        });

        // sincroniza as inscrições da fase de acordo com o status da fase anterior
        $app->hook('Entities\Opportunity::syncRegistrations', function($value, array $registrations = []) use($app) {
            /** @var Opportunity $this */

            // Não deve sincronizar as inscrições da primeira fase, fase de recurso ou fase de execução
            if ($this->isFirstPhase || self::isAppealPhaseOpportunity($this) || $this->isExecutionPhase) {
                return false;
            }

            $this->checkPermission('@control');

            if ($app->config['app.log.syncRegistrations']) {
                $app->log->debug("Sincronizando inscrições da {$this->name} ({$this->id})");
            }
            $today = new \DateTime;

            $result = (object) [
                'imported' => [],
                'deleted' => []
            ];

            if ($this->registrationFrom <= $today || $this->isLastPhase || $this->isFinalReportingPhase) {

                $as_draft = $this->isDataCollection;

                $result->imported = $this->importPreviousPhaseRegistrations($as_draft, $registrations);
                $result->deleted = $this->removeOrphanRegistrations($registrations);
            }

            // Propaga para a próxima fase principal (ignora recurso, inclui publicação final).
            $nextPhase = self::getNextMainPhase($this);
            if ($nextPhase) {
                // ---------------------------------------------------------------
                // Guard anti-loop (defesa em profundidade — spec §3.6)
                //
                // A cascata de sincronização é uma recursão síncrona que percorre
                // as fases principais da oportunidade. Como a arquitetura é uma
                // lista linear finita, a profundidade normal é <= count(allPhases).
                // Qualquer valor superior indica um ciclo patológico (ex.: nextPhase
                // retornando uma fase anterior por metadado corrompido) e deve ser
                // abortado para evitar recursão infinita.
                //
                // O contador é por inscrição por evento de sync: dentro de um mesmo
                // evento, todos os registros atravessam a mesma cadeia de fases, de
                // modo que a profundidade da cascata == avanço por inscrição.
                // ---------------------------------------------------------------
                $limit = self::getSyncCascadeLimit($this);
                self::$syncCascadeDepth++;
                try {
                    if (self::$syncCascadeDepth > $limit) {
                        $app->log->warning(sprintf(
                            '[Guard anti-loop] Cascata de sincronizacao abortada: profundidade %d excedeu o limite %d '
                            . '(count(allPhases)+1) ao propagar para a fase "%s" (id=%s) a partir da fase "%s" (id=%s). '
                            . 'Possivel ciclo patologico entre fases da oportunidade id=%s.',
                            self::$syncCascadeDepth,
                            $limit,
                            $nextPhase->name,
                            $nextPhase->id,
                            $this->name,
                            $this->id,
                            $this->firstPhase->id
                        ));
                    } else {
                        $nextPhase->syncRegistrations($registrations);
                    }
                } finally {
                    self::$syncCascadeDepth--;
                }
            }
            return $result;
        });

        // Remove as inscrições que não devem mais estar na fase
        $app->hook('Entities\Opportunity::removeOrphanRegistrations', function($value, array $registrations = []) use($app) {
            /** @var Opportunity $this */

            if ($this->isFirstPhase || $this->isLastPhase || self::isAppealPhaseOpportunity($this) || $this->isExecutionPhase) {
                return;
            }

            $this->checkPermission('@control');

            if ($app->config['app.log.syncRegistrations']) {
                $app->log->debug("  >> REMOVENDO inscrições órfãs da {$this->name} ({$this->id})");
            }

            $first_phase = $this->firstPhase;
            $previous_phase = $this->isFinalReportingPhase ? $this->lastPhase : $this->previousPhase;
            if ($app->config['app.log.syncRegistrations']) {
                $app->log->debug("  >>>>>>>  PREVIOUS  {$previous_phase->name} ({$previous_phase->id})");
            }

            $where_numbers = '';

            if ($registrations) {
                $numbers = [];
                foreach($registrations as $reg) {
                    if($reg instanceof Registration) {
                        $numbers[] = "'{$reg->number}'";
                    } else {
                        $numbers[] = "'" . ($reg['number'] ?? $reg) . "'";
                    }
                }

                $numbers = implode(',', $numbers);
                $where_numbers = "r1.number IN ({$numbers}) AND";
            }

            // para a publicação final, mantém inscrições com status > 0 na primeira fase
            $appeal_params = [];
            if ($this->isLastPhase) {
                $qualified_status_dql = 'r2.status > 0';
            } elseif (!self::appealPhaseAffectsSync($previous_phase)
                && $this->isReportingPhase
                && !$this->isFinalReportingPhase
                && !$previous_phase->isLastPhase
            ) {
                $qualified_status_dql = 'r2.status > 0';
            } else {
                [$qualified_status_dql, $appeal_params] = self::getPreviousPhaseQualificationDql('r2', $previous_phase);
            }

            $have_numbers_query = "";
            if(!$this->isReportingPhase) {
                $have_numbers_query = $where_numbers;
            }

            $dql = "
                    SELECT
                        r1
                    FROM
                        MapasCulturais\Entities\Registration r1
                    WHERE
                        r1.opportunity = :target_opportunity AND
                        $have_numbers_query
                        r1.number NOT IN (
                            SELECT
                                r2.number
                            FROM
                                MapasCulturais\Entities\Registration r2
                            WHERE
                                r2.opportunity = :previous_opportunity AND
                                {$qualified_status_dql}
                        )
                    ORDER BY r1.id ASC
                ";


            $query = $app->em->createQuery($dql);

            $query->setMaxResults(1);

            $query->setParameters([
                'previous_opportunity' => $previous_phase,
                'target_opportunity' => $this,
            ] + $appeal_params);

            $deleted_registrations = [];
            $count = 0;

            $app->disableAccessControl();
            while ($registration = $query->getOneOrNullResult()) {
                $count++;
                $deleted_registrations[] = $registration->number;
                if($app->config['app.log.syncRegistrations']) {
                    $app->log->debug("   >>> [{$count}] Removendo inscrição {$registration->number} da fase {$first_phase->name}/{$this->name} ({$this->id})");
                }
                // Limpa next/previous antes do delete e remove prestações encadeadas,
                // evitando fichas órfãs (card conta, listagem some).
                self::deleteRegistrationCleaningPhasePointers($registration);
                $app->em->clear();
            }
            $app->enableAccessControl();

            return $deleted_registrations;
        });

        // Importa as inscrições selecionadas da fase anterior
        $app->hook('Entities\Opportunity::importPreviousPhaseRegistrations', function($value, $as_draft = false, array $registrations = []) use($app, $self){
            /** @var Opportunity $this */

            // Não deve sincronizar as inscrições na primeira fase, fase de recurso ou fase de execução
            if ($this->isFirstPhase || self::isAppealPhaseOpportunity($this) || $this->isExecutionPhase) {
                return;
            }

            $lock_key = "importPreviousPhaseRegistrations:{$this->id}";
            $app->lock($lock_key, wait_for_unlock:10, expire_in:10 * MINUTE_IN_SECONDS);

            try {
            $this->checkPermission('@control');


            if($app->config['app.log.syncRegistrations']) {
                $app->log->debug("  >> IMPORTANDO inscrições da fase {$this->name} ({$this->id})");
            }

            $first_phase = $this->firstPhase;
            $previous_phase = $this->previousPhase;

            $where_numbers = '';
            if ($registrations) {
                $numbers = [];
                foreach($registrations as $current_phase_registration) {
                    if($current_phase_registration instanceof Registration) {
                        $numbers[] = "'{$current_phase_registration->number}'";
                    } else {
                        $numbers[] = "'" . ($current_phase_registration['number'] ?? $current_phase_registration) . "'";
                    }
                }

                $numbers = implode(',', $numbers);
                $where_numbers = "r1.number IN ({$numbers}) AND";
            }


            $app->disableAccessControl();

            $new_registrations = [];
            $count = 0;

            $repo = $app->repo('Registration');

            if ($this->isLastPhase) {
                $dql = "
                    SELECT
                        r1.id
                    FROM
                        MapasCulturais\Entities\Registration r1
                    WHERE
                        {$where_numbers}
                        r1.status > 0 AND
                        r1.opportunity = :previous_opportunity

                    ORDER BY r1.id ASC";

                $query = $app->em->createQuery($dql);

                $query->setParameters([
                    'previous_opportunity' => $first_phase,
                ]);

                $ids = $query->getSingleColumnResult();

                foreach($ids as $registration_id) {
                    $count++;

                    $registration = $repo->find($registration_id);
                    while($next_registration_phase = $registration->nextPhase) {
                        $next_opportunity = $next_registration_phase->opportunity;
                        // Prestação e execução vêm depois da publicação: o resultado publicado é o da
                        // última fase antes delas (rascunho de prestação virava "inválida").
                        if($next_opportunity->isLastPhase
                            || $next_opportunity->isReportingPhase
                            || $next_opportunity->isFinalReportingPhase
                            || $next_opportunity->isExecutionPhase
                        ) {
                            break;
                        } else{
                            $registration = $next_registration_phase;
                        }
                    }

                    if($app->config['app.log.syncRegistrations']) {
                        $app->log->debug("   >>> [{$count}] Importando inscrição {$registration->number} para a fase {$first_phase->name}/{$this->name} ({$this->id})");
                    }

                    if($current_phase_registration = $repo->findOneBy(['number' => $registration->number, 'opportunity' => $this])) {
                        $current_phase_registration->__skipQueuingPCacheRecreation = true;

                    } else {
                        $current_phase_registration = $current_phase_registration = $self->createPhaseRegistration($this, $registration);
                    }

                    $opp_phase = $registration->opportunity;
                    $phase = $opp_phase->evaluationMethodConfiguration ?: $opp_phase;
                    $label = $self->getRegistrationStatusLabels($registration->status)[1];
                    $label = str_replace('{PHASE_NAME}', $phase->name, $label);

                    $current_phase_registration->consolidatedResult = $label;
                    $current_phase_registration->score = $registration->score;

                    $methods = [
                        Registration::STATUS_DRAFT => 'setStatusToInvalid',
                        Registration::STATUS_SENT => 'setStatusToSent',
                        Registration::STATUS_APPROVED => 'setStatusToApproved',
                        Registration::STATUS_NOTAPPROVED => 'setStatusToNotApproved',
                        Registration::STATUS_WAITLIST => 'setStatusToWaitlist',
                        Registration::STATUS_PARTIALLY_APPROVED => 'setStatusToApproved',
                        Registration::STATUS_INVALID => 'setStatusToInvalid',
                    ];

                    $method = $methods[$registration->status];

                    $current_phase_registration->$method();

                    $new_registrations[] = $current_phase_registration->number;

                    $app->em->clear();
                }


            } else if($this->isReportingPhase && !$this->isFinalReportingPhase && !$previous_phase->isLastPhase) {
                [$qualified_status_dql, $appeal_params] = self::getPreviousPhaseQualificationDql('r1', $previous_phase);

                $dql = "
                    SELECT
                        r1
                    FROM
                        MapasCulturais\Entities\Registration r1
                    WHERE
                        r1.opportunity = :previous_opportunity AND
                        {$qualified_status_dql} AND
                        r1.number NOT IN (
                            SELECT
                                r2.number
                            FROM
                                MapasCulturais\Entities\Registration r2
                            WHERE
                                r2.opportunity = :target_opportunity
                        )
                    ORDER BY r1.id ASC";

                $query = $app->em->createQuery($dql);
                $query->setMaxResults(1);

                $query->setParameters([
                    'previous_opportunity' => $previous_phase,
                    'target_opportunity' => $this
                ] + $appeal_params);

                while ($registration = $query->getOneOrNullResult()) {
                    $count++;
                    if($app->config['app.log.syncRegistrations']) {
                        $app->log->debug("   >>> [{$count}] Importando inscrição {$registration->number} para a fase {$first_phase->name}/{$this->name} ({$this->id})");
                    }

                    $current_phase_registration = $self->createPhaseRegistration($this, $registration);

                    if(!$as_draft){
                        $current_phase_registration->send(false);
                    }

                    $new_registrations[] = $current_phase_registration->number;
                    $app->em->clear();

                }
            } else if($this->isFinalReportingPhase) {
                $last_phase = $this->lastPhase;
                $dql = "
                    SELECT
                        r1.id
                    FROM
                        MapasCulturais\Entities\Registration r1
                    WHERE
                        r1.status = 10 AND
                        r1.opportunity = :previous_opportunity

                    ORDER BY r1.id ASC";

                $query = $app->em->createQuery($dql);

                $query->setParameters([
                    'previous_opportunity' => $last_phase,
                ]);

                $ids = $query->getSingleColumnResult();

                // Ponto de extensão (ADR-0021): permite que módulos filtrem os
                // candidatos à importação sem alterar a consulta. Recebe os ids
                // das inscrições da fase de origem (na prestação final, a
                // $previous_phase é a última fase) e a fase de destino ($this).
                // Sem consumidor registrado, o comportamento é idêntico.
                $candidates = $ids;
                $app->applyHook('OpportunityPhases.importPreviousPhaseRegistrations.candidates', [&$candidates, $this, $previous_phase]);

                foreach($candidates as $registration_id) {
                    $count++;

                    $registration = $repo->find($registration_id);
                    while($next_registration_phase = $registration->nextPhase) {
                        if($next_registration_phase->opportunity->isFinalReportingPhase) {
                            break;
                        } else{
                            $registration = $next_registration_phase;
                        }
                    }

                    if ($app->config['app.log.syncRegistrations']) {
                        $app->log->debug("   >>> [{$count}] Importando inscrição {$registration->number} para a fase {$first_phase->name}/{$this->name} ({$this->id})");
                    }
                    
                    if($current_phase_registration = $repo->findOneBy(['number' => $registration->number, 'opportunity' => $this])) {
                        $current_phase_registration->__skipQueuingPCacheRecreation = true;

                    } else {
                        $current_phase_registration = $self->createPhaseRegistration($this, $registration);
                    }
                    
                    $opp_phase = $registration->opportunity;
                    $phase = $opp_phase->evaluationMethodConfiguration ?: $opp_phase;
                    $label = $self->getRegistrationStatusLabels($registration->status)[0];
                    
                    $current_phase_registration->consolidatedResult = $label;
                    $current_phase_registration->score = $registration->score;

                    $method = 'setStatusToDraft';
                    $current_phase_registration->$method();

                    $new_registrations[] = $current_phase_registration->number;

                    $app->em->clear();
                }
            } else {
                [$qualified_status_dql, $appeal_params] = self::getPreviousPhaseQualificationDql('r1', $previous_phase);

                $dql = "
                    SELECT
                        r1.id
                    FROM
                        MapasCulturais\Entities\Registration r1
                    WHERE
                        r1.opportunity = :previous_opportunity AND
                        {$where_numbers}
                        {$qualified_status_dql} AND
                        r1.number NOT IN (
                            SELECT
                                r2.number
                            FROM
                                MapasCulturais\Entities\Registration r2
                            WHERE
                                r2.opportunity = :target_opportunity
                        )
                    ORDER BY r1.id ASC";

                $query = $app->em->createQuery($dql);

                $query->setParameters([
                    'previous_opportunity' => $previous_phase,
                    'target_opportunity' => $this
                ] + $appeal_params);

                // Ponto de extensão (ADR-0021): permite que módulos filtrem os
                // candidatos à importação sem alterar a consulta. A lista de
                // ids é materializada ANTES do loop porque o filtro pode remover
                // candidatos — no laço anterior com setMaxResults(1), um
                // candidato removido por um filtro externo faria a consulta
                // retornar sempre o mesmo registro (loop infinito). Sem
                // consumidor registrado, o comportamento é idêntico.
                $candidates = $query->getSingleColumnResult();
                $app->applyHook('OpportunityPhases.importPreviousPhaseRegistrations.candidates', [&$candidates, $this, $previous_phase]);

                foreach ($candidates as $registration_id) {
                    $registration = $repo->find($registration_id);

                    if (!$registration) {
                        continue;
                    }

                    $count++;
                    if ($app->config['app.log.syncRegistrations']) {
                        $app->log->debug("   >>> [{$count}] Importando inscrição {$registration->number} para a fase {$first_phase->name}/{$this->name} ({$this->id})");
                    }
                    $current_phase_registration = $self->createPhaseRegistration($this, $registration);

                    if(!$as_draft){
                        $current_phase_registration->send(false);
                    }

                    $new_registrations[] = $current_phase_registration->number;
                    $app->em->clear();

                }
            }

            $numbers_to_repair = $new_registrations;
            if ($registrations) {
                foreach ($registrations as $registration_item) {
                    if ($registration_item instanceof Registration) {
                        $numbers_to_repair[] = $registration_item->number;
                    } else {
                        $numbers_to_repair[] = $registration_item['number'] ?? $registration_item;
                    }
                }
            }

            foreach (array_unique($numbers_to_repair) as $number) {
                self::repairRegistrationChainForNumber($this, (string) $number);
            }

            $app->enqueueEntityToPCacheRecreation($this);
            $app->enableAccessControl();

            return $new_registrations;
            } finally {
                $app->unlock($lock_key);
            }
        });


        $app->hook('entity(Registration).status(<<*>>),entity(Registration).remove:after', function() {
            /** @var Registration $this */
            if($this->skipSync) {
                return;
            }

            $current_phase = $this->opportunity;

            // Não deve sincronizar inscrições em fase de recursos
            if (self::isAppealPhaseOpportunity($current_phase)) {
                return;
            }

            if ($next_phase = self::getNextMainPhase($current_phase)) {
                $next_phase->enqueueRegistrationSync([$this]);
            }

            $last_phase = $current_phase->lastPhase;
            if ($last_phase && (!$next_phase || $last_phase->id !== $next_phase->id)) {
                $last_phase->enqueueRegistrationSync([$this]);
            }
        });

        // muda o status de publicação dos oportunidades
        $app->hook('entity(<<*>>Opportunity).setStatus(1)', function(&$status) {
            if ($this->isOpportunityPhase) {
                $status = -1;
            }
        });

        $app->hook('controller(opportunity).getSelectFields', function(Opportunity $opportunity, array &$fields) use($app) {
            while($opportunity = $opportunity->parent){
                foreach($opportunity->registrationFieldConfigurations as $field){
                    if($field->fieldType == 'select'){
                        if(!isset($fields[$field->fieldName])){
                            $fields[$field->fieldName] = $field;
                        }
                    }
                }
            }
        });

        // envia e-mail para os aprovados na última fase
        $app->hook("entity(Opportunity).publishRegistrations:after", function () use ($app) {
            if (!$this instanceof Entities\ProjectOpportunity || !$this->isLastPhase) {
                return;
            }
            self::sendApprovalEmails($this);
            return;
        });

        // Não permite a criação de inscrições em fases fora da importaçao entre fases
        // Exceção: fase de execução (isExecutionPhase) — o agente abre pedidos manualmente.
        $app->hook('POST(registration.index):before', function() use($app) {
            $opportunity_id = $this->data['opportunityId'] ?? $this->data['opportunity'] ?? -1;
            $opportunity = $app->repo('Opportunity')->find($opportunity_id);

            if($opportunity->isOpportunityPhase && !$opportunity->isExecutionPhase){
                throw new Exceptions\PermissionDenied($app->user, $opportunity, 'register');
            }
        });

        /**
         * Validação das datas da fase de coleta de dados em relação às fases anterior e posterior
         */
        $app->hook('entity(Opportunity).validations', function(&$validations) {
            /** @var Opportunity $this */
            if ($this->firstPhase->isNew()) {
                return;
            }

            $next = $this->evaluationMethodConfiguration;
            if (!$next) {
                $walker = $this;
                while ($n = $walker->nextPhase) {
                    if (!$n->isAppealPhase) {
                        $next = $n;
                        break;
                    }
                    $walker = $n;
                }
            }
            if ($next) {
                if ($next->isLastPhase) {
                    $next_date_from = $next->publishTimestamp;
                    $next_date_to = $next->publishTimestamp;
                    $next_date_from_string = $next_date_from ? $next_date_from->format('Y-m-d H:i:s') : null;
                    $next_date_to_string = $next_date_to ? $next_date_to->format('Y-m-d H:i:s') : null;

                } else {
                    $next_date_from = $next->evaluationFrom ?: $next->registrationFrom;
                    $next_date_to = $next->evaluationTo ?: $next->registrationTo;
                    $next_date_from_string = $next_date_from ? $next_date_from->format('Y-m-d H:i:s') : null;
                    $next_date_to_string = $next_date_to ? $next_date_to->format('Y-m-d H:i:s') : null;
                }
            } else {
                $next_date_from = null;
                $next_date_to = null;
                $next_date_from_string = null;
                $next_date_to_string = null;
            }

            if ($this->isFirstPhase || !$this->previousPhase) {
                $previous = null;
                $previous_date_from = null;
                $previous_date_to = null;
                $previous_date_from_string = '';
                $previous_date_to_string = '';
            } else {
                $previous = $this->previousPhase->evaluationMethodConfiguration ?: $this->previousPhase;

                // Caso da primeira fase de monitoramento
                if($previous->isLastPhase) {
                    $previous_date_from = $previous->publishTimestamp;
                    $previous_date_to = $previous->publishTimestamp;
                } else {
                    $previous_date_from = $previous->evaluationFrom ?: $previous->registrationFrom;
                    $previous_date_to = $previous->evaluationTo ?: $previous->registrationTo;
                }

                $previous_date_from_string = $previous_date_from ? $previous_date_from->format('Y-m-d H:i:s') : null;
                $previous_date_to_string = $previous_date_to ? $previous_date_to->format('Y-m-d H:i:s') : null;

            }

            /**
             * Validação da data inicial
             */
            if ($next && $next_date_from_string) {
                $validations['registrationFrom']["\$value <= new DateTime('$next_date_from_string')"] = $next->isLastPhase ?
                    i::__('A data inicial deve ser anterior a data de publicação da última fase') :
                    i::__('A data inicial deve ser anterior a data de início da próxima fase');
            }
            if ($previous && $previous_date_from_string) {
                $validations['registrationFrom']["\$value >= new DateTime('$previous_date_from_string')"] = $previous->isFirstFase ?
                    i::__('A data inicial deve ser posterior a data de início do período de inscrições') :
                    i::__('A data inicial deve ser posterior a data de início da fase anterior');
            }

            /**
             * Validação da data final
             */
            if ($next && $next_date_to_string) {
                $shouldValidateRegistrationTo = (!$this->isContinuousFlow) || ($this->isContinuousFlow && $this->hasEndDate);
                
                if($shouldValidateRegistrationTo){
                    $validations['registrationTo']["\$value <= new DateTime('$next_date_to_string')"] = $next->isLastPhase ? 
                        i::__('A data final deve ser anterior a data de publicação da última fase') :
                        i::__('A data final deve ser anterior a data de término da próxima fase');
                }
            }
            if ($previous && $previous_date_to_string) {
                $validations['registrationTo']["\$value >= new DateTime('$previous_date_to_string')"] = $previous->isFirstFase ?
                    i::__('A data final deve ser posterior a data de término do período de inscrições') :
                    i::__('A data final deve ser posterior a data de término da fase anterior');
            }

            /**
             * Validação da data de publicação dos resultados
             */
            if ($this->publishTimestamp) {

                if ($this->isLastPhase && $previous_date_to_string) {
                    $validations['publishTimestamp']["\$value >= new DateTime('$previous_date_to_string')"] = i::__('A data de publicação final do resultado deve ser posterior a data de término da fase anterior');
                } else if($date_to_string = $this->registrationTo ? $this->registrationTo->format('Y-m-d H:i:s') : null ) {
                    $validations['publishTimestamp']["\$value >= new DateTime('$date_to_string')"] = i::__('A data de publicação do resultado deve ser posterior a data de término da fase');
                } else if($previous_date_to_string) {
                    $validations['publishTimestamp']["\$value >= new DateTime('$previous_date_to_string')"] = i::__('A data de publicação do resultado deve ser posterior a data de término da fase anterior');

                }
            }
        });

        /**
         * Validação das datas da fase de avaliação em relação às fases anterior e posterior
         */
        $app->hook('entity(EvaluationMethodConfiguration).validations', function(&$validations) {
            if($previous_phase = $this->previousPhase){
                $previous_date_from = ($previous_phase instanceof Opportunity) ? $previous_phase->registrationFrom : $previous_phase->evaluationFrom;
                
                if($this->evaluationFrom < $previous_date_from) {
                    $previous_date_from_string = $previous_date_from->format('Y-m-d H:i:s');
                    $validations['evaluationFrom']["\$value >= new DateTime('$previous_date_from_string')"] = i::__('A data inicial deve ser maior ou igual a data de inicio da fase anterior');
                }

                $previous_date_to = ($previous_phase instanceof Opportunity) ? $previous_phase->registrationTo : $previous_phase->evaluationTo;
                
                // só valida a data final em relação à fase anterior se houver data final na fase anterior e na fase atual
                // isso permite adicionar fases em oportunidades de fluxo contínuo sem data final
                if($previous_date_to && $this->evaluationTo && $this->evaluationTo < $previous_date_to) {
                    $previous_date_to_string = $previous_date_to->format('Y-m-d H:i:s');
                    $validations['evaluationTo']["\$value >= new DateTime('$previous_date_to_string')"] = i::__('A data final deve ser maior ou igual a data de término da fase anterior');
                }
            }

            if (!$this->id) {
                $next_phase = $this->opportunity->lastPhase;
                $error_message = i::__('A data final deve ser menor que a data de final de publicação dos resultados');
            } else {
                $next_phase = self::getNextPhaseForDateValidation($this);
                $error_message = i::__('A data final deve ser menor que a data de término da próxima fase');
            }

            $date_to = self::getPhaseEndUpperBoundForValidation($next_phase);

            if($date_to) {
                $date_to = $date_to->format('Y-m-d H:i:s');
                $validations['evaluationTo']["\$value <= new DateTime('$date_to')"] = $error_message;
            }
        });

        /** Define os termos das fases como igual aos termos da primeira fase */
        $app->hook('entity(Opportunity).set(<<parent|parentId>>)', function ($parent) use($app) {
            /** @var Opportunity $this */
            if ($parent) {
                if(is_numeric($parent)){
                    $parent = $app->repo('Opportunity')->find($parent);
                }
                $this->terms = (array) $parent->terms;
            }
        });

        /**
         * Corrige a propriedade opportunity da fase de avaliação antes da criação.
         * A fase de avaliação é sempre criada para a última fase (opportunity) da oportunidade,
         * e no caso desta já possuir uma fase de avaliação, uma nova fase (opportunity) sem coleta de dados
         * é criada para "abrigar" a fase de avaliaçao.
         */
        $app->hook('entity(EvaluationMethodConfiguration).insert:before', function () {
            // configuração criada já apontando para uma fase é intenção explícita — não redirecionar
            if ($this->opportunity && $this->opportunity->parent !== null) {
                return;
            }

            $phase = null;
            $phases = $this->opportunity->allPhases;

            if($this->opportunity && $this->opportunity->isAppealPhase) {
                return;
            }

            // procura a última fase (opportunity) sem método de avaliação/
            // que não seja a fase de publicação de resultado.
            for($i = count($phases) -1; $i >=0; $i--) {
                $_phase = $phases[$i];
                if(!$_phase->isLastPhase && !$_phase->evaluationMethodConfiguration) {
                    $phase = $_phase;
                    break;
                }
            }

            if(!$phase) {
                // se entrou aqui é pq todas as fases tem método de avaliação,
                // então precisamos criar uma nova fase (opportunity) para abrigar
                // a nova fase de avaliação
                $class = get_class($this->opportunity);

                $first_phase = $this->opportunity;

                $phase = new $class;
                $phase->status = -1;
                $phase->parent = $first_phase;
                $phase->name = $this->name;
                $phase->type = $first_phase->type;
                $phase->isOpportunityPhase = true;
                $phase->isDataCollection = '0';
                $phase->save(true);
            }
            $this->opportunity = $phase;
        });

        
        $app->hook('entity(EvaluationMethodConfiguration).remove:after', function () use($app) {
            /** @var EvaluationMethodConfiguration $this */
            
            /** @var Opportunity */
            $opportunity = $this->opportunity;
            
            /** @var Opportunity */
            $next_phase = $opportunity->nextPhase;
            
            /** @var Opportunity */
            $previous_phase = $opportunity->previousPhase;

            // se a próxima fase for a última fase e a fase atual não for uma fase de coleta de dados, apaga a fase atual
            if ($next_phase->isLastPhase){
                if (!$opportunity->isDataCollection) {
                    if ($opportunity->evaluationMethodConfiguration && $opportunity->evaluationMethodConfiguration->id === $this->id) {
                        $opportunity->evaluationMethodConfiguration = null;
                    }
                    $opportunity->destroy();
                    $previous_phase->fixNextPhaseRegistrationIds();
                }

                return;
            }   

            // se a próxima fase não for uma fase de coleta de dados, nem for a última fase e tiver uma fase de avaliação, 
            // transfere a fase de avaliação para a oportunidade que estava vinculada a fase de avaliação deletada
            if(!$next_phase->isDataCollection  && $next_phase->evaluationMethodConfiguration) {
                $emc = $next_phase->evaluationMethodConfiguration;
                $emc->opportunity = $opportunity;
                $opportunity->evaluationMethodConfiguration = $emc;
                $emc->save(true);
                $opportunity->save(true);

                /** @var Connection */
                $conn = $app->em->getConnection();

                // apaga todas as avaliações das inscrições da oportunidade vinculada
                $conn->executeQuery("
                    DELETE FROM registration_evaluation 
                    WHERE registration_id IN (
                        SELECT id FROM registration 
                        WHERE opportunity_id = {$opportunity->id}
                    )");

                // transfere as avaliações da próxima fase para a fase atual
                
                $conn->executeQuery("
                    WITH regs AS (
                        SELECT r.id AS current_id, prev.value::INTEGER as prev_id 
                        FROM registration r
                            JOIN registration_meta prev ON 
                                prev.key = 'previousPhaseRegistrationId' AND 
                                prev.object_id = r.id
                        WHERE r.opportunity_id = {$next_phase->id}
                    )
                    UPDATE registration_evaluation
                    SET registration_id = regs.prev_id
                    FROM regs
                    WHERE registration_evaluation.registration_id = regs.current_id
                ");

                $next_phase->delete(true);
            }

        });

        /** Adiciona o isFirstPhase ao requestedEntity */
        $app->hook('view.requestedEntity(Opportunity).result', function(&$entity) {
            $entity['isFirstPhase'] = !isset($entity['parent']);
        });

        /** Adiciona o isFirstPhase ao propertiesMetadata  */
        $app->hook('entity(Opportunity).propertiesMetadata', function (&$result) {
            $result['isFirstPhase'] = [
                'label' => i::__('Indica se o objeto é a primeira fase da oportunidade'),
                'isMetadata' => true,
                'isEntityRelation' => false,
                'required' => false,
                'type' => 'boolean',
                'isReadonly' => true,
            ];

            $result['phaseName'] = [
                'label' => i::__('Nome da fase para exibição do usuário, considerando a fase de avaliação conjunta'),
                'isMetadata' => true,
                'isEntityRelation' => false,
                'required' => false,
                'type' => 'string',
                'isReadonly' => true,
            ];
        });

        /** Adiciona o summary ao propertiesMetadata  */
        $app->hook('entity(<<Opportunity|EvaluationMethodConfiguration>>).propertiesMetadata', function (&$result) {
            $result['summary'] = [
                'label' => i::__('Resumo dos status da fase'),
                'isMetadata' => true,
                'isEntityRelation' => false,
                'required' => false,
                'type' => 'object',
                'isReadonly' => true,
            ];
        });

        // hooks específicos para os novos temas
        if ($app->view->version >= 2) {
            // cria a fase de publicaçao de resultado na criação de novas oportunidades
            $app->hook('entity(Opportunity).insert:after', function() use ($app) {
                /** @var Opportunity $this */
                if ($this->parent) {
                    return;
                }

                $class = get_class($this);

                /** @var Opportunity $last_phase */
                $last_phase = new $class;
                $last_phase->status = -1;
                $last_phase->parent = $this;
                $last_phase->name = i::__('Publicação final do resultado');
                $last_phase->type = $this->type;
                $last_phase->isLastPhase = true;
                $last_phase->isOpportunityPhase = true;
                $last_phase->isDataCollection = '0';

                // Em fluxo contínuo com data final, inicializa publishTimestamp com registrationTo da primeira fase
                if ($this->isContinuousFlow && $this->hasEndDate && $this->registrationTo) {
                    $last_phase->publishTimestamp = $this->registrationTo;
                }

                $last_phase->save(true);
            });

            // atualiza as datas da oportunidade auxiliar das fases de avaliação sem coleta de dados
            $app->hook('entity(EvaluationMethodConfiguration).save:finish', function($flush) use ($app) {
                /** @var EvaluationMethodConfiguration $this */
                $opportunity = $this->opportunity;
                if (!$opportunity->isDataCollection && ($opportunity->registrationFrom != $this->evaluationFrom || $opportunity->registrationTo != $this->evaluationTo)) {
                    $opportunity->registrationFrom = $this->evaluationFrom;
                    $opportunity->registrationTo = $this->evaluationTo;
                    $opportunity->save($flush);
                }
            });

            // remove a oportunidade auxiliar da fases de avaliação sem coleta de dados
            $app->hook('entity(EvaluationMethodConfiguration).remove:after', function() use ($app) {
                /** @var EvaluationMethodConfiguration $this */
                $opportunity = $app->repo('Opportunity')->find($this->opportunity->id);

                if ($opportunity && $opportunity->status > -10 && !$opportunity->isDataCollection) {
                    $opportunity->destroy(true);
                }
            });

            // se não for enviado os parâmetros opportunity, previousPhaseRegistrationId ou id, a API de registration só deve retornar inscrições da primeira fase
            $app->hook('ApiQuery(Registration).params', function(&$params) {
                /** @var ApiQuery $this */
                if(!$this->parentQuery && !isset($params['opportunity']) && !isset($params['previousPhaseRegistrationId']) && !isset($params['id'])) {
                    $params['previousPhaseRegistrationId'] = API::NULL();
                }
            });

            // Adiciona os proponentes, as faixas e as categorias para as novas fases de coleta de dados criadas
            $app->hook('entity(Opportunity).insert:after', function() use ($app) {
                /** @var Opportunity $this */
                if ($this->parent && $this->isDataCollection && !$this->isExecutionPhase && !$this->isAppealPhase) {
                    $this->registrationCategories = $this->parent->registrationCategories;
                    $this->registrationProponentTypes = $this->parent->registrationProponentTypes;
                    $this->registrationRanges = $this->parent->registrationRanges;
                    $this->save(true);
                }
            });

            $app->hook('entity(Opportunity).insert:after', function() use ($app) {
                /** @var Opportunity $this */
                if ($this->parent && $this->firstPhase->isContinuousFlow && !$this->isAppealPhase) {
                    $this->isContinuousFlow = true;
                    $this->save(true);
                }
            });

            /**
             * Propaga hasEndDate para todas as fases quando a primeira fase de fluxo contínuo
             * passa a ter data final de inscrições habilitada.
             */
            $app->hook('entity(Opportunity).save:after', function() use ($app) {
                /** @var Opportunity $this */

                static $propagating_has_end_date = false;

                if ($propagating_has_end_date || !$this->isFirstPhase || !$this->isContinuousFlow || !$this->hasEndDate) {
                    return;
                }

                $propagating_has_end_date = true;

                try {
                    $app->disableAccessControl();

                    $resetEvaluationTo = function (EvaluationMethodConfiguration $emc) use ($app) {
                        if (!$this->registrationTo || !$emc->evaluationTo) {
                            return;
                        }

                        if ((int) $emc->evaluationTo->format('Y') >= 2100) {
                            $emc->evaluationTo = $this->registrationTo;
                            $emc->save(true);
                        }
                    };

                    if ($emc = $this->evaluationMethodConfiguration) {
                        $resetEvaluationTo($emc);
                    }

                    foreach ($this->allPhases as $phase) {
                        if ($phase->isAppealPhase) {
                            continue;
                        }

                        $needs_save = false;

                        if ($phase->id !== $this->id) {
                            if (!$phase->hasEndDate) {
                                $phase->hasEndDate = true;
                                $needs_save = true;
                            }

                            if ($phase->continuousFlow !== null) {
                                $phase->setContinuousFlow(null);
                                $needs_save = true;
                            }

                            if ($needs_save) {
                                $phase->save(true);
                            }
                        }

                        if ($emc = $phase->evaluationMethodConfiguration) {
                            $resetEvaluationTo($emc);
                        }
                    }
                } finally {
                    $propagating_has_end_date = false;
                    $app->enableAccessControl();
                }
            });

            // Propaga mudança no publishTimestamp da última fase para fases de avaliação com evaluationTo igual ao valor anterior
            // Apenas se a oportunidade for de fluxo contínuo com data final
            $pendingPublishTimestampChanges = [];

            $app->hook('entity(Opportunity).set(publishTimestamp)', function($new_value) use ($app, &$pendingPublishTimestampChanges) {
                /** @var Opportunity $this */
                if (!$this->id || !$this->isLastPhase) return;
                $firstPhase = $this->firstPhase;
                if (!$firstPhase->isContinuousFlow && !$firstPhase->hasEndDate) return;

                $old_value = $this->publishTimestamp;
                if ($old_value) {
                    $pendingPublishTimestampChanges[$this->id] = [$old_value, $new_value];
                }
            });

            $app->hook('entity(Opportunity).save:after', function() use ($app, &$pendingPublishTimestampChanges) {
                /** @var Opportunity $this */
                if (!isset($pendingPublishTimestampChanges[$this->id])) return;

                [$old_value, $new_value] = $pendingPublishTimestampChanges[$this->id];
                unset($pendingPublishTimestampChanges[$this->id]);

                if (!$new_value) return;

                $firstPhase = $this->firstPhase;

                $app->disableAccessControl();
                foreach ($firstPhase->allPhases as $phase) {
                    /** @var Opportunity $phase */
                    $emc = $phase->evaluationMethodConfiguration ?? null;
                    if ($emc && $emc->evaluationTo == $old_value) {
                        $emc->evaluationTo = $new_value;
                        $emc->save(true);
                    }
                }
                $app->enableAccessControl();
            });

            $app->hook('entity(Registration).insert:after', function() use($app){
                /** @var Registration $this */

                $app->disableAccessControl();

                if ($this->previousPhase) {
                    $this->range = $this->previousPhase->range;
                    $this->proponentType = $this->previousPhase->proponentType;
                    if($this->previousPhase->score) {
                        $this->score = $this->previousPhase->score;
                    }
                    if($this->previousPhase->eligible) {
                        $this->eligible = $this->previousPhase->eligible;
                    }
                    $this->save(true);
                }

                $app->enableAccessControl();
            });

            $app->hook('entity(Registration).save:after', function() use($app){
                /** @var Registration $this */

                $app->disableAccessControl();

                if( $this->nextPhase){
                    $this->nextPhase->range = $this->range;
                    $this->nextPhase->proponentType = $this->proponentType;
                    if($this->score) {
                        $this->nextPhase->score = $this->score;
                    }
                    if($this->eligible) {
                        $this->nextPhase->eligible = $this->eligible;
                    }

                    $this->nextPhase->save(true);
                }
                $app->enableAccessControl();
            });
        }
    }

    function register () {
        $app = App::i();

        // registra o job que faz a sincronização das inscrições em background no servidor
        $app->registerJobType(new Jobs\SyncPhaseRegistrations(Jobs\SyncPhaseRegistrations::SLUG));

        $def__is_opportunity_phase = new Definitions\Metadata('isOpportunityPhase', ['label' => \MapasCulturais\i::__('Is a opportunity phase?')]);
        $def__previous_phase_imported = new Definitions\Metadata('previousPhaseRegistrationsImported', ['label' => \MapasCulturais\i::__('Previous phase registrations imported')]);

        $app->registerMetadata($def__is_opportunity_phase, 'MapasCulturais\Entities\Opportunity');
        $app->registerMetadata($def__previous_phase_imported, 'MapasCulturais\Entities\Opportunity');

        $def__prev = new Definitions\Metadata('previousPhaseRegistrationId', ['label' => \MapasCulturais\i::__('Previous phase registration id')]);
        $def__next = new Definitions\Metadata('nextPhaseRegistrationId', ['label' => \MapasCulturais\i::__('Next phase registration id')]);

        $app->registerMetadata($def__prev, 'MapasCulturais\Entities\Registration');
        $app->registerMetadata($def__next, 'MapasCulturais\Entities\Registration');

        // Last phase metadata
        $this->registerOpportunityMetadata('isLastPhase', [
            'label' => i::__('Indica se a oportunidade é a última fase da oportunidade'),
            'type' => 'boolean',
            'default' => false
        ]);

        $this->registerOpportunityMetadata("isDataCollection", [
            'label'=> "Define se é uma oportunidade de coleta de dados",
            'type'=>'bool',
            'default'=> true,
        ]);

        $this->registerOpportunityMetadata("registrationsOutdated", [
            'label'=> "Indica que as inscrições da fase não estão atualizadas",
            'type' => 'bool',
            'default'=> false,
        ]);

        $this->registerEvauationMethodConfigurationMetadata('statusLabels', [
            'label' => i::__('Label dos status das fases de avaliações'),
            'type' => 'array',
        ]);

        $this->registerOpportunityMetadata('statusLabels', [
            'label' => i::__('Label dos status das fases de avaliações'),
            'type' => 'array',
            'unserialize' => function($value, $entity) use($app) {
                if(!$value) {
                    if(!$entity instanceof Opportunity) {
                        $entity = $app->repo('Opportunity')->find($entity->id);
                    }

                    if($entity->evaluationMethodConfiguration) {
                        return $entity->evaluationMethodConfiguration->defaultStatuses;
                    }

                    return $entity->defaultStatuses;
                }

                return json_decode($value, true);
            }
        ]);
    }


    function importPreviousPhaseRegistrations(Opportunity $previous_phase, Opportunity $target_opportunity, $as_draft = false) {
        $target_opportunity->importPreviousPhaseRegistrations($as_draft);
    }

    static function sendApprovalEmails(Opportunity $opportunity)
    {
        $app = App::i();
        $registrations = $app->repo("Registration")->findBy([
            "opportunity" => $opportunity,
            "status" => Registration::STATUS_APPROVED
        ]);
        foreach ($registrations as $registration) {
            $template = "opportunityphases/selected-communication.html";
            $params = [
                "siteName" => $app->siteName,
                "user" => $registration->owner->name,
                "baseUrl" => $registration->singleUrl,
                "opportunityId" => $opportunity->id,
                "opportunityTitle" => $opportunity->firstPhase->name,
                "registrationNumber" => $registration->number,
                "registrationUrl" => $registration->singleUrl
            ];
            $email_params = [
                "from" => $app->config["mailer.from"],
                "to" => ($registration->owner->emailPrivado ??
                         $registration->owner->emailPublico ??
                         $registration->ownerUser->email),
                "subject" => sprintf(i::__("Aviso sobre a sua inscrição na " .
                                           "oportunidade %s"),
                                           $opportunity->firstPhase->name),
                "body" => $app->renderMustacheTemplate($template, $params)
            ];
            if (!isset($email_params["to"])) {
                return;
            }
            $app->createAndSendMailMessage($email_params);
        }
        return;
    }

    function createPhaseRegistration(Opportunity $opportunity, Registration $registration) {
        $current_phase_registration = new Registration;
    
        $current_phase_registration->owner = $registration->owner->refreshed();
        $current_phase_registration->opportunity = $opportunity->refreshed();
        $current_phase_registration->category = $registration->category;
        $current_phase_registration->range = $registration->range;
        $current_phase_registration->proponentType = $registration->proponentType;
        $current_phase_registration->number = $registration->number;
        $current_phase_registration->previousPhaseRegistrationId = $registration->id;
    
        $current_phase_registration->__skipQueuingPCacheRecreation = true;
        $current_phase_registration->save(true);
    
        $registration->nextPhaseRegistrationId = $current_phase_registration->id;
        $registration->__skipQueuingPCacheRecreation = true;
        $registration->save(true);
    
        return $current_phase_registration;
    }

    function getRegistrationStatusLabels($status) {
        $labels = [
            Registration::STATUS_DRAFT => [i::__('Não enviou inscrição'), i::__('Não enviou inscrição em "{PHASE_NAME}"')],
            Registration::STATUS_SENT => [i::__('Pendente'), i::__('Pendente em "{PHASE_NAME}"')],
            Registration::STATUS_APPROVED => [i::__('Selecionada'), i::__('Selecionada em "{PHASE_NAME}"')],
            Registration::STATUS_NOTAPPROVED => [i::__('Não selecionada'), i::__('Não selecionada em "{PHASE_NAME}"')],
            Registration::STATUS_WAITLIST => [i::__('Suplente'), i::__('Suplente em "{PHASE_NAME}"')],
            Registration::STATUS_PARTIALLY_APPROVED => [i::__('Deferido parcialmente'), i::__('Deferido parcialmente em "{PHASE_NAME}"')],
            Registration::STATUS_INVALID => [i::__('Inválida'), i::__('Inválida em "{PHASE_NAME}"')],
        ];

        return $labels[$status];
    }
}
