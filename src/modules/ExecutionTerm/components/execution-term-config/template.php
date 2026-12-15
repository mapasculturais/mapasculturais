<?php
/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    entity-field
    entity-file
    mc-accordion
    mc-alert
    mc-confirm-button
');
?>
<div class="col-12 execution-term-config">
    <mc-accordion :withText="true">
        <template #title>
            <h3><?= i::__('Termo de execução') ?></h3>
        </template>
        <template #content>
            <div class="grid-12 execution-term-config__content">
                <div class="col-12 execution-term-config__toggle">
                    <mc-confirm-button v-if="required"
                        title="<?= i::esc_attr__('Desativar a exigência do termo de execução') ?>"
                        :yes="text('confirmYes')"
                        :no="text('confirmNo')"
                        @confirm="disableRequirement()">
                        <template #button="modal">
                            <label class="field__checkbox execution-term-config__toggle-label" @click.prevent="modal.open()">
                                <input type="checkbox" checked tabindex="-1">
                                <span><?= i::__('Exigir termo de execução assinado') ?></span>
                            </label>
                        </template>
                        <template #default>
                            <?= i::__('Ao desativar a exigência, a configuração do termo de execução (janela de envio, documento-modelo e bloqueio de progressão) será removida. Deseja continuar?') ?>
                        </template>
                    </mc-confirm-button>

                    <label v-else class="field__checkbox execution-term-config__toggle-label">
                        <input type="checkbox" :checked="required" @change="enableRequirement()">
                        <span><?= i::__('Exigir termo de execução assinado') ?></span>
                    </label>

                    <mc-alert v-if="requiredError" class="col-12" type="danger">{{ requiredError }}</mc-alert>
                </div>

                <template v-if="required">
                    <p class="col-12 execution-term-config__description">
                        <?= i::__('Defina a janela de envio do termo de execução assinado pelos selecionados. A abertura e o fechamento são obrigatórios.') ?>
                    </p>

                    <entity-field :entity="phase" prop="executionTermWindowOpen" type="datetime" :autosave="3000" classes="col-6 execution-term-config__date"></entity-field>
                    <entity-field :entity="phase" prop="executionTermWindowClose" type="datetime" :autosave="3000" classes="col-6 execution-term-config__date"></entity-field>

                    <div class="col-12 execution-term-config__model">
                        <entity-file :entity="phase" groupName="executionTermModel" :title="text('modelTitle')" :description="text('modelDescription')" editable disableName button-text-value="<?= i::esc_attr__('Anexar documento-modelo') ?>"></entity-file>
                    </div>

                    <entity-field :entity="phase" prop="executionTermBlocksProgression" type="checkbox" :autosave="300" classes="col-12" hideRequired></entity-field>
                </template>
            </div>
        </template>
    </mc-accordion>
</div>
