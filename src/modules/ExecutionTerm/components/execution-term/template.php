<?php
/**
 * Bloco compacto do termo de execução na timeline de fases (item da fase
 * final) + modal com modelo, prazo, status, arquivo atual e upload.
 *
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    mc-alert
    mc-icon
    mc-modal
');
?>
<div class="opportunity-phases-timeline__box execution-term">
    <div class="execution-term__summary">
        <label class="semibold opportunity-phases-timeline__label"><?= i::__('Termo de execução:') ?></label>
        <div class="execution-term__status-line">
            <span class="execution-term__status-text" :class="'execution-term__status-text--' + status">{{ statusText }}</span>
            <span v-if="term.deadline" class="execution-term__deadline">
                <?= i::__('Prazo para envio') ?>: {{ term.deadline }}
            </span>
        </div>
    </div>

    <div class="opportunity-phases-timeline__buttons">
        <mc-modal :title="text('modalTitle')" :button-label="buttonLabel" button-classes="button--primary button--sm button--large" classes="execution-term-modal">
            <template #default>
                <div class="execution-term__content">
                    <p class="execution-term__description">
                        <?= i::__('Anexe o termo de execução assinado. Apenas um arquivo é aceito; um novo envio substitui o anterior.') ?>
                    </p>

                    <div v-if="term.model" class="execution-term__model">
                        <span class="execution-term__label semibold"><?= i::__('Documento-modelo') ?>:</span>
                        <a :href="term.model.url" target="_blank" download>{{ term.model.name }}</a>
                    </div>

                    <div v-if="term.deadline" class="execution-term__deadline-modal">
                        <span class="execution-term__label semibold"><?= i::__('Prazo para envio') ?>:</span>
                        <span>{{ term.deadline }}</span>
                    </div>

                    <mc-alert :type="alertType" class="execution-term__status">
                        <template v-if="status === 'pending' && currentFile">
                            {{ text('statusPending') }}
                            <a :href="currentFile.url" target="_blank" download>{{ currentFile.name }}</a>
                        </template>
                        <template v-else>{{ statusText }}</template>
                    </mc-alert>

                    <div v-if="term.windowIsOpen && term.isOwner" class="execution-term__upload">
                        <label class="button button--primary execution-term__upload-button">
                            <mc-icon name="upload"></mc-icon>
                            {{ currentFile ? '<?= i::esc_attr__('Substituir arquivo') ?>' : '<?= i::esc_attr__('Anexar termo assinado') ?>' }}
                            <input type="file" class="execution-term__input" @change="upload($event.target.files[0])">
                        </label>
                        <span v-if="processing" class="execution-term__processing"><?= i::__('Enviando...') ?></span>
                    </div>

                    <mc-alert v-else-if="!term.windowIsOpen && status === 'draft' && term.windowOpen" type="warning" class="execution-term__window-closed">
                        {{ text('windowNotOpen').replace('%s', term.windowOpen) }}
                    </mc-alert>

                    <mc-alert v-if="errorMessage" type="danger" class="execution-term__error">{{ errorMessage }}</mc-alert>
                </div>
            </template>
        </mc-modal>
    </div>
</div>
