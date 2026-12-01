<?php
/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    mc-alert
    mc-card
    mc-icon
');
?>
<mc-card class="execution-term">
    <template #title>
        <?= i::__('Termo de execução') ?>
    </template>
    <template #content>
        <div class="execution-term__content">
            <p class="execution-term__description">
                <?= i::__('Anexe o termo de execução assinado. Apenas um arquivo é aceito; um novo envio substitui o anterior.') ?>
            </p>

            <div v-if="term.model" class="execution-term__model">
                <span class="execution-term__label"><?= i::__('Documento-modelo') ?>:</span>
                <a :href="term.model.url" target="_blank" download>{{ term.model.name }}</a>
            </div>

            <div v-if="term.deadline" class="execution-term__deadline">
                <span class="execution-term__label"><?= i::__('Prazo para envio') ?>:</span>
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

            <mc-alert v-if="errorMessage" type="danger" class="execution-term__error">{{ errorMessage }}</mc-alert>
        </div>
    </template>
</mc-card>
