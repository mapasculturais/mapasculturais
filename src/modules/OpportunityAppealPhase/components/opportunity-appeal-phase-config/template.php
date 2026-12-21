<?php

/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    mc-accordion
');
?>

<div v-show="entity || tab !== 'config'" class="opportunity-appeal-phase-config opportunity-phase-section col-12">
    <!-- Config tab (#172): the appeal step is a collapsible section like the other phase
         sections (collapsed by default), with the appeal blocks inside it. The other tabs
         keep the blocks directly, as before. -->
    <mc-accordion v-if="tab === 'config' && entity" :withText="true">
        <template #title>
            <!-- mc-accordion wraps the title slot in an h3 (mc-title): keep the text in a span -->
            <span class="bold"><?= i::__("Etapa de recurso") ?></span>
        </template>
        <template #content>
            <?= $this->part('appeal-phase-config/blocks') ?>
        </template>
    </mc-accordion>
    <template v-if="entity && tab !== 'config'">
        <?= $this->part('appeal-phase-config/blocks') ?>
    </template>
</div>
