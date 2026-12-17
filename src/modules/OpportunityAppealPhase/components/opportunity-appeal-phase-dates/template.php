<?php
/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    entity-field
    mc-confirm-button
    mc-loading
');
?>
<div v-if="appealPhase || canCreate" class="col-12 opportunity-appeal-phase-dates">
    <!-- Appeal phase active: checked checkbox and the four appeal dates -->
    <template v-if="appealPhase">
        <div class="opportunity-appeal-phase-dates__toggle">
            <!-- The user may remove the appeal phase: unchecking asks for confirmation first -->
            <mc-confirm-button v-if="appealPhase.currentUserPermissions.remove" title="<?= i::esc_attr__('Excluir recurso') ?>" @confirm="$emit('remove')">
                <template #button="modal">
                    <label class="field__checkbox" @click.prevent="!busy && modal.open()">
                        <input type="checkbox" checked :disabled="busy">
                        <span><?= i::__('Adicionar recurso') ?></span>
                    </label>
                </template>
                <template #message>
                    <?= $this->part('appeal-phase-config/delete-confirm-message') ?>
                </template>
            </mc-confirm-button>

            <!-- The user cannot remove the appeal phase: the checkbox is read-only -->
            <label v-else class="field__checkbox">
                <input type="checkbox" checked disabled>
                <span><?= i::__('Adicionar recurso') ?></span>
            </label>

            <mc-loading :condition="busy"><?= i::__('carregando') ?></mc-loading>
        </div>

        <div class="opportunity-appeal-phase-dates__group">
            <h4 class="bold opportunity-appeal-phase-dates__subtitle"><?= i::__('Recurso') ?></h4>
            <div class="grid-12">
                <entity-field :entity="appealPhase" prop="registrationFrom" label="<?= i::esc_attr__('Data de início') ?>" :autosave="3000" :min="fromDateMin?._date" :max="fromDateMax?._date" classes="col-6 sm:col-12"></entity-field>
                <entity-field v-if="!firstPhase?.isContinuousFlow || firstPhase?.hasEndDate" label="<?= i::esc_attr__('Data de término') ?>" :entity="appealPhase" prop="registrationTo" :autosave="3000" :min="toDateMin?._date" :max="toDateMax?._date" classes="col-6 sm:col-12"></entity-field>
            </div>
        </div>

        <div class="opportunity-appeal-phase-dates__group">
            <h4 class="bold opportunity-appeal-phase-dates__subtitle"><?= i::__('Resposta do recurso') ?></h4>
            <div class="grid-12">
                <entity-field :entity="appealPhase.evaluationMethodConfiguration" prop="evaluationFrom" label="<?= i::esc_attr__('Data de início') ?>" :autosave="3000" :min="fromDateMin?._date" :max="fromDateMax?._date" classes="col-6 sm:col-12"></entity-field>
                <entity-field v-if="!firstPhase?.isContinuousFlow || firstPhase?.hasEndDate" :entity="appealPhase.evaluationMethodConfiguration" prop="evaluationTo" label="<?= i::esc_attr__('Data de término') ?>" :autosave="3000" :min="toDateMin?._date" :max="toDateMax?._date" classes="col-6 sm:col-12"></entity-field>
            </div>
        </div>
    </template>

    <!-- No appeal phase and creation allowed (hidden in continuous flow): unchecked checkbox -->
    <div v-else-if="canCreate" class="opportunity-appeal-phase-dates__toggle">
        <label class="field__checkbox">
            <input type="checkbox" :disabled="busy" @change="requestCreate($event)">
            <span><?= i::__('Adicionar recurso') ?></span>
        </label>
        <mc-loading :condition="busy"><?= i::__('carregando') ?></mc-loading>
    </div>
</div>
