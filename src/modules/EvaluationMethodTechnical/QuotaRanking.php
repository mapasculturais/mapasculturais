<?php

namespace EvaluationMethodTechnical;

use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;

/**
 * Classificação final com cotas, gravada em segundo plano.
 *
 * O cálculo de cotas (Quotas) é pesado: carrega todas as inscrições da fase, os campos de cota,
 * os dados de avaliação do desempate e distribui as vagas. Em vez de refazê-lo a cada consulta,
 * o resultado (posição + motivo) é gravado em registration.quota_rank e registration.quota_ranking_data
 * e copiado para as fases seguintes à avaliação técnica, que passam a ordenar por uma coluna simples.
 *
 * Fluxo: algo muda → markDirty() (barato, só marca e agenda) → job RecalculateQuotaRanking
 * → recalculate() (roda o cálculo uma vez e grava em lote).
 */
class QuotaRanking
{
    /**
     * Atraso padrão do job, para que uma rajada de mudanças vire um único cálculo
     */
    const DELAY = '+30 seconds';

    /**
     * Fases já marcadas na requisição atual, para marcar no máximo uma vez por fase
     * @var array<int,bool>
     */
    protected static array $marked = [];

    /**
     * Tamanho do lote de inscrições gravadas por UPDATE
     */
    const BATCH_SIZE = 500;

    /**
     * Máximo de rodadas de cálculo em uma execução do job, quando há mudanças durante o cálculo
     */
    const MAX_ATTEMPTS = 3;

    /**
     * Limpa o controle de fases marcadas na requisição (usado nos testes)
     */
    static function resetMarked(): void
    {
        self::$marked = [];
    }

    /**
     * A fase é uma avaliação técnica com políticas afirmativas (cotas, distribuição geográfica ou bônus)?
     */
    static function isRankingActive(?Opportunity $phase): bool
    {
        if (!$phase) {
            return false;
        }

        $em = $phase->evaluationMethodConfiguration;

        if (!$em || $em->type->id !== 'technical') {
            return false;
        }

        $geo = $em->geoQuotaConfiguration;

        return (bool) ($em->quotaConfiguration || $em->pointReward || ($geo && !empty(((object) $geo)->geoDivision)));
    }

    /**
     * A fase usa avaliação técnica?
     */
    static function isTechnicalPhase(?Opportunity $phase): bool
    {
        $em = $phase ? $phase->evaluationMethodConfiguration : null;

        return $em && $em->type->id === 'technical';
    }

    /**
     * Retorna a fase técnica (com classificação ativa) mais próxima, antes ou igual à fase informada
     */
    static function technicalPhaseFor(Opportunity $phase): ?Opportunity
    {
        $walker = $phase;
        $visited = [];

        while ($walker && !isset($visited[$walker->id])) {
            $visited[$walker->id] = true;

            if (self::isTechnicalPhase($walker)) {
                return self::isRankingActive($walker) ? $walker : null;
            }

            if ($walker->isFirstPhase) {
                return null;
            }

            $walker = $walker->previousPhase;
        }

        return null;
    }

    /**
     * Fases que recebem a classificação da fase técnica: as fases seguintes da linha principal, até a
     * próxima fase técnica (que tem a sua própria classificação), e as fases de recurso da própria fase
     * técnica e de cada fase seguinte. As inscrições do recurso têm o mesmo número da inscrição principal,
     * então a lista do recurso mantém a mesma ordem da classificação.
     *
     * @return Opportunity[]
     */
    static function followingPhases(Opportunity $technical_phase): array
    {
        $result = [];
        $visited = [$technical_phase->id => true];

        $add = function (?Opportunity $phase) use (&$result, &$visited) {
            if ($phase && !isset($visited[$phase->id])) {
                $visited[$phase->id] = true;
                $result[] = $phase;
            }
        };

        // recurso da própria fase técnica
        $add(self::appealPhaseOf($technical_phase));

        $walker = $technical_phase;

        while ($next = \OpportunityPhases\Module::getNextMainPhase($walker)) {
            if (isset($visited[$next->id]) || self::isTechnicalPhase($next)) {
                break;
            }

            $add($next);
            $add(self::appealPhaseOf($next));
            $walker = $next;
        }

        return $result;
    }

    /**
     * Fase de recurso ligada à fase informada, se o módulo de recurso estiver ativo e houver uma
     */
    protected static function appealPhaseOf(Opportunity $phase): ?Opportunity
    {
        try {
            $appeal = $phase->appealPhase;
        } catch (\Throwable $e) {
            return null;
        }

        return $appeal instanceof Opportunity ? $appeal : null;
    }

    /**
     * Estado do cálculo de uma fase técnica.
     *
     * Os horários vêm de duas formas: os campos *_at, como estão no banco (sem fuso), e os campos
     * *_at_iso, em UTC com o "Z" no fim, que o navegador converte para o fuso de quem está olhando.
     */
    static function getState(int $phase_id): ?array
    {
        $conn = App::i()->em->getConnection();

        $state = $conn->fetchAssociative(
            "SELECT phase_id, dirty_at, computing_started_at, computed_at,
                    to_char((dirty_at AT TIME ZONE current_setting('TimeZone')) AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"') AS dirty_at_iso,
                    to_char((computed_at AT TIME ZONE current_setting('TimeZone')) AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"') AS computed_at_iso
               FROM quota_ranking_state WHERE phase_id = :id",
            ['id' => $phase_id]
        );

        return $state ?: null;
    }

    /**
     * A classificação já foi calculada pelo menos uma vez?
     * (uma fase sem inscrições também conta como calculada)
     */
    static function hasRanking(int $phase_id): bool
    {
        $conn = App::i()->em->getConnection();

        return (bool) $conn->fetchOne(
            'SELECT 1 FROM quota_ranking_state WHERE phase_id = :id AND computed_at IS NOT NULL',
            ['id' => $phase_id]
        );
    }

    /**
     * Marca a fase técnica como "precisa recalcular" e agenda o job.
     * Barato: no máximo uma marcação por fase em cada requisição.
     *
     * @param int $technical_phase_id id da fase técnica
     * @param bool $urgent agenda para agora, sem o atraso que agrupa mudanças
     * @param bool $force ignora o controle de "já marcada nesta requisição"
     */
    static function markDirty(int $technical_phase_id, bool $urgent = false, bool $force = false): void
    {
        if (!$force && !empty(self::$marked[$technical_phase_id]) && !$urgent) {
            return;
        }

        self::$marked[$technical_phase_id] = true;

        $app = App::i();
        $conn = $app->em->getConnection();

        $conn->executeStatement(
            "INSERT INTO quota_ranking_state (phase_id, dirty_at) VALUES (:id, clock_timestamp())
             ON CONFLICT (phase_id) DO UPDATE SET dirty_at = clock_timestamp()",
            ['id' => $technical_phase_id]
        );

        self::enqueue($technical_phase_id, $urgent);
    }

    /**
     * Marca a fase técnica correspondente à fase informada, se houver classificação ativa
     */
    static function markDirtyForPhase(Opportunity $phase, bool $urgent = false): bool
    {
        $technical = self::technicalPhaseFor($phase);

        if (!$technical) {
            return false;
        }

        self::markDirty($technical->id, $urgent);

        return true;
    }

    /**
     * Enfileira o job de recálculo. O id do job é fixo por fase, então a fila
     * nunca guarda dois jobs pendentes para a mesma fase.
     */
    protected static function enqueue(int $technical_phase_id, bool $urgent): void
    {
        $app = App::i();

        $data = ['phaseId' => $technical_phase_id];

        $job = $app->enqueueJob(
            JobTypes\RecalculateQuotaRanking::SLUG,
            $data,
            $urgent ? 'now' : self::DELAY
        );

        // pedido urgente com job pendente agendado para depois: antecipa a execução
        if ($urgent && $job && $job->id) {
            $app->em->getConnection()->executeStatement(
                "UPDATE job SET next_execution_timestamp = :now WHERE id = :id AND status = 0 AND next_execution_timestamp > :now",
                ['id' => $job->id, 'now' => date('Y-m-d H:i:s')]
            );
        }
    }

    /**
     * A classificação gravada está desatualizada (algo mudou depois do último cálculo)?
     */
    static function isStale(int $technical_phase_id): bool
    {
        $conn = App::i()->em->getConnection();

        return (bool) $conn->fetchOne(
            "SELECT 1 FROM quota_ranking_state
              WHERE phase_id = :id AND dirty_at IS NOT NULL AND (computed_at IS NULL OR dirty_at > computed_at)",
            ['id' => $technical_phase_id]
        );
    }

    /**
     * Rede de segurança: se a classificação está desatualizada e não há job na fila, agenda um.
     * Cobre mudanças que chegaram enquanto o job anterior terminava.
     */
    static function ensureFresh(int $technical_phase_id): bool
    {
        if (!self::isStale($technical_phase_id)) {
            return false;
        }

        self::enqueue($technical_phase_id, false);

        return true;
    }

    /**
     * Calcula a classificação da fase técnica e grava a posição e o motivo nas inscrições
     * da técnica e das fases seguintes.
     *
     * @return int quantidade de inscrições classificadas
     */
    static function recalculate(int $technical_phase_id): int
    {
        $total = 0;

        // se algo mudar durante o cálculo, refaz (o job em execução não pode se reenfileirar)
        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $total = self::computeOnce($technical_phase_id);

            if (!self::isStale($technical_phase_id)) {
                break;
            }
        }

        return $total;
    }

    /**
     * Uma rodada de cálculo e gravação
     */
    protected static function computeOnce(int $technical_phase_id): int
    {
        $app = App::i();
        $conn = $app->em->getConnection();

        $phase = $app->repo('Opportunity')->find($technical_phase_id);

        if (!$phase || !self::isRankingActive($phase)) {
            return 0;
        }

        $started_at = $conn->fetchOne('SELECT clock_timestamp()');

        $conn->executeStatement(
            "INSERT INTO quota_ranking_state (phase_id, computing_started_at) VALUES (:id, :started)
             ON CONFLICT (phase_id) DO UPDATE SET computing_started_at = :started",
            ['id' => $technical_phase_id, 'started' => $started_at]
        );

        $quotas = Quotas::instance($technical_phase_id);
        $ordered = $quotas->getRegistrationsOrderByScoreConsideringQuotas();

        $rows = self::buildRows($quotas, $ordered, $technical_phase_id);

        $conn->beginTransaction();
        try {
            self::writeRows($technical_phase_id, $rows);

            // inscrições da técnica que ficaram fora da classificação perdem a posição
            $ranked_ids = array_column($rows, 'id');
            self::clearMissing($technical_phase_id, $ranked_ids);

            foreach (self::followingPhases($phase) as $next_phase) {
                self::copyToPhase($technical_phase_id, $next_phase->id);
            }

            $conn->executeStatement(
                "UPDATE quota_ranking_state SET computed_at = computing_started_at, computing_started_at = NULL WHERE phase_id = :id",
                ['id' => $technical_phase_id]
            );

            $conn->commit();
        } catch (\Throwable $e) {
            $conn->rollBack();
            throw $e;
        }

        return count($rows);
    }

    /**
     * Monta as linhas (id, posição, motivo) a partir da ordem calculada
     *
     * @param Quotas $quotas
     * @param object[] $ordered inscrições na ordem final
     * @return array<int,array{id:int,number:string,rank:int,data:string}>
     */
    static function buildRows(Quotas $quotas, array $ordered, int $technical_phase_id): array
    {
        $fields = $quotas->registrationFields;
        $info = $quotas->rankingInfo;

        $rows = [];
        $position = 0;

        foreach ($ordered as $registration) {
            $position++;
            $id = (int) $registration->id;
            $registration_fields = $fields[$id] ?? [];
            $registration_info = $info[$id] ?? [];

            $data = [
                'quotas' => $registration_fields['quotas'] ?? [],
                'usingQuota' => $registration_fields['usingQuota'] ?? null,
                'replacedBy' => $registration_info['replacedBy'] ?? null,
                'appliedForQuota' => $registration_fields['appliedForQuota'] ?? null,
                'tiebreaker' => $registration_fields['tiebreaker'] ?? [],
                'region' => $registration_fields['region'] ?? null,
                'range' => $registration->range ?? null,
                'withinVacancies' => (bool) ($registration_info['withinVacancies'] ?? false),
                'belowCutoff' => (bool) ($registration_info['belowCutoff'] ?? false),
                'technicalPhaseId' => $technical_phase_id,
            ];

            $rows[] = [
                'id' => $id,
                'number' => (string) $registration->number,
                'rank' => $position,
                'data' => json_encode($data, JSON_UNESCAPED_UNICODE),
            ];
        }

        return $rows;
    }

    /**
     * Grava posição e motivo em lote, só onde mudou
     */
    protected static function writeRows(int $phase_id, array $rows): void
    {
        $conn = App::i()->em->getConnection();

        foreach (array_chunk($rows, self::BATCH_SIZE) as $chunk) {
            $values = [];
            $params = ['phase_id' => $phase_id];

            foreach ($chunk as $i => $row) {
                $values[] = "(:id{$i}, :rank{$i}, :data{$i})";
                $params["id{$i}"] = $row['id'];
                $params["rank{$i}"] = $row['rank'];
                $params["data{$i}"] = $row['data'];
            }

            $values_sql = implode(', ', $values);

            $conn->executeStatement(
                "UPDATE registration r
                    SET quota_rank = v.rank::integer, quota_ranking_data = v.data::json
                   FROM (VALUES {$values_sql}) AS v(id, rank, data)
                  WHERE r.id = v.id::integer
                    AND r.opportunity_id = :phase_id
                    AND (r.quota_rank IS DISTINCT FROM v.rank::integer
                         OR r.quota_ranking_data::text IS DISTINCT FROM v.data)",
                $params
            );
        }
    }

    /**
     * Remove a posição das inscrições da fase que não estão mais na classificação
     */
    protected static function clearMissing(int $phase_id, array $ranked_ids): void
    {
        $conn = App::i()->em->getConnection();

        if (!$ranked_ids) {
            $conn->executeStatement(
                "UPDATE registration SET quota_rank = NULL, quota_ranking_data = NULL
                  WHERE opportunity_id = :phase_id AND (quota_rank IS NOT NULL OR quota_ranking_data IS NOT NULL)",
                ['phase_id' => $phase_id]
            );
            return;
        }

        $conn->executeStatement(
            "UPDATE registration SET quota_rank = NULL, quota_ranking_data = NULL
              WHERE opportunity_id = :phase_id
                AND (quota_rank IS NOT NULL OR quota_ranking_data IS NOT NULL)
                AND id NOT IN (SELECT UNNEST(ARRAY[" . implode(',', array_map('intval', $ranked_ids)) . "]))",
            ['phase_id' => $phase_id]
        );
    }

    /**
     * Copia posição e motivo da fase técnica para uma fase seguinte, casando pelo número da inscrição.
     * Inscrições da fase seguinte sem correspondente classificado ficam sem posição.
     */
    static function copyToPhase(int $technical_phase_id, int $target_phase_id): void
    {
        $conn = App::i()->em->getConnection();

        $conn->executeStatement(
            "UPDATE registration r
                SET quota_rank = t.quota_rank, quota_ranking_data = t.quota_ranking_data
               FROM registration t
              WHERE t.opportunity_id = :tech
                AND t.quota_rank IS NOT NULL
                AND r.opportunity_id = :target
                AND r.number = t.number
                AND (r.quota_rank IS DISTINCT FROM t.quota_rank
                     OR r.quota_ranking_data::text IS DISTINCT FROM t.quota_ranking_data::text)",
            ['tech' => $technical_phase_id, 'target' => $target_phase_id]
        );

        $conn->executeStatement(
            "UPDATE registration r
                SET quota_rank = NULL, quota_ranking_data = NULL
              WHERE r.opportunity_id = :target
                AND (r.quota_rank IS NOT NULL OR r.quota_ranking_data IS NOT NULL)
                AND NOT EXISTS (
                    SELECT 1 FROM registration t
                     WHERE t.opportunity_id = :tech AND t.number = r.number AND t.quota_rank IS NOT NULL
                )",
            ['tech' => $technical_phase_id, 'target' => $target_phase_id]
        );
    }

    /**
     * Copia a posição da inscrição da fase anterior para a inscrição informada (fase criada ou
     * inscrição importada depois do cálculo). Não recalcula nada.
     */
    static function copyFromPreviousRegistration(int $registration_id, int $previous_registration_id): void
    {
        $conn = App::i()->em->getConnection();

        $conn->executeStatement(
            "UPDATE registration r
                SET quota_rank = p.quota_rank, quota_ranking_data = p.quota_ranking_data
               FROM registration p
              WHERE r.id = :id AND p.id = :previous AND p.quota_rank IS NOT NULL",
            ['id' => $registration_id, 'previous' => $previous_registration_id]
        );
    }
}
