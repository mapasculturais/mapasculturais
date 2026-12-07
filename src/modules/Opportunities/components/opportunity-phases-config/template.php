<?php
/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    mc-card
    mc-stepper-vertical
    opportunity-create-data-collect-phase
    opportunity-create-evaluation-phase
    opportunity-create-execution-phase
    opportunity-create-reporting-phase
    opportunity-phase-config-data-collection
    opportunity-phase-config-evaluation
    opportunity-phase-config-results
');
?>
<mc-stepper-vertical class="opportunity-phases-config" :items="phases" allow-multiple>
    <template #header-title="{index, item}">
        <div class="stepper-header__content opportunity-phases-config__content">
            <div class="info opportunity-phases-config__info">
                <h3 v-if="index" class="info__title">{{item.name}}</h3>
                <h3 v-if="!index" class="info__title"><?= i::__('Período de inscrição') ?></h3>
                <div v-if="!item.isLastPhase" class="info__type">
                    <span class="title"> 
                        <?= i::__('Tipo') ?>: 
                        <template v-if="item.__objectType == 'opportunity' && !item.isLastPhase">
                            <span v-if="item.isReportingPhase" class="type"><?= i::__('Prestação de informações') ?></span>
                            <span v-else-if="item.isExecutionPhase" class="type"><?= i::__('Fase de Execução') ?></span>
                            <span v-else class="type"><?= i::__('Coleta de dados') ?></span>
                        </template>
                        <span v-else-if="item.__objectType == 'evaluationmethodconfiguration'" class="type">{{item.type.name}}</span>
                    </span>
                    <span v-if="item.__objectType == 'evaluationmethodconfiguration' && item.type.id == 'technical'"> <?php $this->info('editais-oportunidades -> avaliacao-tecnica -> avaliacao-tecnica') ?> </span>
                </div>
            </div>

            <div class="dates opportunity-phases-config__dates">
                <div v-if="!item.isLastPhase" class="date">
                    <div class="date__title"> <?= i::__('Data de início') ?> </div>
                    <div v-if="item.registrationFrom" class="date__content">{{item.registrationFrom.date('2-digit year')}} {{item.registrationFrom.time('numeric')}}</div>
                    <div v-if="item.evaluationFrom" class="date__content">{{item.evaluationFrom.date('2-digit year')}} {{item.evaluationFrom.time('numeric')}}</div>
                </div>
                <div v-if="!item.isLastPhase && (!firstPhase?.isContinuousFlow || firstPhase?.hasEndDate)" class="date">
                    <div class="date__title"> <?= i::__('Data final') ?> </div>
                    <div v-if="item.registrationTo" class="date__content">{{item.registrationTo.date('2-digit year')}} {{item.registrationTo.time('numeric')}}</div>
                    <div v-if="item.evaluationTo" class="date__content">{{item.evaluationTo.date('2-digit year')}} {{item.evaluationTo.time('numeric')}}</div>
                </div>
                <div v-if="showPublishTimestamp(item) && (!firstPhase?.isContinuousFlow || (firstPhase?.isContinuousFlow && firstPhase?.hasEndDate))" class="date">
                    <div class="date__title"> <?= i::__('Data publicação') ?> </div>
                    <div class="date__content">{{publishTimestamp(item)?.date('2-digit year')}} {{publishTimestamp(item)?.time('numeric')}}</div>
                </div>
            </div>
        </div>
    </template>
    <template #default="{index, item}">
        <!-- fase de coleta de dados -->
        <template v-if="item.__objectType == 'opportunity' && !item.isLastPhase">
            <mc-card><opportunity-phase-config-data-collection :phases="phases" :phase="item"></opportunity-phase-config-data-collection></mc-card>
        </template>

        <!-- fase de avaliação -->
        <template v-if="item.__objectType == 'evaluationmethodconfiguration'">
            <opportunity-phase-config-evaluation :phases="phases" :phase="item" :tab="tab"></opportunity-phase-config-evaluation>
        </template>

        <!-- fase de publicação de resultado -->
        <template v-if="item.isLastPhase">
            <opportunity-phase-config-results :phases="phases" :phase="item" :tab="tab"></opportunity-phase-config-results>
        </template>
    </template>
    <template #after-li="{index, item, step}">
        <!--
            Mini card de recurso (#149/#154): exibido na visão colapsada
            (step inativo) tanto no item da fase de avaliação (dados em
            item.opportunity.appealPhase) quanto no item da fase final de
            publicação quando o recurso está anexado direto nela (dados em
            item.appealPhase) — ver appealPhaseOf() no script.js. Na fase
            final este bloco fica posicionado ANTES do mini card do termo
            de execução, garantindo a ordem visual: recurso acima, termo
            abaixo, sob o mesmo cabeçalho "Publicação final do resultado".
        -->
        <div v-if="!step?.active && appealPhaseOf(item)" class="appeal-phase-info">
           <div class="data-collection">
                <div>
                    <small><strong><?= i::__("Recurso") ?></strong></small>
                </div>
                <div class="data-collection-dates">
                    <small>
                        {{appealPhaseOf(item)?.registrationFrom?.date('2-digit year')}} {{appealPhaseOf(item)?.registrationFrom?.time('numeric')}}
                    </small>
                    <small><strong><?= i::__("à") ?></strong></small>
                    <small>
                        {{appealPhaseOf(item)?.registrationTo?.date('2-digit year')}} {{appealPhaseOf(item)?.registrationTo?.time('numeric')}}
                    </small>
                </div>
           </div>

           <div v-if="appealPhaseOf(item)?.evaluationMethodConfiguration?.evaluationFrom" class="evaluation">
                <div>
                    <small><strong><?= i::__("Avaliação do recurso") ?></strong></small>
                </div>
                <div class="evaluation-dates">
                    <small>
                        {{appealPhaseOf(item)?.evaluationMethodConfiguration?.evaluationFrom?.date('2-digit year')}} {{appealPhaseOf(item)?.evaluationMethodConfiguration?.evaluationFrom?.time('numeric')}}
                    </small>
                    <small><strong><?= i::__("à") ?></strong></small>
                    <small>
                        {{appealPhaseOf(item)?.evaluationMethodConfiguration?.evaluationTo?.date('2-digit year')}} {{appealPhaseOf(item)?.evaluationMethodConfiguration?.evaluationTo?.time('numeric')}}
                    </small>
                </div>
           </div>
        </div>

        <!--
            Mini card do termo de execução (#154): espelha o mini card de
            recurso acima (mesmas classes/estilo), exibido na visão colapsada
            da fase final de publicação quando a exigência está ativa. Fica
            posicionado DEPOIS do mini card de recurso no slot, garantindo a
            ordem: fase → mini card recurso → mini card termo. Os metadados
            executionTerm* chegam no simplify das fases via hook
            module(OpportunityPhases).dataCollectionPhaseData (módulo
            ExecutionTerm) e viram McDate no populate da Entity (type
            datetime), assim como registrationFrom/evaluationFrom.
        -->
        <div v-if="!step?.active && item.isLastPhase && item.executionTermRequired" class="appeal-phase-info">
           <div class="data-collection">
                <div>
                    <small><strong><?= i::__("Termo de execução") ?></strong></small>
                </div>
                <div class="data-collection-dates">
                    <small>
                        {{item?.executionTermWindowOpen?.date('2-digit year')}} {{item?.executionTermWindowOpen?.time('numeric')}}
                    </small>
                    <small><strong><?= i::__("à") ?></strong></small>
                    <small>
                        {{item?.executionTermWindowClose?.date('2-digit year')}} {{item?.executionTermWindowClose?.time('numeric')}}
                    </small>
                </div>
           </div>
        </div>

        <template v-if="phases[index + 1]?.isLastPhase">
            <div v-if="showButtons() && entity.registrationFrom && entity.registrationTo" class="add-phase grid-12">
                <div class="add-phase__evaluation col-12">
                    <opportunity-create-evaluation-phase :opportunity="entity" :previousPhase="item" :lastPhase="phases[index+1]" @create="addInPhases"></opportunity-create-evaluation-phase>
                </div>
                <p><label class="col-12"><?= i::__("ou") ?></label></p>
                <div class="col-12">
                    <opportunity-create-data-collect-phase :opportunity="entity" :previousPhase="item" :lastPhase="phases[index+1]" @create="addInPhases"></opportunity-create-data-collect-phase>
                </div>
            </div>
            
            <mc-alert v-if="!entity.registrationFrom && !entity.registrationTo" type="warning">
                <p><small class="required"><?= i::__("A data e hora da 'Coleta de dados' precisa estar preenchida para adicionar novas fases.") ?></small></p>
            </mc-alert>

            <mc-alert v-if="firstPhase?.isContinuousFlow && firstPhase?.hasEndDate && !lastPhase?.publishTimestamp" type="warning">
                <p><small class="required"><?= i::__("A data e hora da 'Publicação final' precisa estar preenchida para adicionar novas fases.") ?></small></p>
            </mc-alert>
                
            <div v-if="!showButtons()" class="info-message helper">
                <mc-icon name="exclamation"></mc-icon>
                <?= i::__('Não se pode criar novas fases após a publicação do resultado final') ?>
            </div>
        </template>

        <template v-else-if="index === phases.length - 1">
            <div class="add-phase grid-12">
                <div class="col-12" v-if="!hasExecutionPhase">
                    <mc-alert v-if="!firstPhase?.isContinuousFlow && !lastPhase?.publishTimestamp" type="warning">
                        <p><small class="required"><?= i::__("A data e hora da 'Publicação final' precisa estar preenchida para adicionar a fase de execução.") ?></small></p>
                    </mc-alert>

                    <opportunity-create-execution-phase v-if="!firstPhase?.isContinuousFlow && lastPhase?.publishTimestamp" :opportunity="entity" @create="addExecutionPhases"></opportunity-create-execution-phase>
                </div>

                <div class="col-12" v-if="!finalReportingPhase">
                    <mc-alert v-if="!firstPhase?.isContinuousFlow && !lastPhase?.publishTimestamp" type="warning">
                        <p><small class="required"><?= i::__("A data e hora da 'Publicação final' precisa estar preenchida para adicionar novas fases de prestação de informações.") ?></small></p>
                    </mc-alert>

                    <opportunity-create-reporting-phase v-if="!firstPhase?.isContinuousFlow && lastPhase?.publishTimestamp" :opportunity="entity" @create="addReportingPhases"></opportunity-create-reporting-phase>
                </div>
            </div>
        </template>
    </template>
</mc-stepper-vertical>