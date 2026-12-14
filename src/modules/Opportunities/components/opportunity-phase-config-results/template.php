<?php
/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

$this->import('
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

        <opportunity-phase-config-status :phase="phase"></opportunity-phase-config-status>

        <opportunity-phase-publish-date-config :phase="phase" :phases="phases" :hide-title="firstPhase?.isContinuousFlow && !firstPhase?.hasEndDate" hide-dates hide-description hide-button useSealsCertification></opportunity-phase-publish-date-config>

        <!-- Always mounted: it owns the appeal phase logic used by the dates block above -->
        <opportunity-appeal-phase-config ref="appealConfig" :phase="phase" :phases="phases" :tab="tab"></opportunity-appeal-phase-config>

        <seals-certifier :entity="firstPhase" :editable="seals.length > 0"></seals-certifier>

        <div class="col-12 sm:col-12">
            <?php $this->applyComponentHook('bottom') ?>
        </div>
    </div>
</mc-card>