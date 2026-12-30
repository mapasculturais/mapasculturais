<?php
/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    mc-icon
    mc-tab
    mc-tabs-header
');
?>
<div class="tabs-component">
    <div class="tabs-component__header">
        <div class="tabs-component__header--left">
            <slot name="before-tablist"></slot>
            <mc-tabs-header class="tabs-component__buttons" role="tablist" :list="draggable" :tabs="tabs" @sort="reorderTabs">
                <li v-for="tab in tabs" :key="tab.slug"
                    class="tabs-component__button"
                    :class="[tab.slug, tab.class, tab.disabled && 'tabs-component__button--disabled', isActive(tab) && 'tabs-component__button--active']"
                    role="presentation">
                    <div class="tabs-component__button-content">
                        <span v-if="draggable?.length > 1" class="tabs-component__drag-handle" aria-hidden="true" title="<?= i::__('Arraste para reordenar') ?>">
                            <mc-icon name="sort"></mc-icon>
                        </span>
                        <a
                            :aria-controls="tab.hash"
                            :aria-selected="isActive(tab)"
                            :href="tab.hash"
                            :draggable="draggable ? false : null"
                            role="tab"
                            @click="selectTab(tab.slug, $event)">
                            <slot name="header" :tab="tab">
                                <mc-icon v-if="tab.icon && iconPosition=='left'" :name="tab.icon"></mc-icon>
                                <span>{{ tab.label }}</span>
                                <mc-icon v-if="tab.icon && iconPosition=='right'" :name="tab.icon"></mc-icon>
                            </slot>
                        </a>
                    </div>
                </li>
            </mc-tabs-header>
        </div>

        <div class="tabs-component__header--right">
            <slot name="after-tablist"></slot>
        </div>
    </div>

    <div v-if="hasSlot('tabs-alert')" class="tabs-component__alert">
        <slot name="tabs-alert"></slot>
    </div>

    <div class="tabs-component__panels">
        <slot></slot>
    </div>
</div>
