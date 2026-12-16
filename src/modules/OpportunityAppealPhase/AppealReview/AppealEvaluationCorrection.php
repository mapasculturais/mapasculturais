<?php

namespace OpportunityAppealPhase\AppealReview;

use DateTime;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use InvalidArgumentException;
use MapasCulturais\App;
use MapasCulturais\Entities\EvaluationMethodConfiguration;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\RegistrationEvaluation;
use MapasCulturais\Exceptions\PermissionDenied;
use MapasCulturais\i;
use OpportunityAppealPhase\Entities\RegistrationAppealReview;

class AppealEvaluationCorrection
{
    public function form(Registration $appeal): ?array
    {
        $original = $this->editableOriginal($appeal);
        if (!$original || $appeal->getUserEvaluation()?->status === RegistrationEvaluation::STATUS_SENT) {
            return null;
        }

        $drafts = $this->drafts($appeal->getUserEvaluation());
        $editable_drafts = [];
        $evaluations = [];
        $criteria = $this->criteria($original);
        $slots = $original->getSentEvaluations();
        usort($slots, fn ($left, $right) => $left->id <=> $right->id);

        foreach ($slots as $index => $slot) {
            $grades = (array) $slot->getEvaluationData();
            $label = sprintf(i::__('Avaliação %s'), $index + 1);
            if ($appeal->opportunity->showPreviousPhaseEvaluationDetails && $slot->user->profile?->name) {
                $label .= ' · ' . $slot->user->profile->name;
            }
            $blocked = $this->hasOtherReservation($slot, $drafts[$slot->id] ?? null);
            if (!$blocked && isset($drafts[$slot->id])) {
                $editable_drafts[$slot->id] = $drafts[$slot->id]->correctedValue;
            }
            $evaluations[] = [
                'id' => $slot->id,
                'label' => $label,
                'grades' => (object) array_filter(array_intersect_key($grades, $criteria), 'is_numeric'),
                'blocked' => $blocked,
            ];
        }

        return [
            'registrationId' => $appeal->id,
            'criteria' => array_values($criteria),
            'evaluations' => $evaluations,
            'draft' => (object) $editable_drafts,
            'approvedStatuses' => [Registration::STATUS_APPROVED, Registration::STATUS_PARTIALLY_APPROVED],
        ];
    }

    public function save(Registration $appeal, array $opinion, array $corrections, string $mode): RegistrationEvaluation
    {
        $app = App::i();
        $original = $this->editableOriginal($appeal);
        if (!$original) {
            throw new PermissionDenied($app->user, $appeal, 'evaluate');
        }

        if (!in_array($mode, ['draft', 'evaluated', 'send'], true)) {
            throw new InvalidArgumentException(i::__('Ação de avaliação inválida.'));
        }

        $opinion = array_intersect_key($opinion, ['status' => true, 'obs' => true]);
        if ((isset($opinion['status']) && !is_scalar($opinion['status'])) || (isset($opinion['obs']) && !is_string($opinion['obs']))) {
            throw new InvalidArgumentException(i::__('Informe o status e o parecer do recurso.'));
        }

        if ($mode !== 'draft') {
            $errors = $appeal->evaluationMethod->getValidationErrors($appeal->evaluationMethodConfiguration, $opinion);
            if ($errors) {
                throw new InvalidArgumentException(implode(' ', $errors));
            }
        }

        if ($corrections && !$this->isApproved($opinion['status'] ?? null)) {
            throw new InvalidArgumentException(i::__('Selecione um deferimento para corrigir a pontuação.'));
        }

        $app->em->beginTransaction();
        try {
            $this->lockRegistration($appeal);
            $current = $appeal->getUserEvaluation();
            if ($current?->status === RegistrationEvaluation::STATUS_SENT) {
                if ($mode !== 'send') {
                    throw new PermissionDenied($app->user, $appeal, 'evaluate');
                }

                $app->em->commit();
                return $current;
            }

            $appeal->checkPermission('evaluate');
            $this->lockRegistration($original);
            $slots = [];
            foreach ($original->getSentEvaluations() as $slot) {
                $slots[$slot->id] = $slot;
            }
            $drafts = $this->drafts($current);
            $criteria = $this->criteria($original);

            foreach ($corrections as $id => $changes) {
                if (!isset($slots[$id]) || !is_array($changes) || !$changes) {
                    throw new InvalidArgumentException(i::__('Selecione avaliações enviadas da inscrição de origem.'));
                }
                $current_grades = (array) $slots[$id]->getEvaluationData();
                $this->validateGrades($original->evaluationMethodConfiguration, $changes, $criteria, $current_grades);
                $changes = array_filter($changes, function ($grade, $criterion) use ($current_grades) {
                    return (float) $grade !== (float) $current_grades[$criterion];
                }, ARRAY_FILTER_USE_BOTH);
                if (!$changes) {
                    unset($corrections[$id]);
                    continue;
                }
                if ($this->hasOtherReservation($slots[$id], $drafts[$id] ?? null)) {
                    throw new InvalidArgumentException(i::__('Uma avaliação selecionada já tem uma correção em andamento.'));
                }
                $corrections[$id] = array_map('floatval', $changes);
            }

            $status = $mode === 'draft' ? RegistrationEvaluation::STATUS_DRAFT : RegistrationEvaluation::STATUS_EVALUATED;
            $evaluation = $appeal->saveUserEvaluation($opinion, evaluation_status: $status);
            $app->disableAccessControl();
            try {
                foreach ($corrections as $id => $changes) {
                    $slot = $slots[$id];
                    $review = $drafts[$id] ?? new RegistrationAppealReview();
                    $review->originalEvaluation = $slot;
                    $review->appealEvaluation = $evaluation;
                    $review->registration = $original;
                    $review->appealPhase = $appeal->opportunity;
                    $review->slotOwnerUser = $slot->user;
                    $review->correctorUser = $evaluation->user;
                    $review->status = RegistrationAppealReview::STATUS_APPEAL_DRAFT;
                    $review->correctionType = RegistrationAppealReview::CORRECTION_TYPE_OFFICIAL;
                    $review->correctedValue = (object) $changes;
                    $review->save(true);
                }

                foreach (array_diff_key($drafts, $corrections) as $removed) {
                    $removed->delete(true);
                }
            } finally {
                $app->enableAccessControl();
            }

            if ($mode === 'send') {
                $evaluation->send(true);
            }
            $app->em->commit();
            return $evaluation;
        } catch (\Throwable $error) {
            $app->em->rollback();
            if ($error instanceof UniqueConstraintViolationException) {
                throw new InvalidArgumentException(i::__('Uma avaliação selecionada já tem uma correção em andamento.'), previous: $error);
            }
            throw $error;
        }
    }

    public function reserveOnSend(RegistrationEvaluation $evaluation): void
    {
        $appeal = $evaluation->registration;
        if ($appeal->opportunity->status !== Opportunity::STATUS_APPEAL_PHASE) {
            return;
        }
        $drafts = $this->drafts($evaluation);
        if (!$drafts) {
            return;
        }

        $app = App::i();
        $app->em->beginTransaction();
        $app->disableAccessControl();
        try {
            $original = $drafts[array_key_first($drafts)]->registration;
            $this->lockRegistration($original);
            foreach ($drafts as $review) {
                $slot = $review->originalEvaluation;
                if ($slot->status !== RegistrationEvaluation::STATUS_SENT || $this->hasOtherReservation($slot, $review)) {
                    throw new InvalidArgumentException(i::__('Uma avaliação selecionada não está mais disponível para correção.'));
                }
                $review->status = RegistrationAppealReview::STATUS_DRAFT;
                $review->save(true);
            }
            $app->em->commit();
        } catch (\Throwable $error) {
            $app->em->rollback();
            throw $error;
        } finally {
            $app->enableAccessControl();
        }
    }

    public function resolve(Registration $appeal): void
    {
        $approved = $this->isApproved($appeal->status);
        if (!$approved && !in_array((int) $appeal->status, [Registration::STATUS_INVALID, Registration::STATUS_NOTAPPROVED], true)) {
            return;
        }

        $original = $this->original($appeal);
        if (!$original) {
            return;
        }

        $app = App::i();
        $evaluations = $appeal->getSentEvaluations();
        if (!$this->drafts(...$evaluations)) {
            return;
        }

        $app->em->beginTransaction();
        $app->disableAccessControl();
        try {
            $this->lockRegistration($original);
            $service = new Service();
            $criteria = $this->criteria($original);
            foreach ($this->drafts(...$evaluations) as $review) {
                if ($approved && $this->isApproved($review->appealEvaluation->evaluationData->status ?? null)) {
                    $slot = $review->originalEvaluation;
                    if ($slot->status !== RegistrationEvaluation::STATUS_SENT) {
                        throw new InvalidArgumentException(i::__('A avaliação original precisa estar enviada para aplicar a correção.'));
                    }
                    $this->validateGrades($original->evaluationMethodConfiguration, (array) $review->correctedValue, $criteria, (array) $slot->getEvaluationData());
                    $service->applyAppealProposal($review);
                } else {
                    $review->delete(true);
                }
            }
            $app->em->commit();
        } catch (\Throwable $error) {
            $app->em->rollback();
            throw $error;
        } finally {
            $app->enableAccessControl();
        }
    }

    private function original(Registration $appeal): ?Registration
    {
        $phase = $appeal->opportunity;
        if ($phase->status !== Opportunity::STATUS_APPEAL_PHASE || $phase->parent?->evaluationMethod?->slug !== 'technical') {
            return null;
        }

        return App::i()->repo('Registration')->findOneBy([
            'opportunity' => $phase->parent,
            'owner' => $appeal->owner,
            'number' => $appeal->number,
        ]);
    }

    private function editableOriginal(Registration $appeal): ?Registration
    {
        $user = App::i()->user;
        $phase = $appeal->opportunity;
        $config = $phase->evaluationMethodConfiguration;
        $now = new DateTime();
        if ($user->is('guest') || !$phase->allowAppealScoreCorrection || $appeal->status <= 0 ||
            !isset($appeal->valuers[$user->id]) || !$appeal->canUser('evaluateOnTime', $user) ||
            !($config?->evaluationFrom && $config?->evaluationTo) ||
            $now < $config->evaluationFrom || $now >= $config->evaluationTo) {
            return null;
        }

        return $this->original($appeal);
    }

    private function criteria(Registration $original): array
    {
        $configuration = $original->evaluationMethodConfiguration;
        $criteria = [];
        foreach ($configuration->criteria ?: [] as $criterion) {
            $criteria[$criterion->id] = [
                'id' => $criterion->id,
                'title' => $criterion->title,
                'min' => (float) $criterion->min,
                'max' => (float) $criterion->max,
                'weight' => (float) $criterion->weight,
                'scoreOptions' => $configuration->scoreMode === 'fixed' ? ($criterion->scoreOptions ?? []) : null,
            ];
        }
        return $criteria;
    }

    private function validateGrades(EvaluationMethodConfiguration $configuration, array $grades, array $criteria, array $current_grades): void
    {
        foreach ($grades as $id => $grade) {
            $criterion = $criteria[$id] ?? null;
            if (!$criterion || !is_numeric($current_grades[$id] ?? null) || !is_numeric($grade) ||
                !is_finite((float) $grade) || $grade < $criterion['min'] || $grade > $criterion['max']) {
                throw new InvalidArgumentException(i::__('Informe notas dentro dos limites dos critérios da avaliação.'));
            }
        }

        $errors = $configuration->evaluationMethod->getFixedScoreValidationErrors($configuration, $grades, require_all: false);
        if ($errors) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }
    }

    private function drafts(?RegistrationEvaluation ...$evaluations): array
    {
        $drafts = [];
        $evaluations = array_filter($evaluations);
        if ($evaluations) {
            $reviews = App::i()->repo(RegistrationAppealReview::class)->findBy([
                'appealEvaluation' => array_values($evaluations),
                'status' => [RegistrationAppealReview::STATUS_DRAFT, RegistrationAppealReview::STATUS_APPEAL_DRAFT],
            ]);
            foreach ($reviews as $review) {
                $drafts[$review->originalEvaluation->id] = $review;
            }
        }
        return $drafts;
    }

    private function hasOtherReservation(RegistrationEvaluation $slot, ?RegistrationAppealReview $draft): bool
    {
        $active = App::i()->repo(RegistrationAppealReview::class)->findOneBy([
            'originalEvaluation' => $slot,
            'status' => RegistrationAppealReview::getActiveStatuses(),
        ]);
        return $active && $active->id !== $draft?->id;
    }

    private function lockRegistration(Registration $registration): void
    {
        App::i()->em->getConnection()->fetchOne('SELECT id FROM registration WHERE id = ? FOR UPDATE', [$registration->id]);
    }

    private function isApproved(mixed $status): bool
    {
        return (is_int($status) || is_string($status)) && in_array((string) $status, [
            (string) Registration::STATUS_APPROVED,
            (string) Registration::STATUS_PARTIALLY_APPROVED,
        ], true);
    }
}
