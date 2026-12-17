<?php

/**
 * Confirmation message for deleting the appeal phase.
 *
 * Used by the appeal phase checkbox of opportunity-appeal-phase-dates (the only
 * consumer), through $this->part('appeal-phase-config/delete-confirm-message'),
 * so the checkbox shows the permanent deletion warning.
 *
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    mc-alert
');
?>
<p>
    <?= i::__('Você tem certeza que deseja excluir essa fase de recurso?') ?>
</p>
<br><br>
<p>
    <mc-alert type="warning">
        <strong><?= i::__('ATENÇÃO') ?>: </strong> <?= i::__('TODOS os recursos enviados, avaliados ou não, serão <strong>excluídos permanentemente</strong>. Esta ação não poderá ser desfeita.') ?>
    </mc-alert>
</p>
