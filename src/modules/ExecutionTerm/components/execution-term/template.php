<?php
/**
 * Bloco compacto do termo de execução na timeline de fases (item da fase
 * final) — apenas o título e o botão, como o bloco irmão "Fase de
 * Execução" do OpportunityExecution — + modal com modelo, prazo, status,
 * arquivo atual e upload (QA #155).
 *
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    mc-alert
    mc-file
    mc-icon
    mc-modal
');
?>
<div class="opportunity-phases-timeline__box">
    <label class="semibold opportunity-phases-timeline__label"><?= i::__('Termo de execução:') ?></label>

    <div class="opportunity-phases-timeline__buttons">
        <mc-modal :title="text('modalTitle')" :button-label="buttonLabel" button-classes="button--primary button--sm button--large" classes="execution-term-modal">
            <template #default>
                <div class="execution-term__content grid-12">
                    <p class="col-12 execution-term__description">
                        <?= i::__('Anexe o termo de execução assinado em PDF. Apenas um arquivo é aceito; um novo envio substitui o anterior.') ?>
                    </p>

                    <?php /* (a) Documento-modelo disponibilizado pelo gestor */ ?>
                    <div v-if="term.model" class="col-12 execution-term__row">
                        <span class="execution-term__label semibold"><?= i::__('Documento-modelo') ?>:</span>
                        <a class="execution-term__download" :href="term.model.url" target="_blank" download>
                            <mc-icon name="download"></mc-icon>
                            {{ term.model.name }}
                        </a>
                    </div>

                    <?php /* (b) Prazo vigente (individual, se houver; senão o global da fase) */ ?>
                    <div v-if="term.deadline" class="col-12 execution-term__row">
                        <span class="execution-term__label semibold"><?= i::__('Prazo para envio') ?>:</span>
                        <span>{{ term.deadline }}</span>
                    </div>

                    <?php /* (c) Status do envio, com link do arquivo atual */ ?>
                    <mc-alert :type="alertType" class="col-12 execution-term__status">
                        <template v-if="status === 'pending' && currentFile">
                            {{ text('statusPending') }}
                            <a :href="currentFile.url" target="_blank" download>{{ currentFile.name }}</a>
                        </template>
                        <template v-else>{{ statusText }}</template>
                    </mc-alert>

                    <?php /* (d) Upload: controle de anexo único no padrão da plataforma (mc-file) */ ?>
                    <div v-if="term.windowIsOpen && term.isOwner" class="col-12 execution-term__upload">
                        <mc-file @file-selected="upload"></mc-file>
                        <span v-if="processing" class="execution-term__processing"><?= i::__('Enviando...') ?></span>
                    </div>

                    <mc-alert v-else-if="!term.windowIsOpen && status === 'draft' && term.windowOpen" type="warning" class="col-12 execution-term__window-closed">
                        {{ text('windowNotOpen').replace('%s', term.windowOpen) }}
                    </mc-alert>

                    <mc-alert v-if="errorMessage" type="danger" class="col-12 execution-term__error">{{ errorMessage }}</mc-alert>
                </div>
            </template>
        </mc-modal>
    </div>
</div>
