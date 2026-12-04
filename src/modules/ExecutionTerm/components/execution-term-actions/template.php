<?php
/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    mc-alert
    mc-datepicker
    mc-icon
    mc-modal
');
?>

<mc-modal ref="modal" classes="execution-term-actions" :title="modalTitle">
    <template #default="{ close }">
        <div class="execution-term-actions__content">
            <mc-alert v-if="!context" type="warning">{{ text('context unavailable') }}</mc-alert>

            <template v-else-if="registration">
                <p class="execution-term-actions__registration semibold">
                    {{ registration.number }}
                </p>

                <?php /* QA (#156/#157): rótulo "Prazo global da fase:" em negrito (classe semibold da casa), com a data fora do destaque — vale para as modais de prorrogação e de dispensa (bloco compartilhado). */ ?>
                <p v-if="globalDeadline" class="execution-term-actions__hint">
                    <span class="semibold">{{ text('global deadline label') }}</span> {{ globalDeadline }}
                </p>

                <?php /* Prorrogação: data/hora do novo prazo individual */ ?>
                <div v-if="mode === 'extend'" class="execution-term-actions__deadline">
                    <label class="semibold" for="execution-term-deadline">{{ text('new deadline label') }}</label>
                    <mc-datepicker
                        :key="'execution-term-deadline-' + datepickerKey"
                        prop-id="execution-term-deadline"
                        field-type="datetime"
                        @update:model-value="setDeadline($event)">
                    </mc-datepicker>

                    <div v-if="deadlineError" class="execution-term-actions__hint danger__color">
                        {{ deadlineError }}
                    </div>
                    <div v-else-if="deadline" class="execution-term-actions__hint">
                        {{ text('selected deadline').replace('%s', formatDate(deadline)) }}
                    </div>
                    <div v-else class="execution-term-actions__hint">
                        {{ text('no deadline hint') }}
                    </div>
                </div>

                <?php /* Dispensa e remoção: confirmação com a consequência explícita */ ?>
                <p v-if="mode === 'exempt'" class="execution-term-actions__confirm">
                    {{ text('exempt confirmation') }}
                </p>

                <p v-if="mode === 'removeExemption'" class="execution-term-actions__confirm">
                    {{ text('remove exemption confirmation') }}
                </p>
            </template>
        </div>
    </template>

    <template #actions="{ close }">
        <button class="button button--text" @click="close()">
            <?= i::__('Cancelar') ?>
        </button>

        <button
            v-if="mode === 'extend'"
            class="button button--md button--primary"
            :class="{ 'disabled': !canSave }"
            :disabled="!canSave"
            @click="save()">

            {{ saving ? text('saving') : text('save deadline') }}
        </button>

        <button
            v-if="mode === 'exempt'"
            class="button button--md button--primary"
            :class="{ 'disabled': saving }"
            :disabled="saving"
            @click="save()">

            {{ saving ? text('saving') : text('confirm exemption') }}
        </button>

        <button
            v-if="mode === 'removeExemption'"
            class="button button--md button--primary"
            :class="{ 'disabled': saving }"
            :disabled="saving"
            @click="save()">

            {{ saving ? text('saving') : text('confirm remove exemption') }}
        </button>
    </template>
</mc-modal>
