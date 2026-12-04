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

                <?php /* QA (#156/#157): bloco compartilhado — "Prazo global da fase:" em negrito (classe semibold da casa), com a data fora do destaque. */ ?>
                <p v-if="globalDeadline" class="execution-term-actions__hint">
                    <span class="semibold">{{ text('global deadline label') }}</span> {{ globalDeadline }}
                </p>

                <?php /* Confirmação da dispensa e da remoção (passos internos da modal única) */ ?>
                <p v-if="mode === 'exempt'" class="execution-term-actions__confirm">
                    {{ text('exempt confirmation') }}
                </p>

                <p v-if="mode === 'removeExemption'" class="execution-term-actions__confirm">
                    {{ text('remove exemption confirmation') }}
                </p>

                <template v-if="mode === 'manage'">
                    <?php /* Prazo individual: vigente (quando há) com ação de remoção (volta ao global) + campo para definir/prorrogar */ ?>
                    <div v-if="!exempt" class="execution-term-actions__deadline">
                        <?php /* QA (#157): linha no padrão da modal — rótulo + valor formatado, com a ação "Remover prazo individual" como botão outline danger alinhado à direita (grid da modal). */ ?>
                        <div v-if="currentDeadline" class="execution-term-actions__current-deadline">
                            <p class="execution-term-actions__current-deadline-text">
                                <span class="semibold">{{ text('current deadline label') }}</span> {{ formatDate(currentDeadline) }}
                            </p>

                            <button
                                class="button button--sm execution-term-actions__remove-deadline"
                                :class="{ 'disabled': saving }"
                                :disabled="saving"
                                @click="save('removeDeadline')">

                                {{ text('remove deadline action') }}
                            </button>
                        </div>

                        <label class="semibold" for="execution-term-deadline">{{ currentDeadline ? text('change deadline label') : text('new deadline label') }}</label>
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

                    <?php /* QA (#157): ação de dispensa movida do corpo para o rodapé da modal (entre "Fechar" e "Salvar prazo"); o aviso da dispensa vigente permanece no corpo. */ ?>
                    <div v-if="exempt" class="execution-term-actions__exemption">
                        <p class="execution-term-actions__hint">
                            {{ text('exempted hint') }}
                        </p>
                    </div>
                </template>
            </template>
        </div>
    </template>

    <template #actions="{ close }">
        <button v-if="mode === 'manage'" class="button button--text" @click="close()">
            <?= i::__('Fechar') ?>
        </button>

        <button v-else class="button button--text" @click="mode = 'manage'">
            <?= i::__('Voltar') ?>
        </button>

        <?php /* QA (#157): "Dispensar da exigência" / "Remover dispensa" no rodapé, entre "Fechar" e "Salvar prazo", com outline danger de escopo (vocabulário do "Remover prazo individual"). Abre o passo de confirmação como antes. */ ?>
        <button
            v-if="mode === 'manage' && !exempt"
            class="button button--md execution-term-actions__exemption-action"
            @click="mode = 'exempt'">

            {{ text('exempt action') }}
        </button>

        <button
            v-if="mode === 'manage' && exempt"
            class="button button--md execution-term-actions__exemption-action"
            @click="mode = 'removeExemption'">

            {{ text('remove exemption action') }}
        </button>

        <button
            v-if="mode === 'manage' && !exempt"
            class="button button--md button--primary"
            :class="{ 'disabled': !canSave }"
            :disabled="!canSave"
            @click="save('extend')">

            {{ saving ? text('saving') : text('save deadline') }}
        </button>

        <button
            v-if="mode === 'exempt'"
            class="button button--md button--primary"
            :class="{ 'disabled': saving }"
            :disabled="saving"
            @click="save('exempt')">

            {{ saving ? text('saving') : text('confirm exemption') }}
        </button>

        <button
            v-if="mode === 'removeExemption'"
            class="button button--md button--primary"
            :class="{ 'disabled': saving }"
            :disabled="saving"
            @click="save('removeExemption')">

            {{ saving ? text('saving') : text('confirm remove exemption') }}
        </button>
    </template>
</mc-modal>
