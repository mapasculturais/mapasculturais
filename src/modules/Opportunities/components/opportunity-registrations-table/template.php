<?php
/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->layout = 'entity';

$this->import('
    entity-table
    mc-card
    mc-export-spreadsheet
    mc-icon
    mc-modal
    mc-multiselect
    mc-select
    mc-status
    mc-tag-list
    registration-editable-fields
    v1-embed-tool
');

$entity = $this->controller->requestedEntity;
?>
<div class="opportunity-registration-table grid-12">
    <div v-if="!hideTitle" class="col-12">
        <h2 class="opportunity-status" v-if="phase.publishedRegistrations"><?= i::__("Os resultados já foram publicados") ?></h2>
        <h2 class="opportunity-status" v-if="!phase.publishedRegistrations && isPast()"><?= i::__("A fase já está encerrada") ?></h2>
        <h2 class="opportunity-status" v-if="isHappening() && (!phase.isContinuousFlow || (phase.isContinuousFlow && phase.hasEndDate))"><?= i::__("A fase está em andamento") ?></h2>
        <h2 class="opportunity-status" v-if="isFuture()"><?= i::__("A fase ainda não iniciou") ?></h2>
    </div>
    <template v-if="!isFuture()">
        <template v-if="!hideActions">
            <?php $this->applyTemplateHook('registration-list-actions', 'before', ['entity' => $entity]); ?>
            <div class="col-12 opportunity-registration-table__buttons">
                <?php $this->applyTemplateHook('registration-list-actions', 'begin', ['entity' => $entity]); ?>
                
                <?php $this->applyTemplateHook('registration-list-actions', 'end', ['entity' => $entity]); ?>
            </div>
            <?php $this->applyTemplateHook('registration-list-actions', 'after', ['entity' => $entity]); ?>
        </template>
        <div class="col-12"> 
            <entity-table controller="opportunity" endpoint="findRegistrations" :identifier="identifier" type="registration" :query="query" :limit="100" :sort-options="sortOptions" :order="order" :select="select" :headers="headers" phase:="phase" :columns-config-entity="phase" required="number,options" :visible="visible" :raw-processor="rawProcessor" @clear-filters="clearFilters" @remove-filter="removeFilter($event)" show-index :hide-filters="hideFilters" :hide-sort="hideSort" :hide-actions='hideActions' :hide-header="hideHeader">
                <template #title>
                    <slot name="title"></slot>
                </template>
                
                <?php $this->applyTemplateHook('registration-list-actions-entity-table', 'before', ['entity' => $entity]); ?>
                <template v-if="!hideActions" #actions="{entities,filters,spreadsheetQuery}">
                    <div class="opportunity-registration-table__actions">
                        <h4 class="bold"><?= i::__('Ações:') ?></h4>
                        <div class="opportunity-registration-table__actions-buttons">
                        <?php $this->applyTemplateHook('registration-list-actions-entity-table', 'begin', ['entity' => $entity]); ?>
                            <?php /* R06 (#134) — CA-21: override 2026-11-18 (feedback do teste manual do PR #137): a seleção em lote saiu da tabela (a coluna de seleção quebrava o layout — cabeçalho duplicado) e virou botão na área de ações + modal de seleção. Gates do botão: fase de recurso com gestor @control e método não-técnico (mesma config do init do modal de designação). QA 2026-11-23: rótulo renomeado para deixar claro que a ação MARCA autoaplicação nas designações (não aplica o resultado direto, como o botão "Aplicar resultados das avaliações") e mesmas classes dos botões vizinhos (button button--primary, sem button--md) para altura idêntica. */ ?>
                            <button
                                v-if="appealBulkAutoApplyEnabled"
                                class="button button--primary"
                                title="<?= i::esc_attr__('Abrir seleção em lote para marcar autoaplicação nas designações de correção') ?>"
                                aria-label="<?= i::esc_attr__('Abrir seleção em lote para marcar autoaplicação nas designações de correção') ?>"
                                @click="openAppealBulkAutoApply()">

                                <?= i::__('Autoaplicar nas designações de correção') ?>
                            </button>
                            <?php /* T3 (#156) — RF-A33 (épico #149): download em lote (ZIP) dos termos de execução da fase final, na área de ações da tabela (mesmo slot do "Autoaplicar nas designações"). Visível no mesmo gate da coluna (fase final + exigência ativa + gestor @control); o endpoint GET_executionTermsZip do controller executionTerm recheca @control no servidor e inclui só as inscrições com termo presente (as ausentes não bloqueiam). */ ?>
                            <a
                                v-if="executionTermEnabled"
                                class="button button--primary"
                                :href="executionTermsZipUrl()"
                                title="<?= i::esc_attr__('Baixar todos os termos de execução enviados nesta fase (ZIP)') ?>"
                                aria-label="<?= i::esc_attr__('Baixar todos os termos de execução enviados nesta fase (ZIP)') ?>">

                                <mc-icon name="download"></mc-icon> <?= i::__('Baixar termos de execução') ?>
                            </a>
                            <mc-export-spreadsheet :owner="phase" endpoint="registrations" :params="{entityType: 'registration', '@select': spreadsheetQuery['@select'], '@order': spreadsheetQuery['@order'], query: spreadsheetQuery}" group="registrations-spreadsheets"></mc-export-spreadsheet>
                        <?php $this->applyTemplateHook('registration-list-actions-entity-table', 'end', ['entity' => $entity]); ?>
                        </div>
                    </div>
                </template>
                <?php $this->applyTemplateHook('registration-list-actions-entity-table', 'after', ['entity' => $entity]); ?>

                <template #filters="{entities,filters}">
                    <div class="opportunity-registration-table__multiselects">
                        <mc-select v-if="statusEvaluationResult" class="col-5" :default-value="selectedAvaliation" @change-option="filterAvaliation($event,entities)" placeholder="<?= i::__("Resultado de avaliação") ?>">
                            <option v-for="(item,index) in statusEvaluationResult" :value="index">{{item}}</option>
                        </mc-select>
                        
                        <mc-multiselect class="col-2" :model="selectedStatus" :items="status" placeholder="<?= i::esc_attr__('Status') ?>" @selected="filterByStatus(entities)" @removed="filterByStatus(entities)" hide-filter hide-button></mc-multiselect>
                        
                        <mc-multiselect v-if="categories" class="col-2" :model="selectedCategories" :items="categories" placeholder="<?= i::esc_attr__('Categorias') ?>" @selected="filterByCategories(entities)" @removed="filterByCategories(entities)" hide-filter hide-button></mc-multiselect>

                        <mc-multiselect v-if="proponentTypes" class="col-2" :model="selectedProponentTypes" :items="proponentTypes" placeholder="<?= i::esc_attr__('Tipos de proponente') ?>" @selected="filterByProponentTypes(entities)" @removed="filterByProponentTypes(entities)" hide-filter hide-button></mc-multiselect>

                        <mc-multiselect v-if="ranges" class="col-2" :model="selectedRanges" :items="ranges" placeholder="<?= i::esc_attr__('Faixas') ?>" @selected="filterByRanges(entities)" @removed="filterByRanges(entities)" hide-filter hide-button></mc-multiselect>
                    </div>
                </template>

                <template #advanced-filters="{entities}">
                </template>

                <template #attachments={entity}>
                    <mc-loading :condition="downloadZipInLoanding(entity)"></mc-loading>
                    <a href="#"  v-if="!downloadZipInLoanding(entity)" @click.prevent="generateOrDownloadZip(entity)" ><?= i::__('Anexo') ?></a>
                </template>

                <template #status="{entity}">
                    <mc-select
                        v-if="!statusNotEditable"
                        :key="'status-' + entity.id + '-' + statusSelectKey(entity)"
                        small
                        :default-value="entity.status"
                        @change-option="setStatus($event, entity)">
                        <mc-status v-for="item in statusDict" :value="item.value" :status-name="item"></mc-status>
                    </mc-select>
                    
                    <mc-status v-if="statusNotEditable" :value="getStatus(entity.status).status" :status-name="getStatus(entity.status).label"></mc-status>
                </template>

                <template #tiebreaker="{entity}"> 
                    <template v-if="entity.tiebreaker">
                        <div v-for="(item, key) in entity.tiebreaker">
                            {{key}}: <strong>{{item}}</strong>
                        </div>
                    </template>
                </template>

                <template #usingQuota="{entity}"> 
                    <div style="white-space: pre-line;">
                        {{entity.usingQuota}}
                    </div>
                </template>

                <template #quotas="{entity}"> 
                    <div v-if="entity.quotas?.length > 0" v-for="quota in entity.quotas">
                        {{quota}}
                    </div>
                    <span v-else>&nbsp;</span>
                </template>

                <template #appliedPointReward="{entity}">
                    <template v-if="entity.appliedPointReward && entity.appliedPointReward.raw != null">
                        <div class="entity-table__applied-point-reward">
                            <template v-if="entity.appliedPointReward.type === 'fixed'">
                                <span v-if="entity.appliedPointReward.fixed > 0">+{{ entity.appliedPointReward.fixed }} pt(s)</span>
                                <span v-else>&nbsp;</span>
                            </template>
                            <template v-else>
                                <span v-if="entity.appliedPointReward.percentage > 0">{{ entity.appliedPointReward.percentage }}%</span>
                                <span v-else>&nbsp;</span>
                            </template>
                        </div>
                    </template>
                    <span v-else>&nbsp;</span>
                </template>

                <template #consolidatedResult="{entity}">
                    {{consolidatedResultToString(entity)}}
                </template>

                <!-- F4 (#20) — CA-11: médias por inscrição -->
                <template #averageOriginalScore="{entity}">
                    {{ formatScoreColumn(entity.averageOriginalScore) }}
                </template>

                <template #averageCorrectedScore="{entity}">
                    {{ formatScoreColumn(entity.averageCorrectedScore) }}
                </template>

                <template #scoreDifference="{entity}">
                    <span
                        v-if="entity.scoreDifference !== null && entity.scoreDifference !== undefined"
                        class="semibold"
                        :class="entity.scoreDifference > 0
                            ? 'success__color'
                            : (entity.scoreDifference < 0 ? 'danger__color' : '')">
                        {{ formatScoreColumn(entity.scoreDifference) }}
                    </span>
                    <span v-else>-</span>
                </template>

                <template #agent="{entity}">
                    <a :href="entity.owner?.singleUrl">{{entity.owner?.name}}</a>
                </template>

                <template #number="{entity}">
                    <a :href="entity.singleUrl">{{entity.number}}</a>
                </template>

                 <template #singleUrl="{entity}">
                    <a :href="entity.singleUrl">{{entity.singleUrl}}</a>
                </template>

                <template #eligible="{entity}">
                    <span v-if="entity.eligible === true || entity.eligible === 'true' || entity.eligible === 1"><?= i::__('Sim') ?></span>
                    <span v-else-if="entity.eligible === false || entity.eligible === 'false' || entity.eligible === 0"><?= i::__('Não') ?></span>
                    <span v-else>&nbsp;</span>
                </template>

                <template #appliedForQuota="{entity}">
                    <span v-if="entity.appliedForQuota === true || entity.appliedForQuota === 'true' || entity.appliedForQuota === 1 || entity.appliedForQuota === '1'"><?= i::__('Sim') ?></span>
                    <span v-else><?= i::__('Não') ?></span>
                </template>

                <template #editable={entity}>
                    <registration-editable-fields :registration="entity">
                        <template #default="{modal}">
                            <button v-if="!statusEditRegistration(entity)" class="button button--icon button--sm button--text opportunity-registration-table__edit">
                                <?= i::__('Inscrição em andamento') ?>
                            </button>

                            <button v-if="statusEditRegistration(entity) === 'notEditable'" class="button button--icon button--sm button--text opportunity-registration-table__edit">
                                <?= i::__('Inscrição não enviada') ?>
                            </button>
                            
                            <button @click="modal.open()" v-if="statusEditRegistration(entity) === 'editable'" class="button button--icon button--sm button--text opportunity-registration-table__edit">
                                <mc-icon name="edit"></mc-icon> <?= i::__('Abrir para edição') ?>
                            </button>

                            <button @click="modal.open()" v-if="statusEditRegistration(entity) == 'open'" class="button button--icon button--sm button--text opportunity-registration-table__edit-open">
                                <mc-icon name="exclamation"></mc-icon> {{entity.editableUntil.date('2-digit year')}} {{entity.editableUntil.time('numeric')}}
                            </button>

                            <button @click="modal.open()" v-if="statusEditRegistration(entity) == 'sent'" class="button button--icon button--sm button--text opportunity-registration-table__edit-sent">
                                <mc-icon name="circle-checked"></mc-icon> {{entity.editSentTimestamp.date('2-digit year')}} {{entity.editableUntil.time('numeric')}}
                            </button>

                            <button @click="modal.open()" v-if="statusEditRegistration(entity) == 'missed'" class="button button--icon button--sm button--text opportunity-registration-table__edit-missed">
                                <mc-icon name="exclamation"></mc-icon> {{entity.editableUntil.date('2-digit year')}} {{entity.editableUntil.time('numeric')}}
                            </button>
                        </template>
                    </registration-editable-fields>
                </template>

                <template #goalStatuses="{entity}">
                    <a v-if="entity.goalStatuses" :href="entity.singleUrl + '#ficha'" class="entity-table__goals">{{entity.goalStatuses['10']}}/{{entity.goalStatuses.numGoals}} <?= i::__('concluídas') ?></a>
                </template>

                <?php /* F1 (#17) — override 2026-09-08: ação de designação de correção na lista da FASE DE RECURSO — botão apenas nas linhas com status Deferido (10), valor nativo da lista (a coluna em si só existe em contexto elegível: fase de recurso ativa, pai técnico, gestor com @control na fase pai, via config do opportunity-appeal-correction-assignment). O clique deriva a inscrição da fase principal e abre o modal de designação (F2), que exibe acompanhamento quando já existem designações. */ ?>
                <template #appealCorrection="{entity}">
                    <button v-if="entity.status == 10" class="button button--icon button--sm button--text opportunity-registration-table__appeal-correction" @click="openAppealCorrectionAssignment(entity)">
                        <mc-icon name="edit"></mc-icon> <?= i::__('Designar correção') ?>
                    </button>
                    <span v-else>&nbsp;</span>
                </template>

                <?php /* T4 (#157) — RF-A34 (épico #149): coluna "Termo de execução" na lista de inscritos da FASE FINAL — visível apenas com a exigência ativa e gestor @control (gate via $MAPAS.config.executionTermActions, injetado pelo init do componente execution-term-actions; a presença da chave já carrega a checagem de permissão). Ações POR INSCRIÇÃO (não lote): prorrogar o prazo individual e dispensar/remover dispensa da exigência — ambas abrem o modal execution-term-actions por evento global (mesmo padrão do CA-21/F1), que grava pelo controller executionTerm com @control rechecado no servidor. Botões só nas linhas selecionadas (status 10), espelhando Term::applies(). T3 (#156) — RF-A33: a mesma coluna exibe o STATUS DERIVADO do termo (Rascunho / Pendente / Perdeu prazo — chave virtual executionTermStatus, computada em lote no ApiQuery(registration).findResult; null nas linhas fora da exigência, que ficam com traço) e o link de download individual do termo (executionTermFile.url — rota nativa file/privateFile, que recheca a permissão no arquivo). */ ?>
                <template #executionTerm="{entity, refresh}">
                    <div v-if="entity.status == 10" class="opportunity-registration-table__execution-term">
                        <?php /* QA (#156/#157): sem o traço ("-") quando o status derivado é null — a primeira linha da célula compõe o badge de status (ou "Dispensada") + o botão Baixar. */ ?>
                        <div v-if="entity.executionTermStatus || entity.executionTermExempt || entity.executionTermFile" class="opportunity-registration-table__execution-term-summary">
                            <span v-if="entity.executionTermStatus" class="opportunity-registration-table__execution-term-status semibold" :class="executionTermStatusClass(entity.executionTermStatus)">
                                {{ executionTermStatusLabel(entity.executionTermStatus) }}
                            </span>
                            <span v-if="entity.executionTermExempt" class="opportunity-registration-table__execution-term-exempt semibold">
                                <?= i::__('Dispensada') ?>
                            </span>
                            <a v-if="entity.executionTermFile" :href="entity.executionTermFile.url" class="button button--icon button--sm button--text" :title="entity.executionTermFile.name" download>
                                <mc-icon name="download"></mc-icon> <?= i::__('Baixar') ?>
                            </a>
                        </div>

                        <span v-if="entity.executionTermDeadline && !entity.executionTermExempt" class="opportunity-registration-table__execution-term-deadline">
                            <?= i::__('Prazo individual') ?>: <strong>{{ formatExecutionTermDate(entity.executionTermDeadline) }}</strong>
                        </span>

                        <?php /* QA (#157): ações por linha com presença de botão — Prorrogar prazo (primary-outline), Dispensar (danger-outline, variante com escopo no style.css do componente) e Remover dispensa. */ ?>
                        <div class="opportunity-registration-table__execution-term-actions">
                            <template v-if="entity.executionTermExempt">
                                <button class="button button--icon button--sm button--primary-outline" @click="openExecutionTermActions(entity, 'removeExemption', refresh)">
                                    <mc-icon name="close"></mc-icon> <?= i::__('Remover dispensa') ?>
                                </button>
                            </template>
                            <template v-else>
                                <button class="button button--icon button--sm button--primary-outline" @click="openExecutionTermActions(entity, 'extend', refresh)">
                                    <mc-icon name="clock"></mc-icon> <?= i::__('Prorrogar prazo') ?>
                                </button>
                                <button class="button button--icon button--sm button--danger-outline" @click="openExecutionTermActions(entity, 'exempt', refresh)">
                                    <mc-icon name="circle-checked"></mc-icon> <?= i::__('Dispensar') ?>
                                </button>
                            </template>
                        </div>
                    </div>
                    <span v-else>&nbsp;</span>
                </template>

            </entity-table>
        </div>
    </template>

    <mc-modal
        ref="statusConfirmModal"
        teleport="body"
        classes="opportunity-registration-table__status-confirm"
        :title="text('confirmar saída de selecionada título')"
        @close="onStatusConfirmClose">
        <template #button><span></span></template>

        <p>{{ text('confirmar saída de selecionada') }}</p>

        <template #actions>
            <button class="button button--text" @click="cancelStatusChange()">
                {{ text('confirmar saída de selecionada não') }}
            </button>
            <button class="button button--primary" @click="confirmStatusChange()">
                {{ text('confirmar saída de selecionada sim') }}
            </button>
        </template>
    </mc-modal>
</div>