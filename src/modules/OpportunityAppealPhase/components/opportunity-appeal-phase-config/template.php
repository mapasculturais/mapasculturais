<?php

/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    entity-field
    fields-visible-evaluators
    mc-accordion
    mc-icon
    mc-link
    opportunity-committee-groups
    opportunity-phase-config-status
    opportunity-phase-list-evaluation
    opportunity-phase-publish-date-config
    opportunity-phase-status
');
?>

<div v-show="entity || tab !== 'config'" class="opportunity-appeal-phase-config col-12">
    <h3 v-if="tab === 'config' && entity" class="opportunity-appeal-phase-config__title bold"><?= i::__("Etapa de recurso") ?></h3>
    <div v-if="entity" class="opportunity-appeal-phase-config__appeals">
        <mc-accordion :withText="true">
            <template #title>
                <div class="opportunity-appeal-phase-config__title">
                    <h3 class="bold"><?= i::__('Recurso') ?></h3>
                    <div class="info__type">
                        <span class="title">
                            <?= i::__('Tipo') ?>:
                            <span class="type"><?= i::__('Coleta de dados') ?></span>
                        </span>
                    </div>
                </div>
                <div class="dates opportunity-appeal-phase-config__dates">
                    <div class="date">
                        <h6 class="date__title"> <?= i::__('Data de início') ?> </h6>
                        <h4 class="date__content">{{ entity?.registrationFrom?.date('numeric year') }}  {{ entity?.registrationFrom?.time('numeric') }}</h4>
                    </div>
                    <div v-if="(!firstPhase?.isContinuousFlow || firstPhase?.hasEndDate)" class="date">
                        <h6 class="date__title"> <?= i::__('Data final') ?> </h6>
                        <h4 class="date__content">{{ entity?.registrationTo?.date('numeric year') }} {{ entity?.registrationTo?.time('numeric') }}</h4>
                    </div>
                </div>
            </template>
            <template #icon>
            </template>
            <template #content v-if="tab === 'config'">
                <div class="opportunity-appeal-phase-config__content-title">
                    <h3 class="bold"><?= i::__('Configuração da fase') ?></h3>
                </div>
                <div class="opportunity-appeal-phase-config__config-button">
                    <mc-link :entity="entity" route="formBuilder" class="button button--icon button--primary button--md"> 
                        <?= i::__('Configurar formulário') ?> 
                        <mc-icon name="external" size="sm"></mc-icon>
                    </mc-link>
                </div>
            </template>

            <template #content v-if="tab === 'registrations'">
                <opportunity-phase-status :entity="phase.appealPhase" :phases="phases" :tab="tab" :main-phase-only="false" hide-publish></opportunity-phase-status>
            </template>
        </mc-accordion>

        <mc-accordion :withText="true">
            <template #title>
                <div class="opportunity-appeal-phase-config__title">
                    <h3 class="bold"><?= i::__('Resposta do recurso') ?></h3>
                    <div class="info__type">
                        <span class="title">
                            <?= i::__('Tipo') ?>:
                            <span class="type"><?= i::__('Avaliação contínua') ?></span>
                        </span>
                    </div>
                </div>
                <div class="dates opportunity-appeal-phase-config__dates">
                    <div class="date">
                        <h6 class="date__title"> <?= i::__('Data de início') ?> </h6>
                        <h4 class="date__content">{{ entity.evaluationMethodConfiguration?.evaluationFrom?.date('numeric year') }}  {{ entity.evaluationMethodConfiguration?.evaluationFrom?.time('numeric') }}</h4>
                    </div>
                    <div v-if="(!firstPhase?.isContinuousFlow || firstPhase?.hasEndDate)" class="date">
                        <h6 class="date__title"> <?= i::__('Data final') ?> </h6>
                        <h4 class="date__content">{{ entity.evaluationMethodConfiguration?.evaluationTo?.date('numeric year') }}  {{ entity.evaluationMethodConfiguration?.evaluationTo?.time('numeric') }}</h4>
                    </div>
                </div>
            </template>
            <template #icon>
            </template>

            <template #content v-if="tab === 'config'">
                <div class="opportunity-appeal-phase-config__content-title">
                    <h3 class="bold"><?= i::__('Configuração da fase') ?></h3>
                </div>
                <div class="opportunity-appeal-phase-config__checkboxes field">
                    <entity-field :entity="entity" hide-required  :editable="true" prop="allow_proponent_response" :autosave="3000"></entity-field>
                    <entity-field :entity="entity" type="checkbox" hide-required :editable="true" prop="showPreviousPhaseEvaluationDetails" :autosave="3000"></entity-field>
                    <entity-field :entity="entity" type="checkbox" hide-required :editable="true" prop="appealPhaseAffectsSync" :autosave="3000"></entity-field>
                </div> 

                <mc-alert v-if="entity.appealPhaseAffectsSync" type="warning" class="entity-owner-pending">
                    <div>
                        <?= i::__('Ao ativar a função <strong>Sincronizar inscrições para fase seguinte</strong>, o recurso afetará o avanço das inscrições entre fases. Inscrições selecionadas que abrirem recurso serão retiradas das fases seguintes até a análise. Inscrições não selecionadas só avançarão se o recurso for deferido.') ?>
                    </div>
                </mc-alert>

                <mc-alert v-if="entity.allow_proponent_response" type="warning" class="entity-owner-pending">
                    <div>
                        <?= i::__('Ao habilitar esta função, o resultado das avaliações ficará disponível para consulta mesmo antes da divulgação oficial do resultado da fase') ?>
                    </div>
                </mc-alert>

                <div class="opportunity-appeal-phase-config__add-evaluation-committee">
                    <opportunity-committee-groups :entity="entity.evaluationMethodConfiguration"></opportunity-committee-groups>
                </div>

                <section class="evaluation-section col-12">
                    <fields-visible-evaluators :entity="entity.evaluationMethodConfiguration"></fields-visible-evaluators>
                </section>

                <opportunity-phase-config-status :phase="entity"></opportunity-phase-config-status>

                <opportunity-phase-publish-date-config :phase="entity" :phases="phases" hide-description hide-button></opportunity-phase-publish-date-config>

                <div v-if="entity.evaluationMethodConfiguration?.evaluateSelfApplication">
                    <entity-field :entity="entity.evaluationMethodConfiguration" type="checkbox" prop="autoApplicationAllowed" label="<?php i::esc_attr_e('Autoaplicação de resultados')?>" :autosave="300" classes="col-12 sm:col-12"></entity-field>
                </div>
            </template>

            <template #content v-if="tab === 'registrations'">
                <opportunity-phase-list-evaluation :entity="phase.appealPhase.evaluationMethodConfiguration" :phases="phases" :tab="tab" :main-phase-only="false"></opportunity-phase-list-evaluation>
            </template>
        </mc-accordion>
    </div>

</div>
