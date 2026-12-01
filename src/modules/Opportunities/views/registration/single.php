<?php
/**
 * @var \MapasCulturais\Themes\BaseV2\Theme $this
 * @var \MapasCulturais\App $app
 */

use MapasCulturais\i;

$this->layout = 'registrations';

$this->addOpportunityPhasesToJs($entity);
$this->addRegistrationPhasesToJs();

$this->import('
    mc-alert
    mc-accordion
    mc-avatar
    mc-breadcrumb
    mc-card
    mc-link
    mc-tab
    mc-tabs
    opportunity-header
    opportunity-phases-timeline
    registration-print
    registration-workplan-form
    registration-evaluation-tab
    registration-field-view
');

$owner_in_trash = $entity->isOwnerInTrash();
$owner_label = $entity->owner
    ? sprintf('%s (#%s)', $entity->owner->name, $entity->owner->id)
    : i::__('(agente indisponível)');

$this->breadcrumb = [
    ['label' => i::__('Inicio'), 'url' => $app->createUrl('panel', 'index')],
    ['label' => i::__('Oportunidades'), 'url' => $app->createUrl('panel', 'opportunities')],
    ['label' => $entity->opportunity->name, 'url' => $app->createUrl('opportunity', 'single', [$entity->opportunity->id])],
    ['label' => i::__('Inscrição')]
];

$entity = $entity->firstPhase;

$registration = $entity ;
$result = [];
if($all_registrations = $app->repo('Registration')->findBy(['number' => $entity->number])) {
    foreach($all_registrations as $reg) {
        $em = $reg->evaluationMethod;
        $result[$reg->id] = $em ? $em->shouldDisplayEvaluationResults($reg) : false;
    }
}

$ficha_phases = [];
$ficha_phase_ids = [];
$phase_cursor = $entity;
while ($phase_cursor) {
    $ficha_phases[] = $phase_cursor;
    $ficha_phase_ids[(int) $phase_cursor->id] = true;
    $phase_cursor = $phase_cursor->nextPhase;
}

if (!empty($all_registrations)) {
    foreach ($all_registrations as $reg) {
        $reg_id = (int) $reg->id;
        if (!isset($ficha_phase_ids[$reg_id])) {
            $ficha_phases[] = $reg;
            $ficha_phase_ids[$reg_id] = true;
        }
    }
}

$phase_order = [];
$phase_order_cursor = $entity;
$phase_order_index = 0;
while ($phase_order_cursor) {
    $phase_order[(int) $phase_order_cursor->opportunity->id] = $phase_order_index++;
    $phase_order_cursor = $phase_order_cursor->nextPhase;
}

usort($ficha_phases, function($a, $b) use ($phase_order) {
    $a_opp = $a->opportunity;
    $b_opp = $b->opportunity;

    $a_anchor = ($a_opp->isAppealPhase && $a_opp->parent) ? $a_opp->parent : $a_opp;
    $b_anchor = ($b_opp->isAppealPhase && $b_opp->parent) ? $b_opp->parent : $b_opp;

    $a_anchor_order = $phase_order[(int) $a_anchor->id] ?? PHP_INT_MAX;
    $b_anchor_order = $phase_order[(int) $b_anchor->id] ?? PHP_INT_MAX;
    if ($a_anchor_order !== $b_anchor_order) {
        return $a_anchor_order <=> $b_anchor_order;
    }

    $a_is_appeal = $a_opp->isAppealPhase ? 1 : 0;
    $b_is_appeal = $b_opp->isAppealPhase ? 1 : 0;
    if ($a_is_appeal !== $b_is_appeal) {
        return $a_is_appeal <=> $b_is_appeal;
    }

    return (int) $a->id <=> (int) $b->id;
});
    
$this->jsObject['config']['registrationResults']['shouldDisplayEvaluationResults'] = $result;

$today = new DateTime();
$hide_phase_dates = $entity->opportunity->firstPhase->hidePhaseDates;
?>

<div class="main-app registration single">
    <mc-breadcrumb></mc-breadcrumb>
    <opportunity-header :opportunity="entity.opportunity"></opportunity-header>

    <?php if ($owner_in_trash): ?>
        <mc-alert type="warning" class="registration__owner-trash-alert">
            <?= i::__('Agente principal vinculado à lixeira') ?>:
            <strong><?= htmlspecialchars($owner_label) ?></strong>
        </mc-alert>
    <?php endif; ?>

    <registration-print :registration="entity"></registration-print>
    <mc-tabs sync-hash>
        <?php $this->applyTemplateHook('single-tab', 'begin') ?>
        
        <mc-tab label="<?= i::_e('Acompanhamento') ?>" slug="acompanhamento">
            <div class="registration__content">
                <mc-card>
                    <template #content>
                        <div class="registration-info">
                            <div class="registration-info__header">
                                <div class="left">
                                    <div class="agent">
                                        <mc-avatar :entity="entity.owner" size="small"></mc-avatar>
                                        <div class="agent__name"> {{entity.owner.name}} </div>
                                    </div>
                                    <div class="metadata">
                                        <div class="reg">
                                            <div class="reg__label"> <?= i::__('Nº de inscrição') ?> </div>
                                            <div class="reg__info"> {{entity.number}} </div>
                                        </div>
                                        <div class="category" v-if="entity.opportunity.registrationCategories?.length > 0">
                                            <div class="category__label"> <?= i::__('Categoria de inscrição') ?> </div>
                                            <div v-if="entity.category" class="category__info"> {{entity.category}} </div>
                                            <div v-if="!entity.category" class="category__info"> <?= i::__('Sem categoria') ?> </div>
                                        </div>
                                        <div class="category" v-if="entity.opportunity.registrationRanges?.length > 0">
                                            <div class="category__label"> <?= i::__('Faixa') ?> </div>
                                            <div v-if="entity.range" class="category__info"> {{entity.range}} </div>
                                            <div v-if="!entity.range" class="category__info"> <?= i::__('Faixa não informada') ?> </div>
                                        </div>
                                        <div class="category" v-if="entity.opportunity.registrationProponentTypes?.length > 0">
                                            <div class="category__label"> <?= i::__('Tipo de proponente') ?> </div>
                                            <div v-if="entity.proponentType" class="category__info"> {{entity.proponentType}} </div>
                                            <div v-if="!entity.proponentType" class="category__info"> <?= i::__('Tipo de proponente não informado') ?> </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="right">
                                    <div class="status">
                                        <span v-if="entity.status == 0"> <?= i::__('Não enviada') ?> </span>
                                        <span v-if="entity.status > 0"> <?= i::__('Enviada') ?> </span>
                                    </div>
                                </div>
                            </div>
                            <div class="registration-info__footer">
                                <div class="left">
                                    <div v-if="entity.projectName" class="project">
                                        <div class="project__label"> <?= i::__('Nome do projeto') ?> </div>
                                        <div class="project__name project__color"> {{entity.projectName}} </div>
                                    </div>
                                </div>
                                <div class="right">
                                    <div class="status">
                                        <span v-if="entity.status == 0"> <?= i::__('Não enviada') ?> </span>
                                        <span v-if="entity.status > 0"> <?= i::__('Enviada') ?> </span>
                                    </div>
                                    <div v-if="entity.sentTimestamp" class="sentDate"> 
                                        <?= i::__('Inscrição realizada em') ?> {{entity.sentTimestamp.date('2-digit year')}} <?= i::__('às') ?> {{entity.sentTimestamp.time('long')}} 
                                    </div>
                                    <div v-if="!entity.sentTimestamp" class="sentDate">
                                        <?= i::__('Inscrição sem data de envio.') ?><br>
                                        <small><em>
                                            <?= i::__('Isto pode ter acontecido por uma mudança do status da inscrição, pelo gestor ou administrador da oportunidade, diretamente do status de rascunho para o de enviada, inválida, não selecionada, suplente ou selecionada sem que o botão de enviar inscrição tenha sido apertado.') ?>
                                        </em></small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>
                </mc-card>

                <mc-card>
                    <template #content>

                        <opportunity-phases-timeline :entity-status="entity.status" center big></opportunity-phases-timeline>

                    </template>
                </mc-card>
            </div>
        </mc-tab>

        <mc-tab label="<?= i::_e('Ficha de inscrição') ?>" slug="ficha">
            <div class="registration__content">
                <mc-card v-if="entity.agentsData.owner">
                    <template #content>
                        <div class="registered-info">
                            <span class="info"> 
                                <strong><?= i::__('Dados do proponente') ?></strong> 
                            </span>
                            <span class="info" v-if="entity.agentsData.owner?.name"> 
                                <strong> <?= i::__('Nome') ?>: </strong> 
                                <span>{{entity.agentsData.owner?.name}}</span>
                            </span>
                            <span class="info" v-if="entity.agentsData.owner?.shortDescription"> 
                                <strong> <?= i::__('Descrição curta') ?>: </strong> 
                                <span>{{entity.agentsData.owner?.shortDescription}}</span>
                            </span>                            
                            <span class="info" v-if="entity.agentsData.owner?.documento || entity.agentsData.owner?.cnpj"> 
                                <strong> <?= i::__('CPF ou CNPJ') ?>: </strong> 
                                <span>{{entity.agentsData.owner?.documento || entity.agentsData.owner?.cnpj}}</span>
                            </span>                            
                            <span class="info" v-if="entity.agentsData.owner?.dataDeNascimento"> 
                                <strong> <?= i::__('Data de nascimento ou fundação') ?>: </strong> 
                                <span>{{entity.agentsData.owner?.dataDeNascimento.split('-').reverse().join('/')}}</span>
                            </span>  
                            <span class="info" v-if="entity.agentsData.owner?.emailPublico"> 
                                <strong> <?= i::__('Email') ?>: </strong> 
                                <span>{{entity.agentsData.owner?.emailPublico}}</span>
                            </span>                            
                            <span class="info" v-if="entity.agentsData.owner?.raca"> 
                                <strong> <?= i::__('Raça') ?>: </strong> 
                                <span>{{entity.agentsData.owner?.raca}}</span>
                            </span>                            
                            <span class="info" v-if="entity.agentsData.owner?.genero"> 
                                <strong> <?= i::__('Gênero') ?>: </strong> 
                                <span>{{entity.agentsData.owner?.genero}}</span>
                            </span>                            
                            <span class="info" v-if="entity.agentsData.owner?.endereco"> 
                                <strong> <?= i::__('Endereço') ?>: </strong> 
                                <span>{{entity.agentsData.owner?.endereco}}</span>
                            </span>                            
                            <span class="info" v-if="entity.agentsData.owner?.En_CEP"> 
                                <strong> <?= i::__('CEP') ?>: </strong> 
                                <span>{{entity.agentsData.owner?.En_CEP}}</span>
                            </span>
                        </div>
                    </template>
                </mc-card>

                <mc-card v-if="entity.opportunity.projectName && entity.opportunity.projectName !== 0">
                    <template #content>
                        <div class="registered-info">
                            <span class="info"> 
                                <strong> <?= i::__('Nome do Projeto') ?> </strong> 
                            </span>
                            <span class="info" vf-if="entity.projectName"> 
                                <span> {{entity.projectName}}</span>
                            </span>
                            <span class="info" v-if="!entity.projectName">
                                <?= i::__('Nome do projeto não informado') ?>
                            </div>
                    </template>
                </mc-card>

                <mc-card v-if="entity.opportunity.enableQuotasQuestion">
                    <template #content>
                        <div class="registered-info">
                            <span class="info">
                                <strong> <?= i::__('Vai concorrer às cotas?') ?> </strong>
                            </span>
                            <span class="info" v-if="entity.appliedForQuota === true || entity.appliedForQuota === 'true' || entity.appliedForQuota === 1 || entity.appliedForQuota === '1'">
                                <?= i::__('Sim') ?>
                            </span>
                            <span class="info" v-else-if="entity.appliedForQuota === false || entity.appliedForQuota === 'false' || entity.appliedForQuota === 0 || entity.appliedForQuota === '0'">
                                <?= i::__('Não') ?>
                            </span>
                            <span class="info" v-else>
                                <?= i::__('Não informado') ?>
                            </span>
                        </div>
                    </template>
                </mc-card>

                <mc-card v-if="entity.opportunity.useAgentRelationColetivo && entity.opportunity.useAgentRelationColetivo !== 'dontUse'">
                    <template #title>
                        <label> <?= i::__('Coletivo') ?> </label>
                    </template>
                    <template #content>
                        <div v-if="entity.agentRelations.hasOwnProperty('coletivo') && entity.agentRelations.coletivo[0]" class="space">
                            <mc-avatar :entity="entity.agentRelations.coletivo[0].agent" size="xsmall"></mc-avatar>
                            <div class="name">
                                <a :href="entity?.agentRelations.coletivo[0].agent.singleUrl" class="registration__collective-link bold" :class="[entity.agentRelations.coletivo[0]['@entityType'] + '__color']"> {{entity?.agentRelations.coletivo[0].agent.name}} </a>
                            </div>
                        </div>
                        <div v-if="!entity.agentRelations.hasOwnProperty('coletivo')" class="space">
                        <div class="image">
                                <mc-icon name="agent-2"></mc-icon>
                            </div>
                            <div class="name">
                                <?= i::__('Coletivo não informado') ?>
                            </div>
                        </div>
                    </template>
                </mc-card>
                

                <mc-card v-if="entity.opportunity.useAgentRelationInstituicao && entity.opportunity.useAgentRelationInstituicao !== 'dontUse'"> 
                    <template #title>
                        <label> <?= i::__('Instituição responsável') ?> </label>
                    </template>
                    <template #content>
                        <div v-if="entity.agentRelations.hasOwnProperty('instituicao') && entity.agentRelations.instituicao[0]" class="space">
                            <mc-avatar :entity="entity.agentRelations.instituicao[0].agent" size="xsmall"></mc-avatar>
                            <div class="name">
                                <a :href="entity?.agentRelations.instituicao[0].agent.singleUrl" class="registration__institution-link" :class="[entity.agentRelations.instituicao[0]['@entityType'] + '__color']"> {{entity?.agentRelations.instituicao[0].agent.name}} </a>
                            </div>
                        </div>

                        <div v-if="!entity.agentRelations.hasOwnProperty('instituicao')" class="space">
                            <div class="image">
                                <mc-icon name="agent"></mc-icon>
                            </div>
                            <div class="name">
                                <?= i::__('Instituição responsável não informada') ?>
                            </div>
                        </div>
                    </template>
                </mc-card>

                <mc-card v-if="entity.opportunity.useSpaceRelationIntituicao && entity.opportunity.useSpaceRelationIntituicao !== 'dontUse'"> 
                    <template #title>
                        <label> <?= i::__('Espaço Vinculado') ?> </label>
                    </template>
                    <template #content>
                        <div v-if="entity.relatedSpaces[0]" class="space">
                            <mc-avatar :entity="entity.relatedSpaces[0]" size="xsmall"></mc-avatar>
                            <div class="name">
                                <a href="entity?.relatedSpaces[0]?.singleUrl" class="registration__space-link" :class="[entity.relatedSpaces[0]['@entityType'] + '__color']"> {{entity?.relatedSpaces[0]?.name}} </a>
                            </div>
                        </div>

                        <div v-if="!entity.relatedSpaces[0]" class="space">
                        <div class="image">
                                <mc-icon name="space"></mc-icon>
                            </div>
                            <div class="name">
                                <?= i::__('Sem espaço vinculado') ?>
                            </div>
                        </div>
                    </template>
                </mc-card>

                <?php foreach($ficha_phases as $phase): $opportunity = $phase->opportunity;?>
                    <?php if($opportunity->isDataCollection && $phase->canUser('view')):?>
                        <mc-accordion with-text>
                            <template #title>
                                <?php if($opportunity->isFirstPhase):?>
                                    <?= i::__('Inscrição') ?>
                                <?php else: ?>
                                    <?= $opportunity->name ?>
                                <?php endif ?>
                            </template>
                            <template #content>
                                <?php if($phase->status < 1 && !$opportunity->isFirstPhase && $today <= $opportunity->registrationTo): ?>
                                    <mc-alert type="warning">
                                        <?= i::__('Nesta etapa, é necessário inserir informações. Por favor, clique no botão para acessar o formulário e preenchê-lo') ?>
                                        <?php if(!$hide_phase_dates): ?>
                                            <br>
                                            <?= i::__('dentro do período de') ?>  <?=$phase->opportunity->registrationFrom->format("d/m/Y")?> <?= i::__('à') ?> <?=$phase->opportunity->registrationTo->format("d/m/Y H:i:s")?>
                                        <?php endif; ?>
                                    </mc-alert>
                                    <div class="grid-12">
                                        <div class="col-3 sm:col-12">
                                            <a class="button button--primary" href="<?=$app->createUrl("registration", "edit", [$phase->id])?>"><?= i::__('Preencher formulário') ?></a>
                                        </div>
                                    </div>
                                    <?php $this->applyTemplateHook("registration-form-view", 'before', [$phase]) ?>
                                    <registration-field-view :registration="entity" :phase-id="<?= (int) $phase->id ?>"></registration-field-view>
                                    <?php if ($opportunity->isReportingPhase && $opportunity->parent->enableWorkplan): ?>
                                        <registration-workplan-form :phase-id="<?= $opportunity->id ?>"></registration-workplan-form>
                                    <?php endif; ?>
                                    <?php $this->applyTemplateHook("registration-form-view", 'after', [$phase]) ?>
                                <?php else: ?>
                                    <?php if($phase->status === 0):?>
                                        <?php if($today > $opportunity->registrationTo):?>
                                            <mc-alert type="warning">
                                                <?= i::__("Você não enviou o formulário desta fase") ?> <br>
                                                <small>
                                                    <?php if($hide_phase_dates): ?>
                                                        <?= i::__("O prazo para envio dessa inscrição foi encerrado") ?>
                                                    <?php else: ?>
                                                        <?= sprintf(i::__("O prazo para envio dessa inscrição foi até %s"), $opportunity->registrationTo->format('d/m/Y H:i:s')) ?>
                                                    <?php endif; ?>
                                                </small> <br>
                                            </mc-alert>
                                        <?php else: ?>
                                            <mc-alert type="warning">
                                                <?= i::__("Você não enviou o formulário desta fase") ?> <br>
                                            </mc-alert>
                                            <div class="grid-12">
                                                <div class="col-3 sm:col-12">
                                                    <a class="button button--primary" href="<?=$app->createUrl("registration", "edit", [$phase->id])?>"><?= i::__('Acessar formulário') ?></a>
                                                </div>
                                            </div>
                                        <?php endif ?>
                                        <?php $this->applyTemplateHook("registration-form-view", 'before', [$phase]) ?>
                                        <registration-field-view :registration="entity" :phase-id="<?= (int) $phase->id ?>"></registration-field-view>
                                        <?php if ($opportunity->isReportingPhase && $opportunity->parent->enableWorkplan): ?>
                                            <registration-workplan-form :phase-id="<?= $opportunity->id ?>"></registration-workplan-form>
                                        <?php endif; ?>
                                        <?php $this->applyTemplateHook("registration-form-view", 'after', [$phase]) ?>
                                    <?php else: ?>
                                        <?php $this->applyTemplateHook("registration-form-view", 'before', [$phase]) ?>
                                        <registration-field-view :registration="entity" :phase-id="<?= (int) $phase->id ?>"></registration-field-view>
                                        <?php if ($opportunity->isReportingPhase && $opportunity->parent->enableWorkplan): ?>
                                            <registration-workplan-form :phase-id="<?= $opportunity->id ?>"></registration-workplan-form>
                                        <?php endif; ?>
                                        <?php $this->applyTemplateHook("registration-form-view", 'after', [$phase]) ?>
                                    <?php endif ?>
                                <?php endif ?>
                            </template>
                        </mc-accordion>
                    <?php endif ?>
                <?php endforeach ?>

                <?php $this->applyTemplateHook('registration-ficha-tab', 'end', [$entity]) ?>
            </div>
        </mc-tab>

        <mc-tab v-if="entity.opportunity.currentUserPermissions['@control']" label="<?= i::_e('Avaliadores') ?>" slug="valuers">
            <div class="registration__content">
                <mc-tabs>
                <?php
                $phase = $entity;
                while ($phase):
                    $opp = $phase->opportunity;
                    $emc = $opp->evaluationMethodConfiguration ?? null;
                    if ($emc):
                        ?>
                        <mc-tab label="<?= htmlspecialchars($emc->name) ?>" slug="valuers-<?= $opp->id ?>">
                            <mc-card>
                                <registration-evaluation-tab :phase-id="<?= (int) $opp->id ?>"></registration-evaluation-tab>
                            </mc-card>
                        </mc-tab>
                    <?php
                    endif;
                    $appeal_opp = $opp->appealPhase ?? null;
                    if ($appeal_opp && ($appeal_emc = $appeal_opp->evaluationMethodConfiguration ?? null)):
                        ?>
                        <mc-tab label="<?= htmlspecialchars($appeal_emc->name) ?>" slug="valuers-<?= $appeal_opp->id ?>">
                            <mc-card>
                                <registration-evaluation-tab :phase-id="<?= (int) $appeal_opp->id ?>"></registration-evaluation-tab>
                            </mc-card>
                        </mc-tab>
                    <?php
                    endif;
                    $phase = $phase->nextPhase;
                endwhile;
                ?>
                </mc-tabs>
            </div>
        </mc-tab>
        
        <?php $this->applyTemplateHook('single-tab', 'end') ?>
    </mc-tabs>
</div>
