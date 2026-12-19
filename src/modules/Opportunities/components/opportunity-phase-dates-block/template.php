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
<div class="col-12 opportunity-phase-dates-block">
    <mc-accordion :open="true" :withText="true">
        <template #title>
            <!-- mc-accordion wraps the title slot in an h3 (mc-title): keep the text in a span -->
            <span><?= i::__('Datas da fase') ?></span>
        </template>
        <template #content>
            <div class="grid-12 opportunity-phase-dates-block__content">
                <slot></slot>
            </div>
        </template>
    </mc-accordion>
</div>
