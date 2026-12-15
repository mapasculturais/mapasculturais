<?php

namespace ExecutionTerm\Jobs;

use DateTime;
use ExecutionTerm\Term;
use ExecutionTerm\TermNotifier;
use MapasCulturais\App;
use MapasCulturais\Definitions\JobType;
use MapasCulturais\Entities\Job;

/**
 * Job diário de lembrete de vencimento do prazo de envio do termo de
 * execução (T6 do épico #149 — RF-A36).
 *
 * Precedente: Seals\Jobs\NotifySealExpirations (SLUG + _generateId
 * constante idempotente, batches com flag de idempotência, agendamento
 * diário recorrente no _init do módulo).
 *
 * NOTA (autoloader de módulos, App.php:741-747): o nome da classe NÃO pode
 * repetir o namespace do módulo (o autoloader faz str_replace do namespace
 * pelo diretório em TODAS as ocorrências), por isso "TermReminder" e não
 * "ExecutionTermReminder" — o SLUG do job permanece 'ExecutionTermReminder'.
 *
 * Recorte por inscrição: selecionada (status 10) na fase final com a
 * exigência ativa, SEM arquivo no grupo executionTerm, SEM dispensa
 * (executionTermExempt) e com o prazo vigente (individual
 * executionTermDeadline ?? global executionTermWindowClose) caindo entre
 * agora e daqui a `executionTermReminderDaysBefore` dias (default 3).
 *
 * Idempotência: o metadado privado `executionTermReminderSent` guarda O
 * PRAZO VIGENTE para o qual o lembrete já foi enviado (não um booleano) —
 * uma prorrogação posterior muda o prazo vigente e volta a habilitar o
 * lembrete do novo prazo, sem reset de flag.
 */
class TermReminder extends JobType
{
    const SLUG = 'ExecutionTermReminder';

    /** @var int Número de inscrições processadas por batch. */
    const BATCH_SIZE = 100;

    /** @var int Iterações para execução diária por 100 anos. */
    const DAILY_ITERATIONS = 36500;

    /** @var int Antecedência padrão do lembrete, em dias. */
    const DEFAULT_DAYS_BEFORE = 3;

    protected function _generateId(array $data, string $start_string, string $interval_string, int $iterations)
    {
        return self::SLUG;
    }

    protected function _execute(Job $job)
    {
        $app = App::i();

        $app->disableAccessControl();
        try {
            $this->sendReminders();
        } catch (\Exception $e) {
            $app->log->error("ExecutionTermReminder error: " . $e->getMessage());
            $app->log->error($e->getTraceAsString());
        } finally {
            $app->enableAccessControl();
        }

        return true;
    }

    /**
     * Varre as fases finais com a exigência ativa e processa as inscrições
     * selecionadas em batches (sem N+1 nas leituras de metadados/arquivos).
     */
    protected function sendReminders(): void
    {
        $app = App::i();

        $now = new DateTime();
        $limit = (new DateTime())->modify('+' . $this->daysBefore() . ' days');

        // Fases finais com a exigência ativa + fechamento global da janela
        $opportunities = $app->conn->fetchAllAssociative("
            SELECT req.object_id AS id, close.value AS window_close
            FROM opportunity_meta req
            JOIN opportunity_meta last ON last.object_id = req.object_id AND last.key = 'isLastPhase' AND last.value = '1'
            LEFT JOIN opportunity_meta close ON close.object_id = req.object_id AND close.key = 'executionTermWindowClose'
            WHERE req.key = 'executionTermRequired' AND req.value = '1'
        ");

        foreach ($opportunities as $opportunity) {
            $offset = 0;
            do {
                $ids = $app->conn->fetchFirstColumn(
                    'SELECT id FROM registration WHERE opportunity_id = :opportunity AND status = 10 ORDER BY id ASC
                     LIMIT ' . (int) self::BATCH_SIZE . ' OFFSET ' . (int) $offset,
                    ['opportunity' => (int) $opportunity['id']]
                );

                if ($ids) {
                    $this->processBatch(array_map('intval', $ids), $opportunity['window_close'] ?: null, $now, $limit);
                }

                $offset += self::BATCH_SIZE;
            } while (count($ids) === self::BATCH_SIZE);
        }
    }

    /**
     * @param int[] $ids ids das inscrições selecionadas do batch
     */
    protected function processBatch(array $ids, ?string $global_close, DateTime $now, DateTime $limit): void
    {
        $app = App::i();

        // Metadados do termo em lote: dispensa, prazo individual e flag de
        // idempotência do lembrete.
        $meta_rows = $app->em->createQuery("
                SELECT IDENTITY(m.owner) AS owner_id, m.key AS meta_key, m.value
                FROM MapasCulturais\Entities\RegistrationMeta m
                WHERE m.key IN ('executionTermExempt', 'executionTermDeadline', 'executionTermReminderSent')
                AND m.owner IN (:ids)")
            ->setParameter('ids', $ids)
            ->getArrayResult();

        $exempt = [];
        $individual_deadlines = [];
        $reminded = [];
        foreach ($meta_rows as $row) {
            $owner_id = (int) $row['owner_id'];
            if ($row['meta_key'] === 'executionTermExempt') {
                if ($row['value'] === '1') {
                    $exempt[$owner_id] = true;
                }
            } elseif ($row['meta_key'] === 'executionTermDeadline') {
                if ($row['value']) {
                    $individual_deadlines[$owner_id] = $row['value'];
                }
            } elseif ($row['value']) {
                $reminded[$owner_id] = $row['value'];
            }
        }

        // Com termo enviado (grupo único executionTerm)
        $with_file = $app->em->createQuery('
                SELECT DISTINCT IDENTITY(f.owner) AS owner_id
                FROM MapasCulturais\Entities\RegistrationFile f
                WHERE f.group = :group AND f.owner IN (:ids)')
            ->setParameter('group', Term::GROUP)
            ->setParameter('ids', $ids)
            ->getSingleColumnResult();

        $with_file = array_flip(array_map('intval', $with_file));

        foreach ($ids as $id) {
            if (isset($exempt[$id]) || isset($with_file[$id])) {
                continue;
            }

            // Prazo vigente: o individual prevalece sobre o global da fase
            // (mesma regra de Term::deadline()).
            $deadline_string = $individual_deadlines[$id] ?? $global_close;
            if (!$deadline_string) {
                continue;
            }

            $deadline = new DateTime($deadline_string);

            // Só lembra quem está na janela de lembrete: prazo ainda não
            // vencido e a até `daysBefore` dias de vencer.
            if ($deadline < $now || $deadline > $limit) {
                continue;
            }

            // Idempotência: já lembrada para ESTE prazo vigente.
            if (($reminded[$id] ?? null) === $deadline_string) {
                continue;
            }

            $registration = $app->repo('Registration')->find($id);
            if (!$registration) {
                continue;
            }

            // Falha de uma inscrição não aborta o lote (fire-and-forget).
            try {
                TermNotifier::notifyReminder($registration);

                $registration->executionTermReminderSent = $deadline;
                $registration->saveMetadata(true);
            } catch (\Throwable $e) {
                $app->log->warning("ExecutionTermReminder: falha ao notificar a inscrição {$id}: {$e->getMessage()}");
            }
        }

        $app->em->clear();
    }

    /**
     * Antecedência do lembrete em dias, configurável pela chave
     * `executionTermReminderDaysBefore` do módulo (env
     * EXECUTION_TERM_REMINDER_DAYS_BEFORE, default 3).
     */
    protected function daysBefore(): int
    {
        $module = App::i()->modules['ExecutionTerm'] ?? null;
        if ($module instanceof \ExecutionTerm\Module) {
            return (int) ($module->config['executionTermReminderDaysBefore'] ?? self::DEFAULT_DAYS_BEFORE);
        }

        return self::DEFAULT_DAYS_BEFORE;
    }
}
