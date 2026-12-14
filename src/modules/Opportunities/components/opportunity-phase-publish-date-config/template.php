<?php
/**
 * Two root nodes on purpose: the dates-only instance (showOnlyDates) renders bare grid items
 * (a fragment), while every other instance renders the single div.col-12 below. Keep no HTML
 * comment or element before the first root: dev builds keep comments, which would turn the
 * v-else branch into a fragment too and break attribute fallthrough on the legacy usages.
 *
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    entity-field
    mc-alert
    mc-confirm-button
    mc-link
');
?>
<template v-if="showOnlyDates">
    <template v-if="datesVisible">
        <entity-field v-if="!hideDatepicker" :key="publishTimestampFieldKey" :entity="phase" prop="publishTimestamp" :autosave="3000" @change="onPublishTimestampChange()" label="<?= i::esc_attr__('Data de publicação dos resultados') ?>" classes="col-4 sm:col-12 opportunity-phase-publish-date-config__date"></entity-field>
        <div v-if="hideDatepicker && phase.publishTimestamp" class="col-4 sm:col-12 msgpub-date">
            <h5 v-if="phase.autoPublish && hideCheckbox">
                <?= sprintf(
                        i::__("O resultado será publicado automaticamente no dia %s às %s"),
                        "{{phase.publishTimestamp.date('2-digit year')}}",
                        "{{phase.publishTimestamp.time('2-digit')}}"
                ) ?>
            </h5>
            <h5 v-else>
                <?= sprintf(
                        i::__("O resultado será publicado no dia %s às %s"),
                        "{{phase.publishTimestamp.date('2-digit year')}}",
                        "{{phase.publishTimestamp.time('2-digit')}}"
                ) ?>
            </h5>
        </div>
        <div v-else-if="hideDatepicker && hideCheckbox && phase.autoPublish" class="col-4 sm:col-12 msg-auto-pub">
            <h5 class="semibold"><?= i::__('O resultado será publicado automaticamente') ?></h5>
        </div>
        <entity-field v-if="!hideCheckbox" :entity="phase" prop="autoPublish" type="checkbox" :autosave="3000" :disabled="!phase.publishTimestamp || (!phase.autoPublish && isPublishTimestampPast)" hideRequired classes="col-4 sm:col-12 opportunity-phase-publish-date-config__checkbox"></entity-field>
        <mc-alert v-if="!hideDatepicker && publishTimestampPastError" class="col-12" type="danger">
            <?= i::__("Esse horário já passou. Escolha um horário no futuro, por exemplo:") ?>
            <button type="button" class="button button--primary-outline button--sm" @click="useSuggestedPublishDate()">
                <?= sprintf(i::__("Usar %s"), "{{suggestedPublishTime}}") ?>
            </button>
        </mc-alert>
        <mc-alert v-if="!hideCheckbox" class="col-12" type="warning">
            <?= sprintf(
                    i::__("Escolha um horário no futuro para agendar a publicação automática. Exemplo: agora são %s de %s, então escolha %s ou mais tarde."),
                    "{{exampleTimeNow}}",
                    "{{exampleDateNow}}",
                    "{{exampleTimePlusOne}}"
            ) ?>
        </mc-alert>
    </template>
</template>
<div v-else class="col-12">
    <div class="grid-12 opportunity-phase-publish-date-config">
        <!-- Two parts: the publication date (subtitle, date field, autoPublish and its alerts) and the actions (title, publish/unpublish buttons and the evaluation detail options) -->
        <h3 class="bold col-12" v-if="!hideTitle && (!hideDates || actionsVisible)">  <?= i::__("Publicação de Resultados") ?></h3>
        <div v-if="phase.publishedRegistrations && !firstPhase?.isContinuousFlow" class="published">
            <div class="col-4">
                <mc-confirm-button :message="text('despublicar')" @confirm="unpublishRegistration()">
                    <template #button="modal">
                        <button class="button button--primary-outline" @click="modal.open()">
                            <?= i::__("Despublicar") ?>
                        </button>
                    </template>
                </mc-confirm-button>
            </div>
        </div>

        <!-- Never renders empty: with hideDates it only holds the publish button -->
        <div v-if="acceptsPublishDate && (datesVisible || publishButtonVisible)" class="grid-12 col-12 notPublished opportunity-phase-publish-date-config__content">
            <div v-if="datesVisible" class="opportunity-phase-publish-date-config__left" :class="{ 'col-6': phase.appealPhase, 'col-4': !phase.appealPhase }">

                <entity-field v-if="!hideDatepicker" :key="publishTimestampFieldKey" :entity="phase" prop="publishTimestamp" :autosave="3000" @change="onPublishTimestampChange()" classes="col-4 opportunity-phase-publish-date-config__date"></entity-field>
                
                <div v-if="hideDatepicker && phase.publishTimestamp" class="col-4 msgpub-date">
                    <h5 v-if="phase.autoPublish && hideCheckbox">
                        <?= sprintf(
                                i::__("O resultado será publicado automaticamente no dia %s às %s"), 
                                "{{phase.publishTimestamp.date('2-digit year')}}", 
                                "{{phase.publishTimestamp.time('2-digit')}}"
                        ) ?>   
                    </h5>
                    <h5 v-else>
                        <?= sprintf(
                                i::__("O resultado será publicado no dia %s às %s"), 
                                "{{phase.publishTimestamp.date('2-digit year')}}", 
                                "{{phase.publishTimestamp.time('2-digit')}}"
                        ) ?>
                    </h5>
                </div>
                <div v-else-if="hideCheckbox && phase.autoPublish" class="msg-auto-pub col-4">
                    <h5 class="semibold"><?= i::__('O resultado será publicado automaticamente') ?></h5>
                </div>
                <div v-else class="col-4 opportunity-phase-publish-date-config__subtitle">
                    <h5 class="semibold"><?= i::__("A publicação do resultado é opcional.") ?></h5>
                </div>
            </div>
            <div v-if="publishButtonVisible" class="col-4">
                <mc-confirm-button :message="text('confirmar_publicacao')" @confirm="publishRegistration()">
                    <template #button="modal">
                        <button class="button button--primary button-config" @click="modal.open()">
                            <?= i::__("Publicar Resultados") ?>
                        </button>
                    </template>
                </mc-confirm-button>
            </div>

            <entity-field v-if="datesVisible && !hideCheckbox"
                :entity="phase" 
                prop="autoPublish" 
                type="checkbox" 
                :autosave="3000" 
                :disabled="!phase.publishTimestamp || (!phase.autoPublish && isPublishTimestampPast)" 
                hideRequired 
                classes="col-4 opportunity-phase-publish-date-config__checkbox"></entity-field>

            <mc-alert v-if="datesVisible && !hideDatepicker && publishTimestampPastError" class="col-12" type="danger">
                <?= i::__("Esse horário já passou. Escolha um horário no futuro, por exemplo:") ?>
                <button type="button" class="button button--primary-outline button--sm" @click="useSuggestedPublishDate()">
                    <?= sprintf(i::__("Usar %s"), "{{suggestedPublishTime}}") ?>
                </button>
            </mc-alert>

            <mc-alert v-if="datesVisible && !hideCheckbox" class="col-12" type="warning">
                <?= sprintf(
                        i::__("Escolha um horário no futuro para agendar a publicação automática. Exemplo: agora são %s de %s, então escolha %s ou mais tarde."),
                        "{{exampleTimeNow}}",
                        "{{exampleDateNow}}",
                        "{{exampleTimePlusOne}}"
                ) ?>
            </mc-alert>

        </div>
        
        <div class="col-12 grid-12">
            <div class="col-12" v-if="phase.evaluationMethodConfiguration  && !phase.isAppealPhase">
                <entity-field :entity="phase.evaluationMethodConfiguration" prop="publishEvaluationDetails" type="checkbox" :autosave="300" ></entity-field>
            </div>
            <div class="col-12" v-if="phase.evaluationMethodConfiguration">
                <entity-field :entity="phase.evaluationMethodConfiguration" prop="publishValuerNames" type="checkbox" :autosave="300"></entity-field>
            </div>
        </div>
    </div>
</div>