<?php
/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    mc-accordion
    mc-card
    opportunity-appeal-phase-dates
    opportunity-phase-config-status
    opportunity-phase-dates-block
    opportunity-phase-publish-date-config
    opportunity-appeal-phase-config
    seals-certifier
');
?>
<mc-card>
    <div class="config-phase grid-12">
        <!-- Dates first: publication date and the appeal phase dates/checkbox -->
        <opportunity-phase-dates-block>
            <opportunity-phase-publish-date-config :phase="phase" :phases="phases" show-only-dates hide-description hide-button useSealsCertification></opportunity-phase-publish-date-config>
            <opportunity-appeal-phase-dates :phase="phase" :phases="phases" :busy="appealBusy" @create="createAppeal" @remove="removeAppeal"></opportunity-appeal-phase-dates>
        </opportunity-phase-dates-block>

        <!-- mc-accordion wraps the title slot in an h3 (mc-title): keep the title text in a span -->
        <div class="col-12 opportunity-phase-config-results__status opportunity-phase-section">
            <mc-accordion :withText="true">
                <template #title>
                    <span class="bold"><?= i::__("Configuração de status") ?></span>
                </template>
                <template #content>
                    <opportunity-phase-config-status :phase="phase"></opportunity-phase-config-status>
                </template>
            </mc-accordion>
        </div>

        <div class="col-12 opportunity-phase-config-results__publish opportunity-phase-section">
            <mc-accordion :withText="true">
                <template #title>
                    <span class="bold"><?= i::__("Publicação de Resultados") ?></span>
                </template>
                <template #content>
                    <!-- hide-title always on: the accordion title replaces the component's own title -->
                    <opportunity-phase-publish-date-config :phase="phase" :phases="phases" hide-title hide-dates hide-description hide-button useSealsCertification></opportunity-phase-publish-date-config>
                </template>
            </mc-accordion>
        </div>

        <!-- Always mounted: it owns the appeal phase logic used by the dates block above -->
        <opportunity-appeal-phase-config ref="appealConfig" :phase="phase" :phases="phases" :tab="tab"></opportunity-appeal-phase-config>

        <seals-certifier :entity="firstPhase" :editable="seals.length > 0"></seals-certifier>

        <div class="col-12 sm:col-12">
            <?php $this->applyComponentHook('bottom') ?>
        </div>
    </div>
</mc-card>