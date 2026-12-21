<?php
namespace EvaluationMethodTechnical\JobTypes;

use EvaluationMethodTechnical\QuotaRanking;
use MapasCulturais\Definitions\JobType;
use MapasCulturais\Entities\Job;

/**
 * Recalcula em segundo plano a classificação final com cotas de uma fase técnica
 * e grava a posição e o motivo nas inscrições da técnica e das fases seguintes.
 */
class RecalculateQuotaRanking extends JobType
{
    const SLUG = 'RecalculateQuotaRanking';

    protected function _generateId(array $data, string $start_string, string $interval_string, int $iterations)
    {
        // id fixo por fase: a fila nunca guarda dois jobs pendentes para a mesma fase
        return "RecalculateQuotaRanking:{$data['phaseId']}";
    }

    protected function _execute(Job $job)
    {
        $phase_id = (int) $job->phaseId;

        if (!$phase_id) {
            return true;
        }

        QuotaRanking::recalculate($phase_id);

        return true;
    }
}
