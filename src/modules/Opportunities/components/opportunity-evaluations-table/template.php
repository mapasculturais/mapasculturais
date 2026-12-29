<?php

/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;
use OpportunityAppealPhase\AppealReview\ResultFormatter;
use SealExemption\SealExemptionService;

$this->layout = 'entity';

$opportunity = $this->getOpportunityFromEntity($entity);
$has_seal_exemption_config = SealExemptionService::hasActiveConfig(
    $opportunity->evaluationMethodConfiguration?->sealExemptionConfig
);
// F4 (#20): colunas de nota por slot visíveis por padrão (CA-11).
// R06 (#131) — CA-18: "Diferença" só no método técnico (o da fase principal,
// quando o contexto é a fase de recurso).
$has_appeal_reviews = ResultFormatter::opportunityHasAppealReviews($opportunity);
$show_score_difference = $has_appeal_reviews && ResultFormatter::showDifference(ResultFormatter::methodForOpportunity($opportunity));
$score_fields = $has_appeal_reviews ? ", 'originalScore', 'correctedScore'" : '';
$difference_field = $show_score_difference ? ", 'scoreDifference'" : '';
$required_fields = 'number,committeeSequentialNumber,valuerUserId,valuerAgentId,evaluator,result,status,delete';
$visible_fields = "['agent', 'number', 'committeeSequentialNumber', 'valuerUserId', 'valuerAgentId', 'evaluator', 'result'{$score_fields}{$difference_field}, 'status', 'coletivo', 'goalStatuses']";
if ($has_seal_exemption_config) {
    $required_fields = 'number,committeeSequentialNumber,valuerUserId,valuerAgentId,evaluator,result,status,sealExemptionStatus,sealExemptionTimestamp,delete';
    $visible_fields = "['agent', 'number', 'committeeSequentialNumber', 'valuerUserId', 'valuerAgentId', 'evaluator', 'result'{$score_fields}{$difference_field}, 'status', 'sealExemption', 'coletivo', 'goalStatuses']";
}

$this->import('
    mc-export-spreadsheet
    mc-status
    entity-table
    mc-modal
')
?>
<div :class="['opportunity-evaluations-table', 'grid-12', classes]">

    <template v-if="!isFuture()">
        <div class="col-12">
            <entity-table controller="opportunity" show-index :select="defaultSelect" :raw-processor="rawProcessor" :identifier="identifier" endpoint="findEvaluations" type="registration" :headers="headers" :phase="phase" :columns-config-entity="phase.opportunity || phase" required="<?= $required_fields ?>" :visible="<?= $visible_fields ?>" :query="query" :limit="100" @clear-filters="clearFilters" @remove-filter="removeFilter($event)" :filtersDictComplement="filtersDictComplement">
                <template #title>
                    <h2 v-if="isPast()"><?= i::__("As avaliações já estão encerradas") ?></h2>
                    <h2 v-if="isHappening()"><?= i::__("As avaliações estão em andamento") ?></h2>
                    <h2 v-if="isFuture()"><?= i::__("As avaliações ainda não iniciaram") ?></h2>
                </template>

                <template #searchKeyword='{query}'>
                    <textarea ref="search" v-model="this.query['registration:@keyword']" rows="1" placeholder="<?= i::__('Pesquisa por palavra-chave separados por ;') ?>" class="entity-table__search-input"></textarea>
                    
                    <button @click="keyword(entities)" class="entity-table__search-button">
                        <mc-icon name="search"></mc-icon>
                    </button>
                </template>

                <template #actions="{entities,filters,spreadsheetQuery}">
                    <div class="opportunity-evaluations-table__actions">
                        <h4 class="bold"><?= i::__('Ações:') ?></h4>
                        
                        <div class="opportunity-evaluations-table__actions">
                            <div>
                                <mc-link 
                                    :entity="phase.opportunity" 
                                    route="sendEvaluations" 
                                    :class="{
                                                'button button--primary-outline': canSee('sendUserEvaluations') && user == global.auth.user.id,
                                                'button disabled button--primary-outline': !(canSee('sendUserEvaluations') && user == global.auth.user.id)
                                            }"
                                    :param="phase.opportunity.id"><?= i::__("Enviar avaliações") ?></mc-link>
                            </div>
                            <div v-if="user == 'all'">
                                <mc-export-spreadsheet :owner="phase.opportunity" endpoint="evaluations" :params="{entityType: 'registrationEvaluation', '@select': exportSelect(spreadsheetQuery), query}" group="evaluations-spreadsheets"></mc-export-spreadsheet>
                            </div>
                        </div>
                    </div>
                </template>

                <template #filters="{entities,filters}">
                    <div class="opportunity-evaluations-table__filters grid-12">

                        <div v-if="showEvaluatorFilter" :class="showEvaluatorFilter ? 'col-3' : 'col-4'">
                            <mc-select :options="evaluationsFiltersOptions" v-model:default-value="evaluatiorFilter" @change-option="filterByEvaluator($event, entities)" placeholder="<?= i::__("Avaliador") ?>" hide-filters></mc-select>
                        </div>

                        <div :class="showEvaluatorFilter ? 'col-3' : 'col-4'">
                            <mc-select :options="status" v-model:default-value="selectedStatus" @change-option="filterByStatus($event, entities)" placeholder="<?= i::__("Estado da avaliação") ?>" hide-filters></mc-select>
                        </div>

                        <div v-if="hasControl && hasSealExemptionConfig" class="col-3">
                            <mc-select :options="sealExemptionStatusOptions" v-model:default-value="sealExemptionFilter" @change-option="filterBySealExemption($event, entities)" placeholder="<?= i::__("Isenção por selos") ?>" hide-filters></mc-select>
                        </div>

                        <div class="field" :class="showEvaluatorFilter ? 'col-3' : 'col-4'">
                            <datepicker 
                                teleport
                                v-model="firstDate" 
                                :format="dateFormat" 
                                :locale="locale" 
                                :text-input-options="{'format': 'dd/MM/yyyy'}" 
                                :weekStart="0" 
                                :enable-time-picker=false
                                text-input autoApply>
                                <template #dp-input="{ value, onBlur, onInput, onEnter, onTab, onClear }">
                                    <input type="text" data-maska="##/##/####" :value="value" maxlength="10" @input="onChange($event, onInput, entities)" @blur="onBlur" @keydown.enter="onEnter" @keydown.tab="onTab" v-maska placeholder="<?= i::esc_attr__('Data inicial') ?>">
                                </template>
                            </datepicker>
                        </div>

                        <div class="field" :class="showEvaluatorFilter ? 'col-3' : 'col-4'">
                            <datepicker 
                                teleport
                                v-model="lastDate" 
                                :format="dateFormat" 
                                :locale="locale" 
                                :text-input-options="{'format': 'dd/MM/yyyy'}" 
                                :weekStart="0" 
                                :enable-time-picker=false
                                text-input autoApply>
                                <template #dp-input="{ value, onBlur, onInput, onEnter, onTab, onClear }">
                                    <input type="text" data-maska="##/##/####" :value="value" maxlength="10" @input="onChange($event, onInput, entities)" @blur="onBlur" @keydown.enter="onEnter" @keydown.tab="onTab" v-maska placeholder="<?= i::esc_attr__('Data final') ?>">
                                </template>
                            </datepicker>
                        </div>
                    </div>
                </template>

                <template #number="{entity}">
                    <a :href="createUrl(entity)">{{entity.number}}</a>
                </template>

                <template #committeeSequentialNumber="{entity}">
                    <span v-if="entity.valuer?.committeeSequentialNumber">#{{ entity.valuer.committeeSequentialNumber }}</span>
                    <span v-else>-</span>
                </template>

                <template #valuerUserId="{entity}">
                    {{ entity.valuer?.user ?? '-' }}
                </template>

                <template #valuerAgentId="{entity}">
                    {{ entity.valuer?.id ?? '-' }}
                </template>

                <template #result="{entity}">
                    {{getResultString(entity)}}
                </template>

                <!-- F4 (#20) — CA-11: nota original/corrigida/diferença por slot -->
                <template #originalScore="{entity}">
                    {{ formatScoreColumn(entity.evaluation?.originalScore) }}
                </template>

                <template #correctedScore="{entity}">
                    {{ formatScoreColumn(entity.evaluation?.correctedScore) }}
                </template>

                <template #scoreDifference="{entity}">
                    <span
                        v-if="entity.evaluation?.scoreDifference !== null && entity.evaluation?.scoreDifference !== undefined"
                        class="semibold"
                        :class="entity.evaluation.scoreDifference > 0
                            ? 'success__color'
                            : (entity.evaluation.scoreDifference < 0 ? 'danger__color' : '')">
                        {{ formatScoreColumn(entity.evaluation.scoreDifference) }}
                    </span>
                    <span v-else>-</span>
                </template>

                <template #coletivo="{entity}">
                    <span v-if="entity.agentsData?.coletivo?.name">{{entity.agentsData?.coletivo?.name}}</span>
                    <span v-if="!entity.agentsData?.coletivo?.name"><?= i::__("Não informado") ?></span>
                </template>

                <template #status="{entity}">
                    <mc-status :status-name="getStatus(entity)"></mc-status>
                </template>

                <template #sealExemption="{entity}">
                    <span
                        v-if="entity.sealExemptionStatus === 'granted'"
                        class="seal-exemption-badge seal-exemption-badge--granted"
                        v-tooltip="sealExemptionTooltip(entity)"
                    >
                        <mc-icon name="circle-checked"></mc-icon>
                        <span class="seal-exemption-badge__label"><?= i::__('Dispensada por selos') ?></span>
                    </span>
                    <span
                        v-else-if="entity.sealExemptionStatus === 'agent_missing'"
                        class="seal-exemption-badge seal-exemption-badge--warning"
                        v-tooltip="text('semAgenteTooltip')"
                    >
                        <mc-icon name="exclamation"></mc-icon>
                        <?= i::__('Sem agente') ?>
                    </span>
                    <span v-else class="seal-exemption-badge seal-exemption-badge--not-granted">
                        <?= i::__('Não isenta') ?>
                    </span>
                </template>

                <template #goalStatuses="{entity}">
                    <a v-if="entity.goalStatuses" :href="entity.singleUrl + '#ficha'" class="entity-table__goals">{{entity.goalStatuses['10']}}/{{entity.goalStatuses.numGoals}} <?= i::__('concluídas') ?></a>
                </template>

                <template #appliedPointReward="{entity}">
                    <template v-if="entity.appliedPointReward && entity.appliedPointReward.raw != null">
                        <div class="entity-table__applied-point-reward">
                            <template v-if="entity.appliedPointReward.type === 'fixed'">
                                <span v-if="entity.appliedPointReward.fixed > 0">+{{ entity.appliedPointReward.fixed }} <?= i::__('pt(s)') ?></span>
                                <span v-else>&nbsp;</span>
                            </template>
                            <template v-else>
                                <span v-if="entity.appliedPointReward.percentage > 0">{{ entity.appliedPointReward.percentage }}%</span>
                                <span v-else>&nbsp;</span>
                            </template>
                        </div>
                    </template>
                    <span v-else>&nbsp;</span>
                </template>

                <template #delete="{entity, refresh}">
                    <mc-modal
                        v-if="canDeleteEvaluation(entity)"
                        classes="opportunity-evaluations-table__delete-modal"
                        :title="`<?= i::esc_attr__('Excluir avaliação') ?> ${entity.number}`">
                        <template #button="modal">
                            <button
                                @click="openDeleteModal(entity, refresh, modal)"
                                class="button button--icon button--text-danger button--sm"
                                v-tooltip="'<?= i::__('Excluir avaliação') ?>'">
                                <mc-icon name="trash"></mc-icon>
                            </button>
                        </template>

                        <div class="opportunity-evaluations-table__delete-modal-content">
                            <div class="opportunity-evaluations-table__delete-modal-description">
                                <p v-if="entity.evaluation && (entity.evaluation.status === 0 || entity.evaluation.status === 1 || entity.evaluation.status === 2)">
                                    <span class="bold"><?= i::__('Excluir avaliação') ?>:</span>
                                    <?= i::__('remove apenas o registro da avaliação selecionada.') ?>
                                </p>

                                <p>
                                    <span class="bold"><?= i::__('Excluir avaliação e avaliador') ?>:</span>
                                    <?= i::__('remove também o avaliador vinculado NESTA AVALIAÇÃO.') ?>
                                </p>

                                <p class="semibold"><?= i::__('Após confirmar, a ação não pode ser desfeita.') ?></p>
                            </div>
                        </div>

                        <template #actions="{close}">
                            <button class="button button--sm button--primary-outline" @click="cancelDelete(close)">
                                <?= i::__('Cancelar') ?>
                            </button>

                            <button v-if="entity.evaluation && (entity.evaluation.status === 0 || entity.evaluation.status === 1 || entity.evaluation.status === 2)" class="button button--sm button--secondary" @click="confirmDeleteEvaluation(close)">
                                <?= i::__('Excluir avaliação') ?>
                            </button>

                            <button class="button button--sm button--secondary" @click="confirmDeleteEvaluationAndValuer(close)">
                                <?= i::__('Excluir avaliação e avaliador') ?>
                            </button>
                        </template>
                    </mc-modal>
                </template>

                <template #icon-text="popover">
                    <button class="agent-table__button button button--icon button--primary button--sm">
                        <?= i::__('Selecionar dados') ?>
                    </button>
                </template>
            </entity-table>
        </div>
    </template>
</div>
