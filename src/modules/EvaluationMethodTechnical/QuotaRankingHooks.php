<?php

namespace EvaluationMethodTechnical;

use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\i;

/**
 * Gatilhos que marcam a classificação com cotas como "precisa recalcular" (QuotaRanking::markDirty)
 * e rotas de apoio ao gestor (status e "recalcular agora").
 *
 * Só marca quando algo que entra na conta de cotas mudou: nota, campos de cota/região/desempate,
 * faixa, tipo de proponente, indicador de cota, entrada/saída da lista e configurações.
 * Mudança de status entre enviada/selecionada/suplente/etc. NÃO marca.
 */
class QuotaRankingHooks
{
    /**
     * Fases técnicas a marcar quando a entidade terminar de ser salva, por spl_object_id da entidade
     * @var array<int,int[]>
     */
    protected static array $pending = [];

    /**
     * Cache por requisição: id da primeira fase => fases técnicas com classificação ativa
     * @var array<int,int[]>
     */
    protected static array $technicalPhasesCache = [];

    /**
     * Cache por requisição: id da fase técnica => campos que entram na conta de cotas
     * @var array<int,string[]>
     */
    protected static array $fieldsCache = [];

    /**
     * Metadados da inscrição já vistos (chave => valor novo) por objeto. O objeto guarda a lista de
     * metadados alterados desde a criação sem limpá-la ao salvar; sem isso, mudar um campo qualquer
     * reapresentaria os metadados antigos como se tivessem acabado de mudar.
     *
     * @var \WeakMap<object,array>|null
     */
    protected static ?\WeakMap $seenMetadata = null;

    protected static function seenMetadata(): \WeakMap
    {
        return self::$seenMetadata ??= new \WeakMap();
    }

    /**
     * Registra os metadados alterados da inscrição como já vistos
     */
    static function rememberChangedMetadata(Registration $registration): void
    {
        $seen = [];
        foreach ($registration->getChangedMetadata() as $key => $entry) {
            $seen[$key] = $entry['newValue'] ?? null;
        }

        self::seenMetadata()[$registration] = $seen;
    }

    /**
     * Metadados da inscrição que realmente mudaram desde a última vez que foram vistos
     *
     * @return string[]
     */
    static function newlyChangedMetadata(Registration $registration): array
    {
        $seen = self::seenMetadata()[$registration] ?? [];
        $result = [];

        foreach ($registration->getChangedMetadata() as $key => $entry) {
            $old = $entry['oldValue'] ?? null;
            $new = $entry['newValue'] ?? null;

            // mudou de fato (e não só reaparece uma mudança antiga)
            if (!self::valueChanged('meta', $old, $new)) {
                continue;
            }

            if (array_key_exists($key, $seen) && !self::valueChanged('meta', $seen[$key], $new)) {
                continue;
            }

            $result[] = $key;
        }

        return $result;
    }

    static function resetCaches(): void
    {
        self::$seenMetadata = null;
        self::$pending = [];
        self::$technicalPhasesCache = [];
        self::$fieldsCache = [];
    }

    /**
     * Ids das fases técnicas com classificação ativa do edital da fase informada
     *
     * @return int[]
     */
    static function technicalPhaseIds(Opportunity $phase): array
    {
        $first_phase = $phase->firstPhase ?: $phase;
        $base_id = (int) $first_phase->id;

        if (!isset(self::$technicalPhasesCache[$base_id])) {
            $conn = App::i()->em->getConnection();
            $app = App::i();

            $ids = $conn->fetchFirstColumn(
                "SELECT o.id FROM opportunity o
                   JOIN evaluation_method_configuration emc ON emc.opportunity_id = o.id
                  WHERE emc.type = 'technical' AND (o.id = :base OR o.parent_id = :base)",
                ['base' => $base_id]
            );

            $result = [];
            foreach ($ids as $id) {
                $technical = $app->repo('Opportunity')->find($id);
                if (QuotaRanking::isRankingActive($technical)) {
                    $result[] = (int) $id;
                }
            }

            self::$technicalPhasesCache[$base_id] = $result;
        }

        return self::$technicalPhasesCache[$base_id];
    }

    /**
     * Campos da inscrição que entram na conta de cotas da fase técnica
     *
     * @return string[]
     */
    protected static function quotaFields(int $technical_phase_id): array
    {
        if (!isset(self::$fieldsCache[$technical_phase_id])) {
            $quotas = Quotas::instance($technical_phase_id);
            self::$fieldsCache[$technical_phase_id] = array_values(array_unique(array_merge(
                $quotas->fields,
                ['appliedForQuota']
            )));
        }

        return self::$fieldsCache[$technical_phase_id];
    }

    /**
     * A nota ou o indicador de cota da inscrição mudou de um jeito que altera a classificação?
     * Chamado pelo hook de consolidação do resultado.
     */
    static function onResultConsolidated(Registration $registration, mixed $old_score, mixed $old_eligible, mixed $new_score, mixed $new_eligible): void
    {
        $phase = $registration->opportunity;

        if (!QuotaRanking::isRankingActive($phase)) {
            return;
        }

        $score_changed = is_null($old_score) !== is_null($new_score)
            || (!is_null($old_score) && abs((float) $old_score - (float) $new_score) > 1e-9);
        $eligible_changed = (bool) $old_eligible !== (bool) $new_eligible;

        if ($score_changed || $eligible_changed || self::tiebreakerUsesEvaluationData($phase)) {
            QuotaRanking::markDirty((int) $phase->id);
        }
    }

    /**
     * O desempate usa notas de critérios/seções da avaliação (a nota final pode não mudar, mas o desempate sim)?
     */
    static function tiebreakerUsesEvaluationData(Opportunity $technical_phase): bool
    {
        $config = $technical_phase->evaluationMethodConfiguration->tiebreakerCriteriaConfiguration ?? null;

        foreach ((array) $config as $tiebreaker) {
            $type = is_object($tiebreaker) ? ($tiebreaker->criterionType ?? null) : ($tiebreaker['criterionType'] ?? null);
            if (in_array($type, ['criterion', 'sectionCriteria'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Fases técnicas afetadas pela mudança de uma inscrição (vazio se nada que entra na conta mudou)
     *
     * @return int[]
     */
    static function registrationTargets(Registration $registration): array
    {
        $phase = $registration->opportunity;

        if (!$phase) {
            return [];
        }

        $technical_ids = self::technicalPhaseIds($phase);

        if (!$technical_ids) {
            return [];
        }

        $is_first_phase = (bool) $phase->isFirstPhase;
        $is_technical_phase = in_array((int) $phase->id, $technical_ids, true);

        // só inscrições da primeira fase (campos de cota) e da própria fase técnica entram na conta
        if (!$is_first_phase && !$is_technical_phase) {
            return [];
        }

        if ($registration->isNew()) {
            // inscrição nova na fase técnica entra na classificação; na primeira fase ainda não tem correspondente na técnica
            return $is_technical_phase ? [(int) $phase->id] : [];
        }

        $registration->computeChangeSets();
        $changes = $registration->_changes ?? [];
        $changed_meta = self::newlyChangedMetadata($registration);

        $relevant = false;

        foreach (['range', 'proponentType', 'eligible', 'agentsData'] as $column) {
            // o Doctrine acusa mudança por ordem de chaves ou null x vazio: só vale se o valor realmente mudou
            if (isset($changes[$column]) && self::valueChanged($column, $changes[$column][0] ?? null, $changes[$column][1] ?? null)) {
                $relevant = true;
                break;
            }
        }

        // entra ou sai da lista (lixeira/arquivada ↔ demais); mudar entre os demais status não afeta
        if (!$relevant && isset($changes['status'])) {
            [$old, $new] = $changes['status'];
            $relevant = self::statusChangesListMembership($old, $new);
        }

        if (!$relevant && $changed_meta) {
            $targets = [];
            foreach ($technical_ids as $technical_id) {
                if ($is_technical_phase && $technical_id !== (int) $phase->id) {
                    continue;
                }
                if (array_intersect($changed_meta, self::quotaFields($technical_id))) {
                    $targets[] = $technical_id;
                }
            }
            return $targets;
        }

        if (!$relevant) {
            return [];
        }

        return $is_technical_phase ? [(int) $phase->id] : $technical_ids;
    }

    /**
     * O resultado de uma fase foi publicado: garante que a classificação esteja em dia.
     * Só agenda um cálculo urgente se a classificação está desatualizada ou nunca foi calculada.
     */
    static function onResultsPublished(Opportunity $phase): bool
    {
        $technical = QuotaRanking::technicalPhaseFor($phase);

        if (!$technical) {
            return false;
        }

        $technical_id = (int) $technical->id;

        if (!QuotaRanking::isStale($technical_id) && QuotaRanking::hasRanking($technical_id)) {
            return false;
        }

        QuotaRanking::markDirty($technical_id, true);

        return true;
    }

    /**
     * A mudança na primeira fase altera a configuração que entra na conta de cotas
     * (vagas, faixas, considerar cotistas na lista geral, pergunta de cotas)?
     *
     * @param array $changes mudanças das colunas (Doctrine)
     * @param string[] $changed_meta chaves dos metadados alterados
     */
    static function opportunityConfigurationChanged(array $changes, array $changed_meta): bool
    {
        $relevant_meta = ['vacancies', 'considerQuotasInGeneralList', 'enableQuotasQuestion'];

        if (isset($changes['registrationRanges']) && self::valueChanged('registrationRanges', $changes['registrationRanges'][0] ?? null, $changes['registrationRanges'][1] ?? null)) {
            return true;
        }

        return (bool) array_intersect($changed_meta, $relevant_meta);
    }

    /**
     * A mudança de status faz a inscrição entrar ou sair da lista de classificação?
     * Só quem tem status negativo (lixeira, arquivada) fica fora; entre os demais status nada muda.
     */
    static function statusChangesListMembership(mixed $old, mixed $new): bool
    {
        return ((int) $old < 0) !== ((int) $new < 0);
    }

    /**
     * O valor de uma coluna mudou de verdade? Ignora diferença de ordem de chaves em JSON,
     * null x vazio e booleano null x false.
     */
    static function valueChanged(string $column, mixed $old, mixed $new): bool
    {
        if ($column === 'eligible') {
            return (bool) $old !== (bool) $new;
        }

        return self::normalizeValue($old) !== self::normalizeValue($new);
    }

    protected static function normalizeValue(mixed $value): mixed
    {
        if ($value === '' || $value === null) {
            return null;
        }

        if (is_array($value) || is_object($value)) {
            $value = json_decode(json_encode($value), true);

            $sort = function (&$item) use (&$sort) {
                if (is_array($item)) {
                    ksort($item);
                    array_walk($item, $sort);
                }
            };
            $sort($value);

            return json_encode($value);
        }

        return (string) $value;
    }

    /**
     * Fases técnicas afetadas pela mudança de configuração do edital (primeira fase)
     *
     * @return int[]
     */
    static function opportunityTargets(Opportunity $opportunity): array
    {
        if ($opportunity->isNew() || !$opportunity->isFirstPhase) {
            return [];
        }

        $technical_ids = self::technicalPhaseIds($opportunity);

        if (!$technical_ids) {
            return [];
        }

        $opportunity->computeChangeSets();
        $changes = $opportunity->_changes ?? [];
        $changed_meta = array_keys($opportunity->getChangedMetadata());

        return self::opportunityConfigurationChanged($changes, $changed_meta) ? $technical_ids : [];
    }

    /**
     * O usuário pode ver o motivo da posição (quotaRankingData) das inscrições da fase?
     * Só quem controla ou avalia a fase. O motivo traz dado sensível (raça, PcD, região, notas por critério).
     *
     * @param mixed $opportunity_param valor do parâmetro `opportunity` da consulta (ex.: "EQ(123)")
     */
    static function canViewRankingData(mixed $opportunity_param): bool
    {
        $app = App::i();

        if ($app->user->is('guest')) {
            return false;
        }

        if ($app->user->is('admin')) {
            return true;
        }

        if (!is_string($opportunity_param) || !preg_match('#^EQ\((\d+)\)$#', trim($opportunity_param), $matches)) {
            return false;
        }

        $phase = $app->repo('Opportunity')->find((int) $matches[1]);

        return $phase && ($phase->canUser('@control') || $phase->canUser('viewEvaluations'));
    }

    /**
     * A configuração da avaliação técnica foi salva (cotas, desempate, nota de corte, região, bônus):
     * marca a classificação como desatualizada se a fase tem classificação ativa.
     */
    static function onTechnicalConfigurationSaved(\MapasCulturais\Entities\EvaluationMethodConfiguration $emc): bool
    {
        if (!$emc->type || $emc->type->id !== 'technical' || !$emc->opportunity) {
            return false;
        }

        // a configuração pode ter acabado de ativar (ou desativar) a classificação
        self::$technicalPhasesCache = [];

        if (!QuotaRanking::isRankingActive($emc->opportunity)) {
            return false;
        }

        QuotaRanking::markDirty((int) $emc->opportunity->id);

        return true;
    }

    /**
     * Remove o motivo da posição (quotaRankingData) das linhas do resultado quando o usuário
     * não controla nem avalia a fase. A posição (quotaRank) continua, porque ela é pública.
     */
    static function filterRankingData(mixed &$result, mixed $opportunity_param): void
    {
        if (!is_array($result) || !$result || !is_array($result[0]) || !array_key_exists('quotaRankingData', $result[0])) {
            return;
        }

        if (self::canViewRankingData($opportunity_param)) {
            return;
        }

        foreach ($result as &$row) {
            unset($row['quotaRankingData']);
        }
        unset($row);
    }

    static function markAll(array $technical_phase_ids, bool $urgent = false): void
    {
        foreach (array_unique($technical_phase_ids) as $id) {
            QuotaRanking::markDirty((int) $id, $urgent);
        }
    }

    /**
     * Registra os hooks
     */
    static function register(): void
    {
        $app = App::i();

        // privacidade: o motivo da posição só vai para quem controla ou avalia a fase
        $app->hook('ApiQuery(registration).findResult', function (&$result) {
            /** @var ApiQuery $this */
            QuotaRankingHooks::filterRankingData($result, $this->apiParams['opportunity'] ?? null);
        });

        // inscrição: guarda as fases afetadas antes de salvar e marca depois que terminou de salvar
        $app->hook('entity(Registration).save:before', function () {
            /** @var Registration $this */
            $targets = QuotaRankingHooks::registrationTargets($this);
            if ($targets) {
                QuotaRankingHooks::$pending[spl_object_id($this)] = $targets;
            }
        });

        $app->hook('entity(Registration).save:finish', function () {
            /** @var Registration $this */
            QuotaRankingHooks::rememberChangedMetadata($this);

            $id = spl_object_id($this);
            if (isset(QuotaRankingHooks::$pending[$id])) {
                $targets = QuotaRankingHooks::$pending[$id];
                unset(QuotaRankingHooks::$pending[$id]);
                QuotaRankingHooks::markAll($targets);
            }
        });

        // inscrição removida: sai da classificação
        $app->hook('entity(Registration).remove:after', function () {
            /** @var Registration $this */
            if ($this->opportunity) {
                $technical_ids = QuotaRankingHooks::technicalPhaseIds($this->opportunity);
                if ($technical_ids && ($this->opportunity->isFirstPhase || in_array((int) $this->opportunity->id, $technical_ids, true))) {
                    QuotaRankingHooks::markAll(in_array((int) $this->opportunity->id, $technical_ids, true) ? [(int) $this->opportunity->id] : $technical_ids);
                }
            }
        });

        // inscrição criada em fase posterior à técnica: copia a posição da fase anterior, sem recalcular
        $app->hook('entity(Registration).insert:after', function () {
            /** @var Registration $this */
            $phase = $this->opportunity;
            $previous = $this->previousPhase;

            if (!$phase || !$previous || QuotaRanking::isTechnicalPhase($phase)) {
                return;
            }

            if (QuotaRanking::technicalPhaseFor($phase)) {
                // o id pode não existir ainda se o insert for adiado; neste caso o próximo recálculo copia
                if ($this->id && $previous->id) {
                    QuotaRanking::copyFromPreviousRegistration((int) $this->id, (int) $previous->id);
                }
            }
        });

        // configuração da avaliação técnica (cotas, desempate, nota de corte, região, bônus)
        $app->hook('entity(EvaluationMethodConfiguration).save:finish', function () {
            /** @var \MapasCulturais\Entities\EvaluationMethodConfiguration $this */
            QuotaRankingHooks::onTechnicalConfigurationSaved($this);
        });

        // configuração do edital (vagas, faixas, considerar cotistas na lista geral)
        $app->hook('entity(Opportunity).save:before', function () {
            /** @var Opportunity $this */
            $targets = QuotaRankingHooks::opportunityTargets($this);
            if ($targets) {
                QuotaRankingHooks::$pending[spl_object_id($this)] = $targets;
            }
        });

        $app->hook('entity(Opportunity).save:finish', function () {
            /** @var Opportunity $this */
            $id = spl_object_id($this);
            if (isset(QuotaRankingHooks::$pending[$id])) {
                $targets = QuotaRankingHooks::$pending[$id];
                unset(QuotaRankingHooks::$pending[$id]);
                QuotaRankingHooks::markAll($targets);
            }
        });

        // publicação do resultado: garante que a classificação esteja em dia e antecipa o cálculo se não estiver
        $app->hook('entity(Opportunity).publishRegistrations:after', function () {
            /** @var Opportunity $this */
            QuotaRankingHooks::onResultsPublished($this);
        });

        // estado da classificação para a tela do gestor. Se estiver desatualizada ou nunca calculada, agenda o cálculo.
        $app->hook('GET(opportunity.quotaRankingStatus)', function () {
            /** @var \MapasCulturais\Controllers\Opportunity $this */
            $this->requireAuthentication();

            $opportunity = $this->requestedEntity;

            if (!$opportunity) {
                $this->errorJson(i::__('Oportunidade não encontrada'), 404);
                return;
            }

            $opportunity->checkPermission('@control');

            $technical = QuotaRanking::technicalPhaseFor($opportunity);

            if (!$technical) {
                $this->json(['active' => false]);
                return;
            }

            $technical_id = (int) $technical->id;

            if (!QuotaRanking::getState($technical_id)) {
                // nunca calculada: agenda o primeiro cálculo
                QuotaRanking::markDirty($technical_id, true);
            } else {
                QuotaRanking::ensureFresh($technical_id);
            }

            $has_ranking = QuotaRanking::hasRanking($technical_id);
            $state = QuotaRanking::getState($technical_id) ?: [];

            $this->json([
                'active' => true,
                'technicalPhaseId' => $technical_id,
                'hasRanking' => $has_ranking,
                'stale' => QuotaRanking::isStale($technical_id),
                'computing' => !empty($state['computing_started_at']),
                'computedAt' => $state['computed_at_iso'] ?? null,
                'dirtyAt' => $state['dirty_at_iso'] ?? null,
            ]);
        });

        // botão "recalcular agora"
        $app->hook('POST(opportunity.recalculateQuotaRanking)', function () {
            /** @var \MapasCulturais\Controllers\Opportunity $this */
            $this->requireAuthentication();

            $opportunity = $this->requestedEntity;

            if (!$opportunity) {
                $this->errorJson(i::__('Oportunidade não encontrada'), 404);
                return;
            }

            $opportunity->checkPermission('@control');

            $technical = QuotaRanking::technicalPhaseFor($opportunity);

            if (!$technical) {
                $this->errorJson(i::__('A oportunidade não tem classificação com cotas'), 400);
                return;
            }

            QuotaRanking::markDirty((int) $technical->id, true, true);

            $this->json(['technicalPhaseId' => (int) $technical->id, 'queued' => true]);
        });
    }
}
