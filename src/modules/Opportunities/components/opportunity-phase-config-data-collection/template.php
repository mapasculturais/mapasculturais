<?php
/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    entity-field
    mc-accordion
    mc-confirm-button
    opportunity-phase-dates-block
    opportunity-phase-publish-date-config
    opportunity-category
    opportunity-ranges-config
    opportunity-proponent-types
    opportunity-phase-config-status
    opportunity-appeal-phase-config
    seals-certifier
');
?>
    <div class="opportunity-data-collection grid-12">
        <?php $this->applyTemplateHook('opportunity-data-collection-config','before')?>
        <entity-field v-if="!phase.isFirstPhase" :entity="phase" prop="name" :autosave="3000" classes="col-12 sm:col-12"></entity-field>
        <opportunity-phase-dates-block>
            <div class="grid-12 col-12">
                <?php $this->applyTemplateHook('opportunity-data-collection-config','begin')?>
                <entity-field :entity="phase" prop="registrationFrom" :autosave="3000" label="<?= i::esc_attr__('Data de início') ?>" :classes="publishDateInline ? 'col-4 sm:col-12' : 'col-6 sm:col-12'"></entity-field>
                <entity-field v-if="!firstPhase?.isContinuousFlow || firstPhase?.hasEndDate" :entity="phase" prop="registrationTo" :autosave="3000" label="<?= i::esc_attr__('Data do término') ?>" :classes="publishDateInline ? 'col-4 sm:col-12' : 'col-6 sm:col-12'"></entity-field>
                <opportunity-phase-publish-date-config v-if="nextPhase?.__objectType != 'evaluationmethodconfiguration'" :phase="phase" :phases="phases" show-only-dates hide-description hide-button useSealsCertification></opportunity-phase-publish-date-config>
                <entity-field v-if="phase.isFirstPhase" :entity="phase" prop="hidePhaseDates" type="checkbox" :autosave="3000" hide-required classes="col-12 sm:col-12">
                    <template #info>
                        <?php $this->info('editais-oportunidades -> configuracoes -> ocultar-datas-fases') ?>
                    </template>
                </entity-field>
                <entity-field v-if="phase.isReportingPhase" :entity="phase" prop="includesWorkPlan" classes="col-12"></entity-field>

                <div v-if="phase.isFirstPhase && firstPhase?.isContinuousFlow && !firstPhase?.hasEndDate" class="col-12 opportunity-data-collection__enable-end-date">
                    <mc-alert type="warning">
                        <p>{{ text('alerta fluxo continuo sem data final') }}</p>
                    </mc-alert>
                    <mc-confirm-button :message="text('confirmar habilitar data final')" @confirm="enableEndDate()">
                        <template #button="modal">
                            <button type="button" class="button button--primary-outline" :disabled="enablingEndDate" @click="modal.open()">
                                {{ text('habilitar data final das inscricoes') }}
                            </button>
                        </template>
                    </mc-confirm-button>
                </div>

                <?php $this->applyTemplateHook('opportunity-data-collection-config','end')?>
            </div>
        </opportunity-phase-dates-block>
        <!-- mc-accordion wraps the title slot in an h3 (mc-title): keep the title text in a span -->
        <div class="opportunity-data-collection__limits opportunity-phase-section col-12" v-if="phase.isFirstPhase">
            <mc-accordion :withText="true">
                <template #title>
                    <span class="bold"><?= i::__('Limites') ?></span>
                </template>
                <template #content>
                    <div class="opportunity-data-collection__fields">
                        <entity-field :entity="phase" prop="vacancies" :min="0" :autosave="3000" :classes="'field__limits'">
                            <template #info>
                                <?php $this->info('editais-oportunidades -> configuracoes -> total-vagas') ?>
                            </template>
                        </entity-field>
                        <entity-field :entity="phase" prop="totalResource" :min="0" :autosave="3000" :classes="'field__limits'">
                            <template #info>
                                <?php $this->info('editais-oportunidades -> configuracoes -> valor-total') ?>
                            </template>
                        </entity-field>
                        <entity-field :entity="phase" prop="registrationLimit" :min="0" :autosave="3000" :classes="'field__limits'">
                            <template #info>
                                <?php $this->info('editais-oportunidades -> configuracoes -> limite-inscricoes') ?>
                            </template>
                        </entity-field>
                        <entity-field :entity="phase" prop="registrationLimitPerOwner" :min="0" :autosave="3000" :classes="'field__limits'">
                            <template #info>
                                <?php $this->info('editais-oportunidades -> configuracoes -> limite-inscritos-por-agente') ?>
                            </template>
                        </entity-field>
                    </div>
                    <?php $this->applyTemplateHook('opportunity-data-collection-config','end')?>
                </template>
            </mc-accordion>
        </div>

        <div class="col-12 opportunity-data-collection__category-section opportunity-phase-section">
            <mc-accordion v-if="phase.isFirstPhase" :withText="true">
                <template #title>
                    <span class="bold opportunity-phase-section__title">
                        <?= i::__("Categorias do edital") ?>
                        <?php $this->info('editais-oportunidades -> configuracoes -> categorias-edital') ?>
                    </span>
                </template>
                <template #content>
                    <opportunity-category :entity="phase"></opportunity-category>
                </template>
            </mc-accordion>
        </div>

        <div class="col-12 opportunity-data-collection__proponent-types opportunity-phase-section" v-if="phase.isFirstPhase">
            <mc-accordion :withText="true">
                <template #title>
                    <span class="bold"><?= i::__("Tipos do proponente") ?></span>
                </template>
                <template #content>
                    <opportunity-proponent-types :entity="phase"></opportunity-proponent-types>
                </template>
            </mc-accordion>
        </div>

        <?php $this->applyTemplateHook('opportunity-data-collection-config','after')?>

        <div class="col-12 opportunity-data-collection__ranges opportunity-phase-section" v-if="phase.isFirstPhase">
            <mc-accordion :withText="true">
                <template #title>
                    <span class="bold opportunity-phase-section__title">
                        <?= i::__('Configuração de faixas/linhas') ?>
                        <?php $this->info('editais-oportunidades -> configuracoes -> faixas-linhas') ?>
                    </span>
                </template>
                <template #content>
                    <opportunity-ranges-config :entity="phase"></opportunity-ranges-config>
                </template>
            </mc-accordion>
        </div>

        <div class="col-12 sm:col-12">
            <?php $this->applyComponentHook('bottom') ?>
        </div>

        <?php $this->applyTemplateHook('opportunity-data-collection-config-form','before')?>
        <div class="col-12 grid-12 opportunity-data-collection__config-button">
            <?php $this->applyTemplateHook('opportunity-data-collection-config-form','begin')?>
            <mc-link :entity="phase" route='formBuilder' class="config-phase__info-button button--primary button col-6" icon="external" right-icon>
            <?= i::__("Configurar formulário") ?>
            </mc-link>
            <?php $this->applyTemplateHook('opportunity-data-collection-config-form','end')?>
        </div>
        <?php $this->applyTemplateHook('opportunity-data-collection-config-form',sufix: 'after')?>


        <template v-if="nextPhase?.__objectType != 'evaluationmethodconfiguration'">
            <div class="opportunity-data-collection__horizontal-line col-12 "></div>
            <div class="col-12 opportunity-data-collection__status opportunity-phase-section">
                <mc-accordion :withText="true">
                    <template #title>
                        <span class="bold"><?= i::__("Configuração de status") ?></span>
                    </template>
                    <template #content>
                        <opportunity-phase-config-status :phase="phase"></opportunity-phase-config-status>
                    </template>
                </mc-accordion>
            </div>
        </template>

        <template v-if="nextPhase?.__objectType != 'evaluationmethodconfiguration' && phase.publishedRegistrations">
            <div class="opportunity-data-collection__horizontal-line col-12 "></div>
            <div class="col-12 opportunity-data-collection__publish opportunity-phase-section">
                <mc-accordion :withText="true">
                    <template #title>
                        <span class="bold"><?= i::__("Publicação de Resultados") ?></span>
                    </template>
                    <template #content>
                        <!-- hide-title always on: the accordion title replaces the component's own title -->
                        <opportunity-phase-publish-date-config :phase="phase" :phases="phases" hide-title hide-dates hide-button hide-description useSealsCertification></opportunity-phase-publish-date-config>
                    </template>
                </mc-accordion>
            </div>
        </template>

        <template v-if="nextPhase?.__objectType != 'evaluationmethodconfiguration'">
            <div class="opportunity-data-collection__horizontal-line col-12 "></div>
            <seals-certifier :entity="firstPhase" :editable="seals.length > 0"></seals-certifier>
        </template>

        <div class="opportunity-data-collection__delete col-12" v-if="!phase.isLastPhase && !phase.isFirstPhase">
            <mc-confirm-button :message="confirmDeleteMessage" @confirm="deletePhase(phase, index)">
                <template #button="modal">
                    <button 
                        :class="['phase-delete__trash button button--text button--sm', {'disabled' : !canDelete}]" 
                        @click="modal.open()"
                        v-tooltip="deleteTooltip"
                    >
                        <div class="icon">
                            <mc-icon name="trash" class="secondary__color"></mc-icon> 
                        </div>
                        <h5 v-if="phase.isReportingPhase"><?= i::__("Excluir fase de prestação de informações") ?></h5>
                        <h5 v-else><?= i::__("Excluir fase de coleta de dados") ?></h5>
                    </button>
                </template>
                <template #message="message">
                    <div class="grid-12">
                        <div class="col-12">
                            <p>{{ confirmDeleteMessage }}</p>
                        </div>
                        <div class="col-12" v-if="hasRegistrations">
                            <mc-alert type="warning">
                                <strong><?= i::__('ATENÇÃO') ?>: </strong> 
                                <?= i::__('Esta fase possui inscrições realizadas. Não é possível excluir uma fase de coleta de dados que já possui inscrições.') ?>
                            </mc-alert>
                        </div>
                    </div>
                </template>
            </mc-confirm-button>
        </div>
    </div>
