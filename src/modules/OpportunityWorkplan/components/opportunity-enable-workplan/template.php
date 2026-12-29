<?php

/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    mc-tag-list
    mc-icon
    mc-modal
');
?>
<div class="col-12 opportunity-enable-workplan" v-if="entity.isFirstPhase">
    <div class="col-12 disabled-workplan" v-if="entity.enableWorkplan">
        <mc-confirm-button @confirm="actionDisabledWorkplan()">
            <template #button="{open}">
                <button class="button button--delete button--icon button--sm" @click="open()">
                    <mc-icon class="icon-workplandisabled" name="trash"></mc-icon> 
                </button>
            </template>
            <template #message="message">
                <h3>{{ `Você deseja desativar o ${getWorkplanLabelDefault}?` }}</h3><br>
                <p>
                    {{ `Todas as configurações e alterações realizadas serão perdidas definitivamente.` }}
                </p>
            </template>
        </mc-confirm-button>
    </div>
    <h4 class="bold opportunity-enable-workplan__title">
        {{ getWorkplanLabelDefault }}
   
        <mc-modal title="<?= i::esc_attr__('Editar rótulo') ?>" v-if="entity.enableWorkplan">
            <h4><?= i::__('Rótulo: plano de metas') ?></h4>
            <div class="field col-12">
                <div class="field__group">
                    <label class="field__group">
                        {{ `Escreva um rótulo personalizado para "${getWorkplanLabelDefault}"` }}
                    </label>
                    <input type="text" v-model="entity.workplanLabelDefault">
                </div>
            </div>

            <template #actions="modal">
                <button class="button" @click="modal.close()"><?= i::__('Cancelar') ?></button>
                <button class="button button--primary" @click="changeLabels(modal)"><?= i::__('Alterar') ?></button>
            </template>

            <template #button="modal">
                <a  href="#"  @click="modal.open()"><mc-icon class="edit" name="edit"></mc-icon></a>
            </template>
        </mc-modal>
        
    </h4>
    <h6>{{ `Configurar parâmetros do ${getWorkplanLabelDefault}` }}</h6>
    <div class="opportunity-enable-workplan__content">
        <div class="col-12" v-if="!entity.enableWorkplan">
            <button class="button button--primary button--icon" @click="actionEnabledWorkplan()">
                <mc-icon name="add"></mc-icon><label>{{ `Configurar ${getWorkplanLabelDefault}` }}</label>
            </button>
        </div>

        <div v-if="entity.enableWorkplan">
            <div id="data-project" class="opportunity-enable-workplan__block col-12">
                <h4 class="bold opportunity-enable-workplan__title"><?= i::__('Duração do projeto') ?></h4>
                <div class="field col-12">
                    <div class="field__group">
                        <label class="field__checkbox">
                            <input type="checkbox" v-model="entity.workplan_dataProjectInformCulturalArtisticSegment" @click="autoSave()" /><?= i::__("Informar segmento artístico-cultural") ?>
                        </label>
                        <label v-if="entity.workplan_dataProjectInformCulturalArtisticSegment" class="field__checkbox field__checkbox--sub">
                            <input type="checkbox" v-model="entity.workplan_dataProjectRequireCulturalArtisticSegment" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                        </label>
                    </div>

                    <div class="field__group">
                        <label class="field__checkbox">
                            <input type="checkbox" v-model="entity.workplan_dataProjectlimitMaximumDurationOfProjects" @click="autoSave()" /><?= i::__("Limitar a duração máxima dos projetos") ?>
                        </label>
                    </div>

                    <div class="field__group">
                        <label class="field__group">
                            <?php i::_e('Duração máxima (meses):') ?>
                        </label>
                        <input type="number" class="field__limits" min="1" :disabled="!entity.workplan_dataProjectlimitMaximumDurationOfProjects" v-model.number="entity.workplan_dataProjectmaximumDurationInMonths" @change="saveMaximumDurationInMonths()">
                    </div>
                </div>
            </div>
            <div id="data-metas" class="opportunity-enable-workplan__block col-12">
                <h4 class="bold opportunity-enable-workplan__title">
                    {{ getGoalLabelDefault }}  
                    <mc-modal title="<?= i::esc_attr__('Editar rótulo') ?>">
                        <h4><?= i::__('Rótulo: Meta') ?></h4>
                        <div class="field col-12">
                            <div class="field__group">
                                <label class="field__group">
                                    {{ `Escreva um rótulo personalizado para "${getGoalLabelDefault}"` }}
                                </label>
                                <input type="text" v-model="entity.goalLabelDefault">
                            </div>
                        </div>

                        <template #actions="modal">
                            <button class="button" @click="modal.close()"><?= i::__('Cancelar') ?></button>
                            <button class="button button--primary" @click="changeLabels(modal)"><?= i::__('Alterar') ?></button>
                        </template>

                        <template #button="modal">
                            <a href="#" @click="modal.open()"><mc-icon class="edit" name="edit"></mc-icon></a>
                        </template>
                    </mc-modal>  
                </h4>
                <h6>
                    {{ `As ${getGoalLabelDefault} são constituídas por uma ou mais ${getDeliveryLabelDefault}` }}
                </h6>
                <div class="field col-12">
                    <div class="field__group">
                        <label class="field__checkbox">
                            <input type="checkbox" v-model="entity.workplan_goalInformTitle" @click="autoSave()" /><?= i::__("Informar título da meta") ?>
                        </label>
                        <label v-if="entity.workplan_goalInformTitle" class="field__checkbox field__checkbox--sub">
                            <input type="checkbox" v-model="entity.workplan_goalRequireTitle" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                        </label>
                    </div>

                    <div class="field__group">
                        <label class="field__checkbox">
                            <input type="checkbox" v-model="entity.workplan_goalInformDescription" @click="autoSave()" /><?= i::__("Informar descrição da meta") ?>
                        </label>
                        <label v-if="entity.workplan_goalInformDescription" class="field__checkbox field__checkbox--sub">
                            <input type="checkbox" v-model="entity.workplan_goalRequireDescription" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                        </label>
                    </div>

                    <div class="field__group">
                        <label class="field__checkbox">
                            <input type="checkbox" v-model="entity.workplan_metaInformTheStageOfCulturalMaking" @click="autoSave()" /><?= i::__("Informar a etapa do fazer cultural") ?>
                        </label>
                    </div>

                    <div class="field__group">
                        <label class="field__checkbox">
                            <input type="checkbox" v-model="entity.workplan_metaLimitNumberOfGoals" @click="autoSave()" />
                            {{ `Limitar número de ${getGoalLabelDefault}` }}
                        </label>
                    </div>

                    <div class="field__group">
                        <label>
                            {{ `Limitar número de ${getGoalLabelDefault}:` }}
                        </label>
                        <input type="number" class="field__limits" min="1" :disabled="!entity.workplan_metaLimitNumberOfGoals" v-model="entity.workplan_metaMaximumNumberOfGoals" @change="autoSave()">
                    </div>
                </div>
            </div>
            <div id="data-delivery" class="opportunity-enable-workplan__block  col-12">
                <h4 class="bold opportunity-enable-workplan__title">
                    {{ `${getDeliveryLabelDefault}` }}
                    <mc-modal title="<?= i::esc_attr__('Editar rótulo') ?>">
                        <h4><?= i::__('Rótulo: Entrega') ?></h4>
                        <div class="field col-12">
                            <div class="field__group">
                                <label class="field__group">
                                    {{ `Escreva um rótulo personalizado para "${getDeliveryLabelDefault}"` }}
                                </label>
                                <input type="text" v-model="entity.deliveryLabelDefault">
                            </div>
                        </div>

                        <template #actions="modal">
                            <button class="button" @click="modal.close()"><?= i::__('Cancelar') ?></button>
                            <button class="button button--primary" @click="changeLabels(modal)"><?= i::__('Alterar') ?></button>
                        </template>

                        <template #button="modal">
                            <a href="#" @click="modal.open()"><mc-icon class="edit" name="edit"></mc-icon></a>
                        </template>
                    </mc-modal>  
                </h4>
                <h6>
                    {{ `${getDeliveryLabelDefault} são os produtos, serviços ou atividades culturais resultantes do projeto fomentado.` }}
                </h6>
                <div class="field col-12">
                    <div class="field__group">
                        <label class="field__checkbox">
                            <input type="checkbox" v-model="entity.workplan_deliveryReportTheDeliveriesLinkedToTheGoals" @click="autoSave()" />
                            {{ `Informar as ${getDeliveryLabelDefault} vinculadas as ${getGoalLabelDefault}` }}
                        </label>
                    </div>

                    <div v-if="entity.workplan_deliveryReportTheDeliveriesLinkedToTheGoals">                    
                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryLimitNumberOfDeliveries" @click="autoSave()" />
                                {{ `Limitar número de ${getDeliveryLabelDefault}` }}
                            </label>
                        </div>

                        <div class="field__group mt">
                            <label class="field__group">
                                {{ `Número máximo de ${getDeliveryLabelDefault}` }}
                            </label>
                            <input type="number" class="field__limits" min="1" :disabled="!entity.workplan_deliveryLimitNumberOfDeliveries" v-model.number="entity.workplan_deliveryMaximumNumberOfDeliveries" @change="saveMaximumNumberOfDeliveries()">
                        </div>
                    </div>
                </div>

                <div v-if="entity.workplan_deliveryReportTheDeliveriesLinkedToTheGoals" id="data-registration" class="opportunity-enable-workplan__block  col-12">
                    <h4 class="bold opportunity-enable-workplan__title"><?= i::__('Inscrição') ?></h4>
                    <h6><?= $this->text('header-description', i::__('As informações que forem marcadas abaixo poderão ser configuradas como obrigatórias ou opcionais no momento de inscrição.')) ?></h6>
                    <div class="field col-12">

                        <h4 class="config-section-header"><?= i::__("Entregas, execução e receita") ?></h4>
                        <p class="config-section-description"><?= i::__("Características básicas da entrega, localização, público e aspectos financeiros") ?></p>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformDeliveryPeriod" @click="autoSave()" /><?= i::__("Informar período de realização") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformDeliveryPeriod" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireDeliveryPeriod" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_registrationReportTheNumberOfParticipants" @click="autoSave()" /><?= i::__("Informar a quantidade estimada de público") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_registrationReportTheNumberOfParticipants" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireExpectedNumberPeople" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>
                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_registrationInformCulturalArtisticSegment" @click="autoSave()" /><?= i::__("Informar segmento artístico-cultural") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_registrationInformCulturalArtisticSegment" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireSegment" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformArtChainLink" @click="autoSave()" /><?= i::__("Informar principal elo das artes acionado") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformArtChainLink" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireArtChainLink" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformTotalBudget" @click="autoSave()" /><?= i::__("Informar orçamento total") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformTotalBudget" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireTotalBudget" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformNumberOfCities" @click="autoSave()" /><?= i::__("Informar número de municípios") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformNumberOfCities" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireNumberOfCities" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformNumberOfNeighborhoods" @click="autoSave()" /><?= i::__("Informar número de bairros") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformNumberOfNeighborhoods" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireNumberOfNeighborhoods" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformMediationActions" @click="autoSave()" /><?= i::__("Informar ações de mediação/formação de público") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformMediationActions" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireMediationActions" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformPaidStaffByRole" @click="autoSave()" /><?= i::__("Informar pessoas remuneradas por função") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformPaidStaffByRole" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequirePaidStaffByRole" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_registrationReportExpectedRenevue" @click="autoSave()" /><?= i::__("Informar receita prevista") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformRevenueType" @click="autoSave()" /><?= i::__("Informar tipo de receita previsto") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformRevenueType" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireRevenueType" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformCommercialUnits" @click="autoSave()" /><?= i::__("Informar unidades para comercialização") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformCommercialUnits" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireCommercialUnits" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                            <label v-if="entity.workplan_deliveryInformCommercialUnits" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireUnitPrice" @click="autoSave()" /><?= i::__("Obrigatório (valor unitário)") ?>
                            </label>
                        </div>

                        <h4 class="config-section-header"><?= i::__("Equipe, diversidade e acesso") ?></h4>
                        <p class="config-section-description"><?= i::__("Composição da equipe, estratégias de inclusão e práticas socioambientais") ?></p>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformTeamComposition" @click="autoSave()" /><?= i::__("Informar composição da equipe (gênero e raça/cor)") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformTeamComposition" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireTeamCompositionGender" @click="autoSave()" /><?= i::__("Obrigatório (gênero)") ?>
                            </label>
                            <label v-if="entity.workplan_deliveryInformTeamComposition" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireTeamCompositionRace" @click="autoSave()" /><?= i::__("Obrigatório (raça/cor)") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformCommunityCoauthors" @click="autoSave()" /><?= i::__("Informar envolvimento de comunidades como coautores") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformCommunityCoauthors" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireCommunityCoauthorsDetail" @click="autoSave()" /><?= i::__("Obrigatório (detalhamento)") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformTransInclusion" @click="autoSave()" /><?= i::__("Informar estratégias de inclusão Trans e Travestis") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformTransInclusion" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireTransInclusionActions" @click="autoSave()" /><?= i::__("Obrigatório (ações)") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformAccessibilityPlan" @click="autoSave()" /><?= i::__("Informar medidas de acessibilidade previstas") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformAccessibilityPlan" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireExpectedAccessibilityMeasures" @click="autoSave()" /><?= i::__("Obrigatório (medidas)") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformEnvironmentalPractices" @click="autoSave()" /><?= i::__("Informar práticas socioambientais") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformEnvironmentalPractices" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireEnvironmentalPracticesDescription" @click="autoSave()" /><?= i::__("Obrigatório (descrição)") ?>
                            </label>
                        </div>

                        <h4 class="config-section-header"><?= i::__("Comunicação e registro") ?></h4>
                        <p class="config-section-description"><?= i::__("Estratégias de divulgação, inovação e documentação do projeto") ?></p>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformPressStrategy" @click="autoSave()" /><?= i::__("Informar estratégias de comunicação") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformPressStrategy" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireHasPressStrategy" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformCommunicationChannels" @click="autoSave()" /><?= i::__("Informar canais de comunicação") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformCommunicationChannels" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireCommunicationChannels" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformInnovation" @click="autoSave()" /><?= i::__("Informar ações de experimentação/inovação") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformInnovation" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireInnovationTypes" @click="autoSave()" /><?= i::__("Obrigatório (tipos)") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_deliveryInformDocumentationTypes" @click="autoSave()" /><?= i::__("Informar tipo de documentação") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_deliveryInformDocumentationTypes" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_deliveryRequireDocumentationTypes" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>
                    </div>
                </div>
                <div v-if="entity.workplan_deliveryReportTheDeliveriesLinkedToTheGoals" id="data-monitoring" class="opportunity-enable-workplan__block  col-12">
                    <h4 class="bold opportunity-enable-workplan__title"><?= i::__('Monitoramento') ?></h4>
                    <h6><?= $this->text('header-description', i::__('As informações marcadas abaixo poderão ser configuradas como obrigatórias ou opcionais no monitoramento.')) ?></h6>
                    <div class="field col-12">

                        <h4 class="config-section-header"><?= i::__("Execução e público") ?></h4>
                        <p class="config-section-description"><?= i::__("Informações sobre realização, público alcançado e acessibilidade") ?></p>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformTheFormOfAvailability" @click="autoSave()" /><?= i::__("Informar forma de disponibilização") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformTheFormOfAvailability" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireAvailabilityType" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformAccessibilityMeasures" @click="autoSave()" /><?= i::__("Informar as medidas de acessibilidade") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformAccessibilityMeasures" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireAccessibilityMeasures" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringProvideTheProfileOfParticipants" @click="autoSave()" /><?= i::__("Informar o perfil do público") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringProvideTheProfileOfParticipants" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireParticipantProfile" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformNumberOfParticipants" @click="autoSave()" /><?= i::__("Informar número de participantes executado") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformNumberOfParticipants" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireNumberOfParticipants" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformThePriorityAudience" @click="autoSave()" /><?= i::__("Informar os territórios prioritários") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformThePriorityAudience" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequirePriorityAudience" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <h4 class="config-section-header"><?= i::__("Dados executados") ?></h4>
                        <p class="config-section-description"><?= i::__("Valores e quantidades realizadas durante a execução do projeto") ?></p>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringReportExecutedRevenue" @click="autoSave()" /><?= i::__("Informar receita executada") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringReportExecutedRevenue" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireExecutedRevenue" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformExecutedDeliveryPeriod" @click="autoSave()" /><?= i::__("Informar período executado de realização") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformExecutedDeliveryPeriod" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireExecutedDeliveryPeriod" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformExecutedTotalBudget" @click="autoSave()" /><?= i::__("Informar orçamento total executado") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformExecutedTotalBudget" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireExecutedTotalBudget" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformRevenueType" @click="autoSave()" /><?= i::__("Informar tipo de receita executada") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformRevenueType" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireRevenueType" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformNumberOfCities" @click="autoSave()" /><?= i::__("Informar número de municípios executados") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformNumberOfCities" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireNumberOfCities" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformNumberOfNeighborhoods" @click="autoSave()" /><?= i::__("Informar número de bairros executados") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformNumberOfNeighborhoods" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireNumberOfNeighborhoods" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformMediationActions" @click="autoSave()" /><?= i::__("Informar ações de mediação executadas") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformMediationActions" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireMediationActions" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformCommercialUnits" @click="autoSave()" /><?= i::__("Informar unidades comercializadas executadas") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformCommercialUnits" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireCommercialUnits" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                            <label v-if="entity.workplan_monitoringInformCommercialUnits" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireUnitPrice" @click="autoSave()" /><?= i::__("Obrigatório (valor unitário)") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformPaidStaffByRole" @click="autoSave()" /><?= i::__("Informar pessoas remuneradas executadas por função") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformPaidStaffByRole" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequirePaidStaffByRole" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformTeamComposition" @click="autoSave()" /><?= i::__("Informar composição da equipe executada (gênero e raça/cor)") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformTeamComposition" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireTeamCompositionGender" @click="autoSave()" /><?= i::__("Obrigatório (gênero)") ?>
                            </label>
                            <label v-if="entity.workplan_monitoringInformTeamComposition" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireTeamCompositionRace" @click="autoSave()" /><?= i::__("Obrigatório (raça/cor)") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformArtChainLink" @click="autoSave()" /><?= i::__("Informar principal elo das artes acionado (executado)") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformArtChainLink" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireArtChainLink" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformCommunicationChannels" @click="autoSave()" /><?= i::__("Informar canais de comunicação utilizados (executado)") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformCommunicationChannels" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireCommunicationChannels" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformSegmentDelivery" @click="autoSave()" /><?= i::__("Informar segmento artístico-cultural executado") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformSegmentDelivery" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireSegmentDelivery" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformCommunityCoauthors" @click="autoSave()" /><?= i::__("Informar coautoria/coexecução executada com comunidades/coletivos") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformCommunityCoauthors" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireHasCommunityCoauthors" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                            <label v-if="entity.workplan_monitoringInformCommunityCoauthors" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireCommunityCoauthorsDetail" @click="autoSave()" /><?= i::__("Obrigatório (detalhamento)") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformTransInclusion" @click="autoSave()" /><?= i::__("Informar estratégias executadas de inclusão Trans e Travestis") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformTransInclusion" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireHasTransInclusionStrategy" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                            <label v-if="entity.workplan_monitoringInformTransInclusion" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireTransInclusionActions" @click="autoSave()" /><?= i::__("Obrigatório (ações)") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformAccessibilityPlan" @click="autoSave()" /><?= i::__("Informar medidas de acessibilidade executadas") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformAccessibilityPlan" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireHasAccessibilityPlan" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                            <label v-if="entity.workplan_monitoringInformAccessibilityPlan" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireExpectedAccessibilityMeasures" @click="autoSave()" /><?= i::__("Obrigatório (medidas)") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformEnvironmentalPractices" @click="autoSave()" /><?= i::__("Informar práticas socioambientais executadas") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformEnvironmentalPractices" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireHasEnvironmentalPractices" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                            <label v-if="entity.workplan_monitoringInformEnvironmentalPractices" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireEnvironmentalPracticesDescription" @click="autoSave()" /><?= i::__("Obrigatório (detalhamento)") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformPressStrategy" @click="autoSave()" /><?= i::__("Informar estratégia executada de relacionamento com imprensa") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformPressStrategy" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireHasPressStrategy" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformExecutedCommunicationStrategies" @click="autoSave()" /><?= i::__("Informar estratégias de comunicação executadas") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformExecutedCommunicationStrategies" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireExecutedCommunicationStrategies" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformInnovation" @click="autoSave()" /><?= i::__("Informar ações executadas de experimentação/inovação") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformInnovation" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireHasInnovationAction" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                            <label v-if="entity.workplan_monitoringInformInnovation" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireInnovationTypes" @click="autoSave()" /><?= i::__("Obrigatório (tipos)") ?>
                            </label>
                        </div>

                        <div class="field__group">
                            <label class="field__checkbox">
                                <input type="checkbox" v-model="entity.workplan_monitoringInformDocumentationTypes" @click="autoSave()" /><?= i::__("Informar tipos de documentação produzida") ?> {{ `da ${pluralParaSingular(getDeliveryLabelDefault)}` }}
                            </label>
                            <label v-if="entity.workplan_monitoringInformDocumentationTypes" class="field__checkbox field__checkbox--sub">
                                <input type="checkbox" v-model="entity.workplan_monitoringRequireDocumentationTypes" @click="autoSave()" /><?= i::__("Obrigatório") ?>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>
<div class="config-phase__line col-12"></div>
