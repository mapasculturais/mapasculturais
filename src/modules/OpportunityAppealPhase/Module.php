<?php

namespace OpportunityAppealPhase;

use MapasCulturais\App;
use MapasCulturais\Controllers;
use MapasCulturais\Entities\EvaluationMethodConfiguration;
use MapasCulturais\Entities\Notification;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\RegistrationEvaluation;
use MapasCulturais\Entities\RegistrationStep;
use MapasCulturais\i;
use OpportunityAppealPhase\AppealReview\Notifier;
use OpportunityAppealPhase\AppealReview\ResultFormatter;
use OpportunityAppealPhase\Entities\RegistrationAppealReview;

class Module extends \MapasCulturais\Module {

    function __construct($config = [])
    {
        $config += [
            'sendMailNotification.opportunityAppealPhase' => env('SEND_MAIL_OPPORTUNITY_APPEAL_PHASE', false),
            'featureFlag.appealTwoStagePublish' => env('APPEAL_TWO_STAGE_PUBLISH', false),
            'featureFlag.appealScoreCorrection' => env('APPEAL_SCORE_CORRECTION', false),
        ];

        parent::__construct($config);
    }

    public function _init() {
        $app = App::i();
        $self = $this;

        // Expõe a flag da publicação em dois estágios para o frontend.
        // Desligada, as telas do proponente e do gestor seguem o fluxo da 7.8.27.
        $app->hook('mapas.printJsObject:before', function() use ($self) {
            /** @var \MapasCulturais\Theme $this */
            $this->jsObject['config']['appealTwoStagePublish'] = $self->isTwoStagePublishEnabled();
        });

        $app->hook('entity(RegistrationEvaluation).canUser(modify)', function ($user, &$result) use ($self) {
            /** @var RegistrationEvaluation $this */
            if ($result || $user->is('guest')) {
                return;
            }

            $result = $self->canDesignatedCorrectorAccessSlot($this, $user);
        });

        $app->hook('entity(RegistrationEvaluation).canUser(view)', function ($user, &$result) use ($self) {
            /** @var RegistrationEvaluation $this */
            if ($result || $user->is('guest')) {
                return;
            }

            $result = $self->canDesignatedCorrectorAccessSlot($this, $user);
        });

        // A correção passa por applyAppealCorrection, que respeita o escopo
        // liberado. A alteração direta do slot pelo corretor designado
        // contornaria critérios e campos que a designação não liberou.
        $block_direct_slot_edit = function () use ($app, $self) {
            /** @var Controllers\RegistrationEvaluation $this */
            $slot = $this->requestedEntity;
            if (!$slot instanceof RegistrationEvaluation || $app->user->is('guest')) {
                return;
            }

            if ($self->designatedCorrectorMustUseCorrectionFlow($slot, $app->user)) {
                $this->errorJson(i::__('A correção desta avaliação deve ser feita pelos critérios e campos liberados na designação.'), 403);
            }
        };
        $app->hook('PATCH(registrationEvaluation.single):data', $block_direct_slot_edit);
        $app->hook('PUT(registrationEvaluation.single):data', $block_direct_slot_edit);
        $app->hook('PATCH(registrationevaluation.single):data', $block_direct_slot_edit);
        $app->hook('PUT(registrationevaluation.single):data', $block_direct_slot_edit);

        $app->hook('entity(Registration).jsonSerialize', function (&$result) use ($app, $self) {
            /** @var Registration $this */
            if (!is_array($result) || $app->user->is('guest')) {
                return;
            }

            $released = $self->releasedFormFieldsForDesignatedCorrector($this, $app->user);
            if ($released === null) {
                return;
            }

            $self->filterRegistrationDataByReleasedFields($result, $released);
        });

        $app->hook('view.requestedEntity(Registration).result', function (&$result) use ($app, $self) {
            if (!is_array($result) || $app->user->is('guest') || empty($result['id'])) {
                return;
            }

            $registration = $app->repo('Registration')->find((int) $result['id']);
            if (!$registration) {
                return;
            }

            $released = $self->releasedFormFieldsForDesignatedCorrector($registration, $app->user);
            if ($released === null) {
                return;
            }

            $self->filterRegistrationDataByReleasedFields($result, $released);
        });

        $app->hook('ApiQuery(registration).findResult', function (&$result) use ($app, $self) {
            if (!is_array($result) || $app->user->is('guest')) {
                return;
            }

            foreach ($result as &$row) {
                if (!is_array($row) && !is_object($row)) {
                    continue;
                }

                $id = is_array($row) ? ($row['id'] ?? null) : ($row->id ?? null);
                if (!$id) {
                    continue;
                }

                $registration = $app->repo('Registration')->find((int) $id);
                if (!$registration) {
                    continue;
                }

                $released = $self->releasedFormFieldsForDesignatedCorrector($registration, $app->user);
                if ($released === null) {
                    continue;
                }

                if (is_array($row)) {
                    $self->filterRegistrationDataByReleasedFields($row, $released);
                } else {
                    $as_array = (array) $row;
                    $self->filterRegistrationDataByReleasedFields($as_array, $released);
                    foreach ($as_array as $key => $value) {
                        $row->$key = $value;
                    }
                    foreach (array_keys((array) $row) as $key) {
                        if (!array_key_exists($key, $as_array)) {
                            unset($row->$key);
                        }
                    }
                }
            }
            unset($row);
        });

        $app->hook('entity(RegistrationEvaluation).jsonSerialize', function (&$result) use ($app, $self) {
            /** @var RegistrationEvaluation $this */
            if (!is_array($result) || $app->user->is('guest')) {
                return;
            }

            $released = $self->releasedCriteriaForDesignatedCorrector($this, $app->user);
            if ($released === null || !isset($result['evaluationData'])) {
                return;
            }

            $data = (array) $result['evaluationData'];
            $filtered = [];
            foreach ($data as $key => $value) {
                if ($key === 'obs' || $key === 'viability' || $key === 'uid' || in_array((string) $key, $released, true)) {
                    $filtered[$key] = $value;
                }
            }
            $result['evaluationData'] = $filtered;
        });

        // Corretor designado precisa ver o formulário da inscrição (mesmos campos
        // que o avaliador original) para refazer a análise e corrigir a nota.
        $app->hook('entity(Registration).canUser(view)', function ($user, &$result) use ($self) {
            /** @var Registration $this */
            if ($result || $user->is('guest')) {
                return;
            }

            $result = $self->canDesignatedCorrectorViewRegistration($this, $user);
        });

        $app->hook('entity(Registration).canUser(viewPrivateData)', function ($user, &$result) use ($self) {
            /** @var Registration $this */
            if ($result || $user->is('guest')) {
                return;
            }

            $result = $self->canDesignatedCorrectorViewRegistration($this, $user);
        });

        // Aba "Correções designadas" em Minhas avaliações: ponto de entrada do corretor
        $app->hook('component(panel--evaluations-tabs).tabs:end', function () use ($app, $self) {
            /** @var \MapasCulturais\Themes\BaseV2\Theme $this */
            if (!$self->isAppealScoreCorrectionEnabled() || $app->user->is('guest')) {
                return;
            }

            $assignments_count = $app->repo(RegistrationAppealReview::class)->count([
                'correctorUser' => $app->user->id,
            ]);

            if (!$assignments_count) {
                return;
            }

            $this->import('panel--appeal-correction-assignments');
            ?>
            <mc-tab v-if="!isReportingPhase" label="<?= i::esc_attr__('Correções designadas') ?>" slug="appealCorrections" class="panel-evaluations">
                <panel--appeal-correction-assignments></panel--appeal-correction-assignments>
            </mc-tab>
            <?php
        });

        // Painel de controle: bloco "Correções designadas" junto às avaliações disponíveis
        $app->hook('template(panel.index.panel-home-evaluations):after', function () use ($app, $self) {
            /** @var \MapasCulturais\Themes\BaseV2\Theme $this */
            if (!$self->isAppealScoreCorrectionEnabled() || $app->user->is('guest')) {
                return;
            }

            $assignments_count = $app->repo(RegistrationAppealReview::class)->count([
                'correctorUser' => $app->user->id,
            ]);

            if (!$assignments_count) {
                return;
            }

            $this->import('panel--appeal-correction-assignments');
            ?>
            <panel--appeal-correction-assignments
                carousel
                available-only
                hide-when-empty
                title="<?= i::esc_attr__('Correções designadas') ?>"
            ></panel--appeal-correction-assignments>
            <?php
        });

        // PR5 (issue #15): notifica corretor designado quando a designação é criada
        $app->hook('entity(OpportunityAppealPhase.Entities.RegistrationAppealReview).insert:after', function () {
            /** @var RegistrationAppealReview $this */
            Notifier::notifyDesignation($this);
        });

        /*
         * F4 (#20) — CA-11: colunas de nota original/corrigida/diferença.
         *
         * Propriedades computadas, expostas ao @select da ApiQuery (o parse
         * aceita chaves virtuais: processEntities as preenche com null e o
         * hook abaixo computa os valores). Sem persistência e sem schema.
         * A ordenação por essas colunas é ignorada pela ApiQuery (sem erro);
         * filtragem por elas não é suportada (PropertyDoesNotExists).
         */
        $app->hook('ApiQuery(registrationevaluation).findResult', function (&$result) use ($self) {
            // Com a flag desligada, as colunas pedidas no @select ficam nulas.
            if ($self->isAppealScoreCorrectionEnabled()) {
                $self->enrichEvaluationScoreColumns($result);
            }
        });

        $app->hook('ApiQuery(registration).findResult', function (&$result) use ($self) {
            if ($self->isAppealScoreCorrectionEnabled()) {
                $self->enrichRegistrationScoreColumns($result);
            }
            $self->enrichPreliminaryResultSnapshot($result);
        });

        $app->hook('entity(EvaluationMethodConfiguration).save:before', function() use ($self) {
            /** @var EvaluationMethodConfiguration $this */
            // Na criação, OpportunityPhases ainda pode mudar a oportunidade da avaliação.
            if (!$this->isNew()) {
                $self->syncAppealPhaseName($this->opportunity, $this->name);
            }
        });

        $app->hook('entity(Opportunity).save:before', function() use ($self) {
            /** @var Opportunity $this */
            if (!$this->isNew()) {
                $phase_name = $this->evaluationMethodConfiguration?->name ?? $this->name;
                $self->syncAppealPhaseName($this, $phase_name);
            }
        });

        /*
         * #193 — an appealPhase reference must not outlive the appeal phase it points to.
         *
         * The UI removes the phase with DELETE opportunity/destroy/<id> (Entity::destroy()),
         * which deleted only the phase: the opportunity metadata kept pointing to the removed
         * id (ghost reference) and createAppealPhase answered "already exists" from then on.
         *
         * Hook point: Doctrine's preRemove. Every permanent removal of an Opportunity goes
         * through it — Entity::destroy() and the cascade from the parent — while the :after
         * hooks cannot do the job: Doctrine 2.16 nulls the identifier in
         * UnitOfWork::executeDeletions() BEFORE dispatching postRemove, and destroy:after
         * either runs after that same flush (destroy(true)) or before the phase is actually
         * deleted (destroy(false)). preRemove, in turn, is dispatched inside em->remove(),
         * at scheduling time: the identifier is still set and the DQL below still sees the
         * database intact. The reference is looked up by its serialized value — (string) $this,
         * "<class>:<id>", exactly what the entity serializer stores (Opportunity::getClassName()
         * is the same for any subclass) — not through $this->parent, and is scheduled in the
         * same Unit of Work as the phase, so the pending flush deletes both atomically.
         * Without a flush nothing is deleted — the same contract as the removal of the phase.
         *
         * Maintenance: persist() cancels a scheduled removal, and Entity::save() re-persists
         * the metadata of the saved owner (cascade persist on __metadata). A save() of the
         * referencing opportunity between this scheduling and the flush would therefore keep
         * the ghost. Unreachable today: an appeal phase is permanently removed only through
         * destroy(true) (which flushes in the same call) or through the parent's cascade,
         * where the referencing opportunity is removed as well.
         */
        $app->hook('entity(Opportunity).remove:before', function () use ($app) {
            /** @var Opportunity $this */
            // destroy() has already set STATUS_TRASH at this point; the status half of the
            // predicate still covers a live phase removed without it (Doctrine's cascade).
            if (!\OpportunityPhases\Module::isAppealPhaseOpportunity($this)) {
                return;
            }

            $references = $app->em->createQuery("
                SELECT meta
                FROM \MapasCulturais\Entities\OpportunityMeta meta
                WHERE meta.key = 'appealPhase'
                  AND meta.value = :reference
            ")
                ->setParameter('reference', (string) $this)
                ->getResult();

            // Scheduled, not flushed: a flush here would run inside the removal cascade,
            // and Entity::delete() delegates its permission check to the referencing
            // opportunity, which may itself be in that cascade.
            foreach ($references as $reference) {
                $app->em->remove($reference);
            }
        });

        /* Endpoint de criação de fase de recurso na oportunidade */
        $app->hook('POST(opportunity.createAppealPhase)', function() use ($app) {
            /** @var Controllers\Opportunity $this  */

            $opportunity = $this->requestedEntity;
            
            if($opportunity->firstPhase->isContinuousFlow) {
                $this->errorJson(i::__('Não é possível criar recurso em oportunidades com fluxo contínuo'), 404);
            }

            $opportunity->checkPermission('@control');

            $existing_appeal_phase = $app->repo('Opportunity')->findOneBy([
                'parent' => $opportunity->id,
                'status' => Opportunity::STATUS_APPEAL_PHASE,
            ]);

            if ($existing_appeal_phase) {
                $appeal_phase_meta = $app->repo('OpportunityMeta')->findOneBy([
                    'owner' => $opportunity,
                    'key' => 'appealPhase',
                ]);

                if ($appeal_phase_meta) {
                    $this->errorJson(sprintf(i::__('Já existe uma fase de recurso para %s'), $opportunity->name), 403);
                }

                $existing_appeal_phase->delete(true);
                $opportunity = $opportunity->refreshed();
            }

            $class_name = $opportunity->getSpecializedClassName();

            $phase_name = $opportunity->evaluationMethodConfiguration ?
                $opportunity->evaluationMethodConfiguration->name : $opportunity->name;
            $appeal_phase = new $class_name();
            $appeal_phase->parent = $opportunity;
            $appeal_phase->status = Opportunity::STATUS_APPEAL_PHASE;
            $appeal_phase->name = self::buildAppealPhaseName($phase_name);
            $appeal_phase->ownerEntity = $opportunity->ownerEntity;
            $appeal_phase->type = $opportunity->type;
            $appeal_phase->registrationCategories = $opportunity->registrationCategories;
            $appeal_phase->registrationRanges = $opportunity->registrationRanges;
            $appeal_phase->registrationProponentTypes = $opportunity->registrationProponentTypes;
            $appeal_phase->isDataCollection = true;
            $appeal_phase->isAppealPhase = true;
            $appeal_phase->showPreviousPhaseEvaluationDetails = true;
            // Cópia inicial da etapa avaliada; depois a gestão edita e persiste no próprio recurso.
            $appeal_phase->avaliableEvaluationFields = $opportunity->getStoredAvaliableEvaluationFields();

            $conn = $app->conn;
            $conn->beginTransaction();

            try {
                $appeal_phase->save(true);

                $step = new RegistrationStep();
                $step->name = '';
                $step->opportunity = $appeal_phase;
                $step->save(true);

                $opportunity->appealPhase = $appeal_phase;
                $opportunity->save(true);

                $evaluationMethodConfiguration = new EvaluationMethodConfiguration();
                $evaluationMethodConfiguration->opportunity = $appeal_phase;
                $evaluationMethodConfiguration->type = 'continuous';
                $evaluationMethodConfiguration->publishEvaluationDetails = true;
                $evaluationMethodConfiguration->save(true);

                $appeal_phase->evaluationMethodConfiguration = $evaluationMethodConfiguration;

                $conn->commit();
            } catch (\Throwable $e) {
                if ($conn->isTransactionActive()) {
                    $conn->rollBack();
                }

                $orphan = $app->repo('Opportunity')->findOneBy([
                    'parent' => $opportunity->id,
                    'status' => Opportunity::STATUS_APPEAL_PHASE,
                ]);

                if ($orphan && !$app->repo('OpportunityMeta')->findOneBy([
                    'owner' => $opportunity,
                    'key' => 'appealPhase',
                ])) {
                    $conn->delete('registration_step', ['opportunity_id' => $orphan->id]);
                    $orphan->delete(true);
                }

                $app->em->clear();

                throw $e;
            }

            $this->json($appeal_phase);
        });

        /**
         * Endpoint para criação de inscrição na fase de recurso da oportunidade.
         *
         * @param int $registration_id
         */
        $app->hook('POST(opportunity.createAppealPhaseRegistration)', function() use ($app, $self) {
            /** @var Controllers\Opportunity $this  */

            // Regra 5 (AGENTS.md): action autenticada — guest recebe 401
            // explícito; o canUser('create') do save() segue como camada 403.
            $this->requireAuthentication();

            try {
                $opportunity = $this->requestedEntity;
                $appeal_phase = $opportunity->appealPhase;

                $data = $this->data;
                $registration_id = $data['registration_id'] ?? 0;

                if (!$registration_id) {
                    $this->errorJson(i::__('ID da inscrição é obrigatório'), 400);
                }

                $registration = $app->repo('Registration')->findOneBy(['id' => $registration_id]);

                if (!$registration) {
                    $this->errorJson(sprintf(i::__('Não existe uma inscrição com o ID %s'), $registration_id), 403);
                }

                $opportunity = $app->repo('Opportunity')->findOneBy(['id' => $registration->opportunity->id]);

                if (!$opportunity) {
                    $this->errorJson(sprintf(i::__('Não existe uma oportunidade com o ID %s'), $registration->opportunity_id), 403);
                }

                $appeal_phase = $app->repo("Opportunity")->findOneBy(['parent' => $opportunity->id, 'status' => Opportunity::STATUS_APPEAL_PHASE]);

                if (!$appeal_phase) {
                    $this->errorJson(sprintf(i::__('Não existe uma fase de recurso para a %s'), $opportunity->name), 403);
                }

                /*
                    R02 (#71) — decisão do dono 2026-09-22: o recurso é aberto
                    pela publicação do resultado PRELIMINAR. Espelha o gate
                    client-side (canShowAppeal → publishState.preliminary);
                    parse booleano da metadata registrada pelo módulo
                    (default false), como os demais gates do two-stage.
                */
                if ($self->isTwoStagePublishEnabled() && !(bool) $opportunity->publishedPreliminaryRegistrations) {
                    $this->errorJson(i::__('O resultado preliminar precisa estar publicado para solicitar recurso'), 403);
                }

                // Verifica se já existe inscrição de recurso com o mesmo number
                $existing_appeal = $app->repo('Registration')->findOneBy([
                    'opportunity' => $appeal_phase,
                    'number' => $registration->number
                ]);

                if ($existing_appeal) {
                    $this->json($existing_appeal);
                    return;
                }

                $new_registration = new \MapasCulturais\Entities\Registration();
                $new_registration->opportunity = $appeal_phase;
                $new_registration->category = $registration->category;
                $new_registration->proponentType = $registration->proponentType;
                $new_registration->range = $registration->range;
                $new_registration->owner = $registration->owner;
                $new_registration->number = $registration->number;
                
                $new_registration->save(true);

                // Cria notificação do sistema e disparo de e-mail para o proponente e gestores da oportunidade
                // Disparo para o proponente
                $registration_email = ($new_registration->owner->emailPrivado ??
                    $new_registration->owner->emailPublico ??
                    $new_registration->ownerUser->email);
                
                $self->sendEmail($opportunity, $new_registration, $registration_email, 'proponent');
                $self->sendSystemNotification($opportunity, $new_registration);
                
                // Disparo para os gestores da oportunidade
                $relations = $opportunity->getAgentRelations();
                foreach($relations as $relation) {
                    if($relation->group == 'group-admin') {
                        $user_email = ($relation->agent->emailPrivado ??
                            $relation->agent->emailPublico ??
                            $relation->agent->user->email);

                        $self->sendEmail($opportunity, $new_registration, $user_email, 'manager');
                        $self->sendSystemNotification($opportunity, $relation);
                    }
                }

                $this->json($new_registration);
            } catch (\MapasCulturais\Exceptions\PermissionDenied $e) {
                $this->errorJson($e->getMessage(), 403);
            }
        });

        // Envio de e-mail e notificação do sistema após o envio da inscrição
        $app->hook('entity(Registration).send:after', function() use ($app, $self) {
            /** @var \MapasCulturais\Entities\Registration $this */
            $opportunity = $this->opportunity;

            if($opportunity->status == Opportunity::STATUS_APPEAL_PHASE) {
                $parent_phase = $opportunity->parent;
                $parent_registration = $app->repo('Registration')->findOneBy([
                    'opportunity' => $parent_phase,
                    'number' => $this->number,
                ]);

                if ($parent_registration && \OpportunityPhases\Module::appealPhaseAffectsSync($parent_phase)) {
                    \OpportunityPhases\Module::removeDownstreamRegistrations($parent_registration, $this);
                }

                // Disparo de e-mail para todos os avaliadores dessa fase de recurso
                $relations = $opportunity->evaluationMethodConfiguration->getAgentRelations();
                foreach($relations as $relation) {
                    $user_email = ($relation->agent->emailPrivado ??
                        $relation->agent->emailPublico ??
                        $relation->agent->user->email);

                    $self->sendEmail($opportunity, $this, $user_email, 'evaluator');
                    $self->sendSystemNotification($opportunity, $relation, true);
                }
            }
        });

        // Envia e-mail e notificação ao proponente quando o recurso recebe resultado: deferido, deferido parcialmente, indeferido ou negado.
        $app->hook('entity(Registration).status(<<approved|partiallyapproved|notapproved|invalid>>)', function() use ($app, $self) {
            /** @var \MapasCulturais\Entities\Registration $this */
            $opportunity = $this->opportunity;

            if($opportunity->status == Opportunity::STATUS_APPEAL_PHASE) {
                $self->sendMailNewStatus($opportunity, $this);
                $self->sendNotificationNewStatus($opportunity, $this);
                if ($opportunity->parent && \OpportunityPhases\Module::appealPhaseAffectsSync($opportunity->parent)) {
                    $self->enqueueNextMainPhaseSync($app, $this, $opportunity);
                }
            }
        });

        // Altera o texto de "Não avaliado" para "Aguardando resposta" na tabela de avaliações da fase de recursos
        $app->hook('component(opportunity.allEvaluations.opportunity-evaluations-table).texts', function(&$texts) {
            if($this->data['entity']->opportunity->isAppealPhase) {
                $texts['não avaliado'] = i::__('Aguardando resposta');
            }
            
        });

        /* PR4 — aplica correção de nota no slot designado (APPEAL_SCORE_CORRECTION) */
        $app->hook('POST(registrationEvaluation.applyAppealCorrection)', function () use ($app, $self) {
            /** @var Controllers\RegistrationEvaluation $this */
            $this->requireAuthentication();

            if (!$self->isAppealScoreCorrectionEnabled()) {
                $this->errorJson(i::__('Correção de notas por recurso desabilitada'), 404);
            }

            $slot = $this->requestedEntity;
            if (!$slot) {
                $app->pass();
            }

            $review = RegistrationAppealReview::findActiveForEvaluationAndUser($slot, $app->user);
            if (!$review) {
                $this->errorJson(i::__('Nenhuma designação ativa de correção para esta avaliação'), 403);
            }

            $data = $this->data['evaluationData'] ?? $this->data['correctedValue'] ?? null;
            $draft = !empty($this->data['draft']);

            $service = new \OpportunityAppealPhase\AppealReview\Service();

            try {
                if ($draft) {
                    if ($data === null) {
                        $this->errorJson(i::__('Dados da correção são obrigatórios.'), 400);
                    }
                    $review = $service->saveDraft($review, $data);
                } else {
                    $review = $service->applyCorrection($review, $data);
                }
            } catch (\InvalidArgumentException $e) {
                $this->errorJson($e->getMessage(), 400);
            } catch (\MapasCulturais\Exceptions\PermissionDenied $e) {
                $this->errorJson(i::__('Sem permissão para aplicar a correção'), 403);
            }

            $this->json([
                'review' => $review,
                'evaluation' => $slot->refreshed(),
                'registration' => [
                    'id' => $slot->registration->id,
                    'consolidatedResult' => $slot->registration->refreshed()->consolidatedResult,
                ],
            ]);
        });
    }

    public function register() {
        $app = App::i();

        $app->registerController('appealCorrector', \OpportunityAppealPhase\Controllers\AppealCorrector::class);

        // PR6 (#40): API de designação de corretores por slot (criação + listagem do painel do F2).
        $app->registerController('registrationappealreview', \OpportunityAppealPhase\Controllers\RegistrationAppealReview::class);

        $this->registerOpportunityMetadata('appealPhase', [
            'label' => i::__('Fase de recurso'),
            'type'  => 'entity'
        ]);

        $this->registerOpportunityMetadata('isAppealPhase', [
            'label' => i::__('Indica se é uma fase de recurso'),
            'type'  => 'boolean'
        ]);

        $this->registerOpportunityMetadata('showPreviousPhaseEvaluationDetails', [
            'label' => i::__('Exibir detalhamento da avaliação anterior para avaliadores do recurso'),
            'type'  => 'boolean',
            'default' => true,
        ]);

        $this->registerOpportunityMetadata('appealPhaseAffectsSync', [
            'label' => i::__('Sincronizar inscrições para fase seguinte'),
            'type'  => 'boolean',
            'default' => false,
        ]);

        $this->registerOpportunityMetadata('publishedPreliminaryRegistrations', [
            'label' => i::__('Resultado preliminar das inscrições publicado'),
            'type'  => 'boolean',
            'default' => false,
            'private' => false,
        ]);

        // R02 (#64): snapshot do consolidado capturado no ato da publicação
        // preliminar (fidelidade histórica em todos os métodos). Formato =
        // getConsolidatedResult() por método (técnica: valor numérico;
        // documental: 1/-1; simples: código do status MIN; qualificação:
        // status do mapa). Gravado/limpo por Opportunity::publish/
        // unPublishPreliminaryRegistrations; legível pelo dono.
        $this->registerRegistrationMetadata('preliminaryResultSnapshot', [
            'label' => i::__('Snapshot do resultado preliminar (publicação em dois estágios)'),
            'type'  => 'string',
            'private' => false,
        ]);

        $this->registerEvauationMethodConfigurationMetadata('appealPhase', [
            'label'     => i::__('Indica se é uma fase de recurso'),
            'type'      => 'entity',
            'serialize' => function($value, $evaluationMethodConfiguration) {
                $evaluationMethodConfiguration->opportunity->appealPhase = $value;
            },
            'unserialize' => function($value, $evaluationMethodConfiguration) {
                return $evaluationMethodConfiguration->opportunity->appealPhase;
            }
        ]);
    }

    public function isTwoStagePublishEnabled(): bool
    {
        $value = env('APPEAL_TWO_STAGE_PUBLISH', $this->config['featureFlag.appealTwoStagePublish']);

        // (bool) ligaria a flag com qualquer texto, inclusive "off" e "no".
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * F7 (#51): o acesso do corretor designado ao slot vale para TODOS os
     * métodos de avaliação (antes restrito ao técnico). Guardas mantidos:
     * feature flag, designação ativa do corretor para o slot (com inscrição,
     * fase de recurso e dono conferidos por findActiveForEvaluationAndUser),
     * janela de prazo e elegibilidade (eligibleCorrectors).
     */
    public function canDesignatedCorrectorAccessSlot(RegistrationEvaluation $slot, $user): bool
    {
        if (!$this->isAppealScoreCorrectionEnabled()) {
            return false;
        }

        $review = RegistrationAppealReview::findActiveForEvaluationAndUser($slot, $user);

        if (!$review) {
            return false;
        }

        foreach ($review->eligibleCorrectors($slot) as $eligible_user) {
            if ($eligible_user->equals($user)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Corretor com designação (ativa ou já enviada) na inscrição pode ver o
     * formulário — necessário para o embed `registrationevaluationtionformview`
     * na página de correção.
     */
    /**
     * Corretor designado sem @control não altera o slot fora do fluxo de
     * correção, para a designação limitar o que pode ser editado.
     */
    public function designatedCorrectorMustUseCorrectionFlow(RegistrationEvaluation $slot, $user): bool
    {
        if (!$this->isAppealScoreCorrectionEnabled() || !$user || $user->is('guest')) {
            return false;
        }

        if ($slot->registration && $slot->registration->opportunity->canUser('@control', $user)) {
            return false;
        }

        return RegistrationAppealReview::findActiveForEvaluationAndUser($slot, $user) !== null;
    }

    /**
     * Campos do formulário liberados ao corretor designado.
     * null = sem filtro (gestor, dono da inscrição, sem designação, ou todos liberados).
     *
     * @return string[]|null
     */
    public function releasedFormFieldsForDesignatedCorrector(Registration $registration, $user): ?array
    {
        if (!$this->isAppealScoreCorrectionEnabled() || !$user || $user->is('guest')) {
            return null;
        }

        if ($registration->opportunity->canUser('@control', $user)) {
            return null;
        }

        if ($registration->owner && $registration->owner->user && $registration->owner->user->equals($user)) {
            return null;
        }

        $reviews = $this->designationsForCorrector($registration, $user);
        if (!$reviews) {
            return null;
        }

        $released = [];
        foreach ($reviews as $review) {
            $scope = $review->releasedScope;
            if ($scope === null) {
                return null;
            }

            $scope = (array) $scope;
            if (!array_key_exists('formFields', $scope) || $scope['formFields'] === null) {
                return null;
            }

            foreach ((array) $scope['formFields'] as $field_id) {
                $released[(string) $field_id] = true;
            }
        }

        return array_keys($released);
    }

    /**
     * Critérios liberados ao corretor designado que não é o dono do slot.
     * null = sem filtro.
     *
     * @return string[]|null
     */
    public function releasedCriteriaForDesignatedCorrector(RegistrationEvaluation $slot, $user): ?array
    {
        if (!$this->isAppealScoreCorrectionEnabled() || !$user || $user->is('guest')) {
            return null;
        }

        if ($slot->registration && $slot->registration->opportunity->canUser('@control', $user)) {
            return null;
        }

        if ($slot->user && $slot->user->equals($user)) {
            return null;
        }

        $review = RegistrationAppealReview::findActiveForEvaluationAndUser($slot, $user);
        if (!$review) {
            return null;
        }

        $scope = $review->releasedScope;
        if ($scope === null) {
            return null;
        }

        $scope = (array) $scope;
        $criteria = $scope['criteria'] ?? $scope['fields'] ?? null;
        if ($criteria === null) {
            return null;
        }

        return array_map('strval', (array) $criteria);
    }

    /**
     * @param string[] $released
     */
    public function filterRegistrationDataByReleasedFields(array &$data, array $released): void
    {
        if (!in_array('agentsSummary', $released, true)) {
            $data['agentsData'] = ['owner' => null];
            $data['owner'] = null;
            $data['agentRelations'] = [];
            $data['relatedAgents'] = [];
        }

        if (!in_array('spaceSummary', $released, true)) {
            unset($data['spaceRelation'], $data['spaces'], $data['spaceData']);
            $data['spaceRelations'] = [];
            $data['relatedSpaces'] = [];
        }

        foreach (array_keys($data) as $key) {
            if (str_starts_with((string) $key, 'field_') && !in_array((string) $key, $released, true)) {
                unset($data[$key]);
            }
        }

        if (isset($data['files']) && (is_array($data['files']) || is_object($data['files']))) {
            $files = (array) $data['files'];
            foreach (array_keys($files) as $group) {
                if (!in_array((string) $group, $released, true)) {
                    unset($files[$group]);
                }
            }
            $data['files'] = $files;
        }
    }

    /**
     * @return RegistrationAppealReview[]
     */
    private function designationsForCorrector(Registration $registration, $user): array
    {
        $statuses = array_merge(
            RegistrationAppealReview::getActiveStatuses(),
            [RegistrationAppealReview::STATUS_SENT]
        );

        $reviews = App::i()->repo(RegistrationAppealReview::class)->findBy([
            'correctorUser' => $user,
            'status' => $statuses,
        ]);

        $matched = [];
        foreach ($reviews as $review) {
            if ($review->registration && (
                $review->registration->equals($registration)
                || $review->registration->number === $registration->number
            )) {
                $matched[] = $review;
            }
        }

        return $matched;
    }

    public function canDesignatedCorrectorViewRegistration(Registration $registration, $user): bool
    {
        if (!$this->isAppealScoreCorrectionEnabled() || $user->is('guest')) {
            return false;
        }

        $statuses = array_merge(
            RegistrationAppealReview::getActiveStatuses(),
            [RegistrationAppealReview::STATUS_SENT]
        );

        $count = App::i()->repo(RegistrationAppealReview::class)->count([
            'registration' => $registration,
            'correctorUser' => $user,
            'status' => $statuses,
        ]);

        return $count > 0;
    }

    // ============================================================ //
    // F4 (#20) — CA-11: propriedades computadas de nota
    // ============================================================ //

    /**
     * Colunas por slot (avaliação), computadas no findResult da ApiQuery:
     *
     * - originalScore: resultado do slot ANTES da primeira correção aplicada
     *   (registration_appeal_review com status SENT, menor id); sem correção,
     *   é o próprio resultado vigente (snapshot originalScore/originalValue
     *   da designação);
     * - correctedScore: resultado vigente (result pós-correção in-place);
     * - scoreDifference: corrigida − original (somente método técnico).
     *
     * Formato por método (R06/#131 — CA-18): técnico mantém o pipeline
     * numérico (originalScore/correctedScore/scoreDifference como números);
     * simplificada/documental/habilitação exibem o RÓTULO do resultado no
     * vocabulário do próprio método (ResultFormatter::formatValue) e a
     * diferença é sempre null (a coluna não é exibida pelos consumidores).
     *
     * Só computa quando as chaves foram pedidas no @select (a chave existe,
     * null, nas linhas); queries que não pedem não pagam o custo.
     *
     * @param array<int, array<string, mixed>> $result
     */
    public function enrichEvaluationScoreColumns(array &$result): void
    {
        if (!$result) {
            return;
        }

        $wants_original = array_key_exists('originalScore', $result[0]);
        $wants_corrected = array_key_exists('correctedScore', $result[0]);
        $wants_difference = array_key_exists('scoreDifference', $result[0]);

        if (!$wants_original && !$wants_corrected && !$wants_difference) {
            return;
        }

        $evaluation_ids = [];
        foreach ($result as $row) {
            if (!empty($row['id'])) {
                $evaluation_ids[] = (int) $row['id'];
            }
        }

        $snapshot = $this->fetchCurrentAndOriginalScores($evaluation_ids);

        foreach ($result as &$row) {
            $id = (int) ($row['id'] ?? 0);
            $method = $snapshot[$id]['method'] ?? null;
            $current = $snapshot[$id]['current'] ?? null;
            $original = $snapshot[$id]['original'] ?? null;

            // Sem correção aplicada: original é a nota vigente.
            $original = $original ?? $current;

            if (!ResultFormatter::isNumericMethod($method)) {
                if ($wants_original) {
                    $row['originalScore'] = ResultFormatter::formatValue($method, $original);
                }
                if ($wants_corrected) {
                    $row['correctedScore'] = ResultFormatter::formatValue($method, $current);
                }
                if ($wants_difference) {
                    // CA-18: fora do método técnico não existe coluna de diferença.
                    $row['scoreDifference'] = null;
                }
                continue;
            }

            $original = $this->toNumericScore($original);
            $current = $this->toNumericScore($current);

            if ($wants_original) {
                $row['originalScore'] = $original;
            }
            if ($wants_corrected) {
                $row['correctedScore'] = $current;
            }
            if ($wants_difference) {
                $row['scoreDifference'] = ($original !== null && $current !== null)
                    ? $current - $original
                    : null;
            }
        }
    }

    /**
     * R02 (#64): expõe o snapshot do resultado preliminar ao DONO quando o
     * @select pede `preliminaryResultSnapshot`. A metadata é registrada não
     * privada (o join EAV da própria ApiQuery já a resolve no @select); este
     * enrichment cobre caminhos em que a chave vem null/preenchida a partir
     * de leitura direta da metadata (mesma defesa do padrão F4 — só computa
     * quando a chave foi pedida).
     *
     * @param array<int, array<string, mixed>> $result
     */
    public function enrichPreliminaryResultSnapshot(array &$result): void
    {
        if (!$result || !array_key_exists('preliminaryResultSnapshot', $result[0])) {
            return;
        }

        // Flag desligada depois de usada: o snapshot gravado não é exposto.
        if (!$this->isTwoStagePublishEnabled()) {
            foreach ($result as &$row) {
                $row['preliminaryResultSnapshot'] = null;
            }
            return;
        }

        $app = App::i();
        $registration_ids = [];

        foreach ($result as $row) {
            if (!empty($row['id'])) {
                $registration_ids[] = (int) $row['id'];
            }
        }

        if (!$registration_ids) {
            return;
        }

        $metas = $app->repo('RegistrationMeta')->findBy([
            'owner' => $registration_ids,
            'key' => 'preliminaryResultSnapshot',
        ]);

        $snapshot_by_owner = [];
        foreach ($metas as $meta) {
            $snapshot_by_owner[(int) $meta->owner->id] = $meta->value;
        }

        foreach ($result as &$row) {
            $id = (int) ($row['id'] ?? 0);
            $row['preliminaryResultSnapshot'] = $snapshot_by_owner[$id] ?? null;
        }
    }

    /**
     * Colunas por inscrição (lista de inscritos), computadas no findResult:
     *
     * - Método técnico: médias numéricas (comportamento original, byte a byte):
     *   - averageCorrectedScore: média das notas vigentes dos slots ENVIADOS
     *     (mesma base do getSentEvaluations — consolidação vigente). Fica
     *     vazia enquanto a inscrição não tiver nenhuma correção aplicada;
     *   - averageOriginalScore: média recomputada trocando, em cada slot
     *     corrigido, a nota vigente pela originalScore da designação aplicada;
     *   - scoreDifference: média corrigida − média original. Vazia enquanto
     *     não houver correção aplicada.
     *
     * - Demais métodos (R06/#131 — CA-18): as duas colunas exibem o
     *   CONSOLIDADO no formato do método (ResultFormatter): a "corrigida" é o
     *   consolidado vigente dos slots enviados; a "original" é o consolidado
     *   recomputado com os valores de pré-correção (snapshot das designações
     *   aplicadas). scoreDifference é null (coluna não exibida) — média
     *   aritmética de códigos de status/1/-1 não tem semântica.
     *
     * @param array<int, array<string, mixed>> $result
     */
    public function enrichRegistrationScoreColumns(array &$result): void
    {
        if (!$result) {
            return;
        }

        $wants_original = array_key_exists('averageOriginalScore', $result[0]);
        $wants_corrected = array_key_exists('averageCorrectedScore', $result[0]);
        $wants_difference = array_key_exists('scoreDifference', $result[0]);

        if (!$wants_original && !$wants_corrected && !$wants_difference) {
            return;
        }

        $registration_ids = [];
        foreach ($result as $row) {
            if (!empty($row['id'])) {
                $registration_ids[] = (int) $row['id'];
            }
        }

        // Linha da fase de recurso: as notas (e correções) estão na inscrição
        // de mesmo número na fase principal, não na avaliação do recurso.
        $score_source = $this->mapAppealToMainRegistrations($registration_ids);

        $score_registration_ids = array_values(array_unique(array_merge(
            $registration_ids,
            array_values($score_source)
        )));

        // Método da fase de onde vêm as notas (na linha da fase de recurso,
        // o método da fase PRINCIPAL — é ele que define o formato das colunas).
        $method_by_registration = $this->fetchEvaluationMethodsByRegistration($score_registration_ids);

        $rows = $this->fetchScoresByRegistration($score_registration_ids);

        $by_registration = [];
        foreach ($rows as $row) {
            $by_registration[(int) $row['registration_id']][] = $row;
        }

        $average = static function (array $values): ?float {
            $numeric = array_values(array_filter($values, static fn ($v) => $v !== null));

            return $numeric ? round(array_sum($numeric) / count($numeric), 4) : null;
        };

        foreach ($result as &$row) {
            $registration_id = (int) ($row['id'] ?? 0);
            $source_id = $score_source[$registration_id] ?? $registration_id;
            $method = $method_by_registration[$source_id] ?? null;
            $evaluations = $this->resolveOriginalSlotValues($method, $by_registration[$source_id] ?? []);
            $has_applied_correction = $this->registrationHasAppliedCorrection($evaluations);

            if (!ResultFormatter::isNumericMethod($method)) {
                $current_values = array_column($evaluations, 'current');
                $original_values = array_map(static fn ($e) => $e['original'] ?? $e['current'], $evaluations);

                if ($wants_original) {
                    $row['averageOriginalScore'] = $evaluations
                        ? ResultFormatter::formatValue($method, ResultFormatter::consolidate($method, $original_values))
                        : null;
                }
                if ($wants_corrected) {
                    $row['averageCorrectedScore'] = ($has_applied_correction && $evaluations)
                        ? ResultFormatter::formatValue($method, ResultFormatter::consolidate($method, $current_values))
                        : null;
                }
                if ($wants_difference) {
                    // CA-18: fora do método técnico não existe coluna de diferença.
                    $row['scoreDifference'] = null;
                }
                continue;
            }

            $corrected_values = [];
            $original_values = [];

            foreach ($evaluations as $evaluation) {
                $current = $this->toNumericScore($evaluation['current']);
                $original = $this->toNumericScore($evaluation['original'] ?? $evaluation['current']);

                $corrected_values[] = $current;
                $original_values[] = $original;
            }

            $average_corrected = $average($corrected_values);
            $average_original = $average($original_values);

            if ($wants_original) {
                $row['averageOriginalScore'] = $average_original;
            }
            if ($wants_corrected) {
                $row['averageCorrectedScore'] = $has_applied_correction ? $average_corrected : null;
            }
            if ($wants_difference) {
                $row['scoreDifference'] = ($has_applied_correction && $average_original !== null && $average_corrected !== null)
                    ? round($average_corrected - $average_original, 4)
                    : null;
            }
        }
    }

    /**
     * Resultado vigente, resultado original (primeira correção aplicada) e
     * método da fase por avaliação (valores CRUS — a formatação por método
     * acontece no consumidor).
     *
     * @param int[] $evaluation_ids
     * @return array<int, array{current: mixed, original: mixed, method: ?string}>
     */
    private function fetchCurrentAndOriginalScores(array $evaluation_ids): array
    {
        if (!$evaluation_ids) {
            return [];
        }

        $app = App::i();
        $ids = implode(',', array_map('intval', $evaluation_ids));

        // sent_timestamp preenchido = correção aplicada (inclui designação
        // reaberta após envio); menor id = primeira correção do slot.
        $rows = $app->em->getConnection()->fetchAllAssociative("
            SELECT
                ev.id,
                ev.result,
                emc.type AS method,
                (
                    SELECT r.original_score
                    FROM registration_appeal_review r
                    WHERE r.original_evaluation_id = ev.id AND r.sent_timestamp IS NOT NULL
                    ORDER BY r.id ASC
                    LIMIT 1
                ) AS original_score,
                (
                    SELECT r.original_value
                    FROM registration_appeal_review r
                    WHERE r.original_evaluation_id = ev.id AND r.sent_timestamp IS NOT NULL
                    ORDER BY r.id ASC
                    LIMIT 1
                ) AS original_value
            FROM registration_evaluation ev
            JOIN registration reg ON reg.id = ev.registration_id
            LEFT JOIN evaluation_method_configuration emc ON emc.opportunity_id = reg.opportunity_id
            WHERE ev.id IN ({$ids})
        ");

        $snapshot = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $snapshot[$id] = [
                'current' => $row['result'],
                'original' => $this->resolveOriginalSlotValue(
                    $row['method'],
                    $id,
                    $row['original_score'],
                    $row['original_value'],
                    $row['result']
                ),
                'method' => $row['method'] !== null ? (string) $row['method'] : null,
            ];
        }

        return $snapshot;
    }

    /**
     * Método de avaliação (EMC) da oportunidade de cada inscrição.
     *
     * @param int[] $registration_ids
     * @return array<int, ?string> id da inscrição => slug do método
     */
    private function fetchEvaluationMethodsByRegistration(array $registration_ids): array
    {
        if (!$registration_ids) {
            return [];
        }

        $app = App::i();
        $ids = implode(',', array_map('intval', $registration_ids));

        $rows = $app->em->getConnection()->fetchAllAssociative("
            SELECT reg.id, emc.type AS method
            FROM registration reg
            LEFT JOIN evaluation_method_configuration emc ON emc.opportunity_id = reg.opportunity_id
            WHERE reg.id IN ({$ids})
        ");

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['id']] = $row['method'] !== null ? (string) $row['method'] : null;
        }

        return $map;
    }

    /**
     * Para inscrições de fase de recurso, a inscrição de mesmo número na fase
     * principal (oportunidade cujo metadado `appealPhase` aponta para a fase
     * de recurso, serializado como "<classe>:<id>").
     *
     * @param int[] $registration_ids
     * @return array<int, int> id da inscrição do recurso => id da inscrição principal
     */
    private function mapAppealToMainRegistrations(array $registration_ids): array
    {
        if (!$registration_ids) {
            return [];
        }

        $app = App::i();
        $ids = implode(',', array_map('intval', $registration_ids));

        $rows = $app->em->getConnection()->fetchAllAssociative("
            SELECT appeal_reg.id AS appeal_id, main_reg.id AS main_id
            FROM registration appeal_reg
            JOIN opportunity_meta om
                ON om.key = 'appealPhase'
                AND split_part(om.value, ':', 2) = appeal_reg.opportunity_id::text
            JOIN registration main_reg
                ON main_reg.opportunity_id = om.object_id
                AND main_reg.number = appeal_reg.number
            WHERE appeal_reg.id IN ({$ids})
        ");

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['appeal_id']] = (int) $row['main_id'];
        }

        return $map;
    }

    /**
     * Notas por inscrição, apenas avaliações ENVIADAS (ev.status = 2 =
     * RegistrationEvaluation::STATUS_SENT — mesma base de getSentEvaluations).
     * Valores crus (result/original_score/original_value).
     *
     * @param int[] $registration_ids
     * @return array<int, array<string, mixed>>
     */
    private function fetchScoresByRegistration(array $registration_ids): array
    {
        if (!$registration_ids) {
            return [];
        }

        $app = App::i();
        $ids = implode(',', array_map('intval', $registration_ids));

        return $app->em->getConnection()->fetchAllAssociative("
            SELECT
                ev.id,
                ev.registration_id,
                ev.result AS current,
                (
                    SELECT r.original_score
                    FROM registration_appeal_review r
                    WHERE r.original_evaluation_id = ev.id AND r.sent_timestamp IS NOT NULL
                    ORDER BY r.id ASC
                    LIMIT 1
                ) AS original_score,
                (
                    SELECT r.original_value
                    FROM registration_appeal_review r
                    WHERE r.original_evaluation_id = ev.id AND r.sent_timestamp IS NOT NULL
                    ORDER BY r.id ASC
                    LIMIT 1
                ) AS original_value,
                EXISTS (
                    SELECT 1
                    FROM registration_appeal_review r
                    WHERE r.original_evaluation_id = ev.id AND r.sent_timestamp IS NOT NULL
                ) AS applied
            FROM registration_evaluation ev
            WHERE ev.registration_id IN ({$ids})
                AND ev.status = 2
        ");
    }

    /**
     * Há correção já enviada em algum slot da inscrição. Designação ainda
     * não enviada não conta: a média corrigida só existe depois da aplicação.
     *
     * @param array<int, array<string, mixed>> $evaluations
     */
    private function registrationHasAppliedCorrection(array $evaluations): bool
    {
        foreach ($evaluations as $evaluation) {
            $applied = $evaluation['applied'] ?? false;
            if ($applied === true || $applied === 't' || $applied === 'true' || $applied === 1 || $applied === '1') {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve, para cada slot do conjunto, o valor ORIGINAL (pré-correção)
     * no formato cru do método (R06/#131 — CA-18).
     *
     * @param array<int, array<string, mixed>> $evaluations
     * @return array<int, array<string, mixed>>
     */
    private function resolveOriginalSlotValues(?string $method, array $evaluations): array
    {
        foreach ($evaluations as &$evaluation) {
            $evaluation['original'] = $this->resolveOriginalSlotValue(
                $method,
                (int) $evaluation['id'],
                $evaluation['original_score'] ?? null,
                $evaluation['original_value'] ?? null,
                $evaluation['current'] ?? null
            );
        }

        return $evaluations;
    }

    /**
     * Valor original do slot: snapshot numérico (original_score — técnico,
     * simplificada e documental) ou, para resultados não numéricos
     * (habilitação: valid/invalid), recomputado do snapshot originalValue
     * pelo método do slot. Sem correção aplicada, o vigente.
     */
    private function resolveOriginalSlotValue(?string $method, int $evaluation_id, mixed $original_score, mixed $original_value, mixed $current): mixed
    {
        if ($original_score !== null) {
            return $original_score;
        }

        if (!ResultFormatter::isNumericMethod($method) && $original_value !== null) {
            $recomputed = $this->recomputeSlotResult($evaluation_id, (string) $original_value);
            if ($recomputed !== null) {
                return $recomputed;
            }
        }

        return $current;
    }

    /**
     * Recalcula o resultado de um slot a partir de um evaluationData salvo
     * (snapshot originalValue da designação), delegando ao método do próprio
     * slot — mesmo padrão de AppealReview\Service::computeScore, sobre uma
     * entidade temporária NÃO gerenciada (não toca no slot real).
     */
    private function recomputeSlotResult(int $evaluation_id, string $evaluation_data_json): mixed
    {
        $app = App::i();

        $data = json_decode($evaluation_data_json);
        if (!($data instanceof \stdClass)) {
            return null;
        }

        $slot = $app->repo('RegistrationEvaluation')->find($evaluation_id);
        if (!$slot) {
            return null;
        }

        $tmp = new RegistrationEvaluation();
        $tmp->registration = $slot->registration;
        $tmp->user = $slot->user;
        $tmp->setEvaluationData($data);

        return $tmp->result;
    }

    /**
     * Resultado do slot como número — usado somente no pipeline do método
     * técnico (e de métodos desconhecidos, por segurança): pontuação ponderada.
     * Métodos com rótulo (simple/documentary/qualification) passam pelo
     * ResultFormatter; não numérico → null.
     */
    private function toNumericScore(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }

    public function isAppealScoreCorrectionEnabled(): bool
    {
        $value = env('APPEAL_SCORE_CORRECTION', $this->config['featureFlag.appealScoreCorrection']);

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Mesma flag, para quem não tem a instância do módulo (controllers, serviços e componentes).
     */
    public static function isScoreCorrectionActive(): bool
    {
        $module = App::i()->modules['OpportunityAppealPhase'] ?? null;

        return $module instanceof self && $module->isAppealScoreCorrectionEnabled();
    }

    /**
     * Mantém o formato automático, inclusive o legado, e preserva títulos fora desses formatos.
     * Sem nome anterior, usa o formato atual de criação do recurso.
     */
    public static function buildAppealPhaseName(string $phase_name, ?string $previous_name = null): ?string
    {
        $templates = $previous_name === null ? [i::__('Recurso para %s')] : array_unique([
            i::__('Recurso para %s'),
            i::__('Fase de recurso para %s'),
            'Recurso para %s',
            'Fase de recurso para %s',
        ]);

        foreach ($templates as $template) {
            [$prefix, $suffix] = explode('%s', $template, 2);
            if ($previous_name !== null && (!str_starts_with($previous_name, $prefix) || !str_ends_with($previous_name, $suffix))) {
                continue;
            }

            return mb_substr(sprintf($template, $phase_name), 0, 255, 'UTF-8');
        }

        return null;
    }

    public function syncAppealPhaseName(Opportunity $opportunity, string $phase_name): void
    {
        if ($opportunity->isAppealPhase || $opportunity->status === Opportunity::STATUS_APPEAL_PHASE) {
            return;
        }

        $appeal_phase = $opportunity->appealPhase;
        if (!$appeal_phase || $appeal_phase->status !== Opportunity::STATUS_APPEAL_PHASE || !$appeal_phase->parent?->equals($opportunity)) {
            return;
        }

        $name = self::buildAppealPhaseName($phase_name, $appeal_phase->name);
        if ($name === null || $name === $appeal_phase->name) {
            return;
        }

        $appeal_phase->checkPermission('modify');
        // A entidade já está gerenciada pelo Doctrine. O flush do pai persiste o nome
        // sem executar novamente os hooks de save do recurso, que reagendam jobs.
        $appeal_phase->name = $name;
    }

    /**
     * Sincroniza a inscrição com a próxima fase principal do edital após mudança de status no recurso.
     * Não altera o status na fase avaliativa de origem; a importação considera o deferimento no recurso.
     */
    function enqueueNextMainPhaseSync(App $app, Registration $registration, Opportunity $appeal_phase): void
    {
        $parent_phase = $appeal_phase->parent;
        if (!$parent_phase) {
            return;
        }

        $next_main_phase = \OpportunityPhases\Module::getNextMainPhase($parent_phase);
        if (!$next_main_phase) {
            return;
        }

        $parent_registration = $app->repo('Registration')->findOneBy([
            'opportunity' => $parent_phase,
            'number' => $registration->number,
        ]);

        if ($parent_registration) {
            $next_main_phase->enqueueRegistrationSync([$parent_registration]);
        }
    }

    /**
     * Envia e-mail para o proponente e gestores da oportunidade
     *
     * @param Opportunity $opportunity
     * @param Registration $registration
     * @param string|null $email
     * @param string $recipientType
     */
    function sendEmail(Opportunity $opportunity, Registration $registration, ?string $email, string $recipientType = 'manager') {
        if(!$this->config['sendMailNotification.opportunityAppealPhase']) {
            return;
        }

        $app = App::i();

        if (!$email) {
            return;
        }
       
        $template = "opportunityappealphase/appeal-phase.html";
        $appeal_phase = $registration->opportunity;
        $original_opportunity = $appeal_phase->parent ?: $opportunity;
        $is_evaluator = $recipientType === 'evaluator';

        $subject = $is_evaluator ? sprintf(i::__("Aviso sobre uma nova avaliação de recurso em %s"), $appeal_phase->name) : sprintf(i::__("Aviso sobre um novo recurso em %s"), $appeal_phase->name);
        $message = $is_evaluator ? sprintf(i::__("Um novo recurso para avaliação foi gerado em %s"), $appeal_phase->name) : sprintf(i::__("Uma nova solicitação de recurso foi feita em %s"), $appeal_phase->name);
        
        $params = [
            "siteName" => $app->siteName,
            "message" => $message,
            "requesterName" => $registration->owner->name,
            "registrationId" => $registration->id,
            "registrationNumber" => $registration->number,
            "registrationUrl" => $registration->singleUrl,
            "opportunityName" => $original_opportunity->name,
            "opportunityUrl" => $original_opportunity->singleUrl,
            "phaseName" => $appeal_phase->name,
            "phaseUrl" => $appeal_phase->singleUrl,
            "isEvaluator" => $is_evaluator,
            "isProponent" => $recipientType === 'proponent',
            "isManager" => $recipientType === 'manager',
        ];
        $email_params = [
            "from" => $app->config["mailer.from"],
            "to" => $email,
            "subject" => $subject,
            "body" => $app->renderMustacheTemplate($template, $params)
        ];
        $app->createAndSendMailMessage($email_params);
    }
    /**
     * Envia e-mail para o proponente sobre a alteração de status
     *
     * @param Opportunity $opportunity
     * @param Registration $registration
     */
    function sendMailNewStatus(Opportunity $opportunity, Registration $registration) {
        if(!$this->config['sendMailNotification.opportunityAppealPhase']) {
            return;
        }

        $app = App::i();

        $template = "opportunityappealphase/update-status.html";
        $original_opportunity = $opportunity->parent ?: $opportunity;
        $params = [
            "siteName" => $app->siteName,
            "user" => $registration->owner->name,
            "opportunityTitle" => $original_opportunity->name,
            "opportunityUrl" => $original_opportunity->singleUrl,
            "phaseTitle" => $opportunity->name,
            "registrationId" => $registration->id,
            "registrationNumber" => $registration->number,
            "registrationUrl" => $registration->singleUrl,
            "statusTitle" => $registration->getStatusNameById($registration->status),
        ];
        $email_params = [
            "from" => $app->config["mailer.from"],
            "to" => ($registration->owner->emailPrivado ??
                        $registration->owner->emailPublico ??
                        $registration->ownerUser->email),
            "subject" => sprintf(i::__("Aviso sobre a mudança do seu status no(a) " .
                            "%s"),
                            $opportunity->name),
            "body" => $app->renderMustacheTemplate($template, $params)
        ];
        if (!isset($email_params["to"])) {
            return;
        }
        $app->createAndSendMailMessage($email_params);
    }

    /**
     * Envia notificação do sistema para o proponente e gestores da oportunidade
     *
     * @param Opportunity $opportunity
     * @param $recipient
     * @param bool $evaluator
     */
    function sendSystemNotification(Opportunity $opportunity, $recipient, $evaluator = false) {
        $message = $evaluator ? sprintf(i::__('Um novo recurso para avaliação foi gerado em %s'), $opportunity->name) : sprintf(i::__('Uma nova solicitação de recurso foi feita em %s'), $opportunity->name);

        $notification = new Notification;
        $notification->user = $recipient->ownerUser;
        $notification->message = $message;
        $notification->save(true);
    }
    
    /**
     * Envia notificação do sistema para o proponente sobre a alteração de status
     *
     * @param Opportunity $opportunity
     * @param $recipient
     */
    function sendNotificationNewStatus(Opportunity $opportunity, $recipient) {
        $message = sprintf(i::__('O status da sua inscrição na fase de recurso %s foi alterado.'), $opportunity->name);

        $notification = new Notification;
        $notification->user = $recipient->ownerUser;
        $notification->message = $message;
        $notification->save(true);
    }
}
