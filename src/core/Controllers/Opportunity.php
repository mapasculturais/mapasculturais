<?php
namespace MapasCulturais\Controllers;

use DateTime;
use Exception;
use MapasCulturais\i;
use MapasCulturais\API;
use MapasCulturais\App;
use MapasCulturais\Traits;
use MapasCulturais\ApiQuery;
use MapasCulturais\Entities;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\RegistrationEvaluation;
use MapasCulturais\Entities\EvaluationMethodConfiguration;
use MapasCulturais\Entities\Opportunity as EntitiesOpportunity;
use MapasCulturais\Utils;
use Opportunities\Jobs\ImportFields;

/**
 * Opportunity Controller
 *
 * By default this controller is registered with the id 'opportunity'.
 *
 *  @property-read \MapasCulturais\Entities\Opportunity $requestedEntity The Requested Entity
 */
class Opportunity extends EntityController {
    use Traits\ControllerUploads,
        Traits\ControllerTypes,
        Traits\ControllerMetaLists,
        Traits\ControllerAgentRelation,
        Traits\ControllerSealRelation,
        Traits\ControllerSoftDelete,
        Traits\ControllerChangeOwner,
        Traits\ControllerDraft,
        Traits\ControllerArchive,
        Traits\ControllerAPI,
        Traits\EntityOpportunityDuplicator,
        Traits\ControllerAPINested,
        Traits\EntityOpportunityDuplicator,
        Traits\EntityManagerModel,
        Traits\ControllerLock,
        Traits\EntityOpportunityDuplicator,
        Traits\EntityManagerModel,
        Traits\ControllerEntityActions {
            Traits\ControllerEntityActions::PATCH_single as _PATCH_single;
        }

    /**
     * Atualiza parcialmente uma oportunidade.
     *
     * Este método sobrescreve o comportamento padrão para permitir alterar
     * o tipo de objeto e entidade proprietária da oportunidade.
     *
     * @param mixed $data Dados para atualização
     * @return void
     */
    function PATCH_single($data = null)
    {
        $app = App::i();

        if (isset($this->data['objectType']) && isset($this->data['ownerEntity'])) {
            $entity = $app->repo($this->data['objectType'])->find($this->data['ownerEntity']);
            $entity->checkPermission('@control');

            $app->em->beginTransaction();
            
            $app->em->getConnection()->update('opportunity', [
                    'object_type' => $entity->getClassName(), 
                    'object_id' => $entity->id
                ], ['id' => $this->data['id']]);

            $app->hook('request.finish', function () use($app) {
                $app->em->commit();
            });
        }
        
        self::_PATCH_single();
    }
    
    /**
     * Exibe o formulário de criação de oportunidade.
     *
     * Este método sobrescreve o comportamento padrão para permitir a definição
     * da entidade relacionada à oportunidade.
     *
     * @return void
     */
    function GET_create() {
        // @TODO: definir entitidade relacionada

        parent::GET_create();
    }

    /**
     * Cria uma nova oportunidade.
     *
     * Este método determina automaticamente o tipo de oportunidade com base
     * no parâmetro 'objectType' ou 'parent' fornecido nos dados da requisição.
     * Os tipos suportados são: agent, event, space, project.
     *
     * @param mixed $data Dados da oportunidade a ser criada
     * @return void
     */
    function POST_index($data = null)
    {
        $classes = [
            'agent' => Entities\AgentOpportunity::class,
            'event' => Entities\EventOpportunity::class,
            'space' => Entities\SpaceOpportunity::class,
            'project' => Entities\ProjectOpportunity::class,
        ]; 

        if(isset($this->data['objectType']) ){
            $this->entityClassName = $classes[$this->data['objectType']];    
        } elseif(isset($this->data['parent'])){
            $parent = $this->repo()->find($this->data['parent']);
            if($parent){
                $this->entityClassName = get_class($parent);   
            }
        } else {
            $this->errorJson(['objectType' => [i::__('A entidade é obrigatória')]]);
        }


        parent::POST_index($this->data);
    }

    /**
     * Envia as avaliações por email para os usuários.
     *
     * Esta ação requer autenticação e permissão na oportunidade.
     * Envia emails com os resultados das avaliações para os proponentes
     * das inscrições.
     *
     * @return void
     */
    function ALL_sendEvaluations(){
        $this->requireAuthentication();

        $app = App::i();

        $opportunity = $this->requestedEntity;

        if(!$opportunity)
            $app->pass();

        $opportunity->sendUserEvaluations();

        if($this->isAjax()){
            $this->json($opportunity);
        }else{
            $referer = $app->request->getReferer();
            $app->redirect($referer[0]);
        }
    }

    /**
     * Publica as inscrições de uma oportunidade.
     *
     * Esta ação requer autenticação e permissão na oportunidade.
     * Torna as inscrições visíveis publicamente, alterando seu status
     * para publicado.
     *
     * @return void
     */
    function ALL_publishRegistrations(){
        $this->requireAuthentication();

        $app = App::i();

        $opportunity = $this->requestedEntity;

        $opportunity->registerRegistrationMetadata();

        if(!$opportunity)
            $app->pass();

        $opportunity->publishRegistrations();

        if($this->isAjax()){
            $this->json($opportunity);
        }else{
            $app->redirect($app->request->getReferer());
        }
    }

    /**
     * Publica o resultado preliminar das inscrições (APPEAL_TWO_STAGE_PUBLISH).
     */
    function ALL_publishPreliminaryRegistrations(){
        $this->requireAuthentication();

        $app = App::i();

        $opportunity = $this->requestedEntity;

        if(!$opportunity) {
            $app->pass();
        }

        $opportunity->registerRegistrationMetadata();
        $opportunity->publishPreliminaryRegistrations();

        if($this->isAjax()){
            $this->json($opportunity);
        }else{
            $app->redirect($app->request->getReferer());
        }
    }

    /**
     * Despublica o resultado preliminar das inscrições (APPEAL_TWO_STAGE_PUBLISH).
     */
    function ALL_unPublishPreliminaryRegistrations() {
        $this->requireAuthentication();

        $app = App::i();

        $opportunity = $this->requestedEntity;

        if (!$opportunity) {
            $app->pass();
        }

        $opportunity->registerRegistrationMetadata();
        $opportunity->unPublishPreliminaryRegistrations();

        if ($this->isAjax()) {
            $this->json($opportunity);
        } else {
            $app->redirect($app->request->getReferer());
        }
    }

    /**
    * Despublica as inscrições de uma oportunidade
    * 
    * Esta ação requer autenticação e permissão na oportunidade.
    * Torna as inscrições não visíveis publicamente, revertendo o status
    * para não publicado.
    * 
    * @return void
    */
    function ALL_unPublishRegistrations() {
        $this->requireAuthentication();

        $app = App::i();

        $opportunity = $this->requestedEntity;

        $opportunity->registerRegistrationMetadata();

        if (!$opportunity) {
            $app->pass();
        }

        $opportunity->unPublishRegistrations();

        if ($this->isAjax()) {
            $this->json($opportunity);
        } else {
            $app->redirect($app->request->getReferer());
        }
    }

    /**
    * Gera relatório de rascunhos de inscrições
    * 
    * Esta ação requer autenticação e permissão '@control' na oportunidade.
    * Gera um arquivo CSV com as inscrições em status rascunho.
    * 
    * @return void
    */
    function GET_reportDrafts(){
        $this->requireAuthentication();
        $app = App::i();

        $entity = $this->requestedEntity;
        $entity->checkPermission('@control');
        $app->controller('Registration')->registerRegistrationMetadata($entity);
        $registrationsDraftList = $entity->getRegistrationsByStatus(Entities\Registration::STATUS_DRAFT);

        $date = date('Y-m-d.Hi');

        $filename = sprintf(\MapasCulturais\i::__("oportunidade-%s--rascunhos--%s"), $entity->id, $date);

        $this->reportOutput('report-drafts-csv', ['entity' => $entity, 'registrationsDraftList' => $registrationsDraftList], $filename );
     }

    /**
    * Gera relatório de avaliações
    * 
    * Esta ação requer autenticação e permissão 'viewEvaluations' na oportunidade.
    * Gera um arquivo Excel com as avaliações realizadas.
    * 
    * @return void
    */
    function GET_reportEvaluations(){
        $this->requireAuthentication();
        $app = App::i();

        if (is_array($this->urlData) && isset($this->urlData["id"])) {
            $ID = (int) $this->urlData["id"];
        }

        $entity = $this->requestedEntity;

        if(!$entity)
            $app->pass();

        $entity->checkPermission('viewEvaluations');

        ini_set('max_execution_time', 0);
        ini_set('memory_limit', '-1');

        $app->controller('Registration')->registerRegistrationMetadata($entity);

        $committee = $entity->getEvaluationCommittee();
        $users = [];
        foreach ($committee as $item) {
            $users[] = $item->agent->user->id;
        }

        $evaluations = $app->repo('RegistrationEvaluation')->findByOpportunityAndUsersAndStatus($entity, $users);

        $filename = sprintf(\MapasCulturais\i::__("oportunidade-%s--avaliacoes"), $entity->id);
        
        $all_evaluations = $this->API_findEvaluations($ID);

        $cfg = $entity->getEvaluationMethod()->getReportConfiguration($entity);

        $this->reportOutput('report-evaluations', ['cfg' => $cfg, 'evaluations' => $evaluations, 'pending_evaluations' => $all_evaluations], $filename);
    }

    /**
    * Emite saída de relatório
    * 
    * Processa e emite a saída de relatórios em formatos CSV ou Excel.
    * 
    * @param string $view Nome da view do relatório
    * @param array $view_params Parâmetros para a view
    * @param string $filename Nome do arquivo de saída
    * @return void
    */
    protected function reportOutput($view, $view_params, $filename){
        $app = App::i();
        ini_set('max_execution_time', 0);
        ini_set('memory_limit', '-1');

        if ($view == 'report-drafts-csv' || $view == 'report-csv') {

            
            $app->response = $app->response->withHeader('Content-Encoding', 'UTF-8');
            $app->response = $app->response->withHeader('Content-Type', 'application/force-download');
            $app->response = $app->response->withHeader('Content-Disposition', 'attachment; filename=' . $filename . '.csv');
            $app->response = $app->response->withHeader('Pragma', 'no-cache');
            $app->response = $app->response->withHeader('Content-Type', 'text/csv; charset=UTF-8');

            ob_start();
            $this->partial($view, $view_params);

            $output = ob_get_clean();

            /**
             * @todo criar regex para os replaces abaixo
             */
            $replaces = [
                '<!-- BaseV1/views/opportunity/report-drafts-csv.php # BEGIN -->',
                '<!-- BaseV1/views/opportunity/report-drafts-csv.php # END -->',
                '<!-- BaseV1/views/opportunity/report-csv.php # BEGIN -->',
                '<!-- BaseV1/views/opportunity/report-csv.php # END -->'
            ];

            foreach ($replaces as $replace) {
                $output = str_replace($replace, '', $output);
            }

            echo $output;

        } else {

            if (!isset($this->urlData['output']) || $this->urlData['output'] == 'xls') {
                
                $app->response = $app->response->withHeader('Content-Encoding', 'UTF-8');
                $app->response = $app->response->withHeader('Content-Type', 'application/force-download');
                $app->response = $app->response->withHeader('Content-Disposition', 'attachment; filename=' . $filename . '.xls');
                $app->response = $app->response->withHeader('Pragma', 'no-cache');

                $app->response = $app->response->withHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8');
            }

            ob_start();
            $this->partial($view, $view_params);
            $output = ob_get_clean();
            echo mb_convert_encoding($output, "HTML-ENTITIES", "UTF-8");

        }

    }


    /**
    * Busca oportunidades com inscrições aprovadas pelo usuário
    * 
    * Esta ação requer autenticação.
    * Retorna as oportunidades onde o usuário tem inscrições aprovadas.
    * 
    * @return void
    */
    function API_findByUserApprovedRegistration(){
        ini_set('max_execution_time', 0);
        ini_set('memory_limit', '-1');
        $this->requireAuthentication();
        $app = App::i();

        $dql = "SELECT r
                FROM \MapasCulturais\Entities\Registration r
                JOIN r.opportunity p
                JOIN r.owner a
                WHERE a.user = :user
                AND r.status > 0";
        $query = $app->em->createQuery($dql)->setParameters(['user' => $app->user]);

        $registrations = $query->getResult();


        $opportunities = array_map(function($r){
            return $r->opportunity;
        }, $registrations);

        $this->apiResponse($opportunities);
    }

    /**
    * @return \MapasCulturais\Entities\Opportunity
    */
    protected function _getOpportunity($opportunity_id = null) {
        $app = App::i();
        if (!is_null($opportunity_id) && is_int($opportunity_id)) {
            $opportunity = $app->repo('Opportunity')->find($opportunity_id);
        } else {
            if(!isset($this->data['@opportunity'])){
                $this->apiErrorResponse('parameter @opportunity is required');
            }

            if(!is_numeric($this->data['@opportunity'])){
                $this->apiErrorResponse('parameter @opportunity must be an integer');
            }

            $opportunity = $app->repo('Opportunity')->find($this->data['@opportunity']);
        }

        if(!$opportunity){
            $this->apiErrorResponse('opportunity not found');
        }

        return $opportunity;
    }

    /**
    * Obtém campos do tipo select de uma oportunidade
    * 
    * Retorna os campos de seleção configurados na oportunidade.
    * 
    * @param \MapasCulturais\Entities\Opportunity $opportunity Oportunidade
    * @return array Campos do tipo select
    */
    function getSelectFields(Entities\Opportunity $opportunity){
        $app = App::i();

        $fields = [];

        foreach($opportunity->registrationFieldConfigurations as $field){
            if($field->fieldType == 'select'){
                if(!isset($fields[$field->fieldName])){
                    $fields[$field->fieldName] = $field;
                }
            }
        }

        $app->applyHookBoundTo($this, 'controller(opportunity).getSelectFields', [$opportunity, &$fields]);

        return $fields;
    }

    /**
    * Retorna o comitê de avaliação da oportunidade
    * 
    * Esta ação requer autenticação e permissão '@control' na oportunidade.
    * Retorna a lista de avaliadores do comitê de avaliação.
    * 
    * @return void
    */
    function API_evaluationCommittee(){
        $this->requireAuthentication();

        $opportunity = $this->_getOpportunity();

        $opportunity->checkPermission('@control');

        $relations = $opportunity->getEvaluationCommittee();

        if(is_array($relations)){
            $result = array_map(function($e){
                $r = $e->simplify('id,hasControl,status,createdAt,metadata');
                $r->owner = $e->owner->id;
                $r->agent = $e->agent->simplify('id,name,type,singleUrl,avatar,user');
                $r->agentUserId = $e->agent->userId;
                $r->group = $e->group;
                $warning = $e->owner->buildOwnRegistrationsWarning($e->agent->user, $e->agent->name);
                if ($warning) {
                    $r->ownRegistrationsWarning = $warning;
                }
                return $r;
            }, $relations);
        } else {
            $result = [];
        }

        $this->apiAddHeaderMetadata($this->data, $result, count($result));
        $this->apiResponse($result);
    }

    /**
    * Retorna os campos de seleção da oportunidade via API
    * 
    * Retorna os campos do tipo select configurados na oportunidade.
    * 
    * @return void
    */
    function API_selectFields(){
        $app = App::i();

        $opportunity = $this->_getOpportunity();

        $fields = $this->getSelectFields($opportunity);

        $this->apiResponse($fields);
    }

    /**
    * Busca inscrições de uma oportunidade
    * 
    * Executa uma busca complexa de inscrições considerando múltiplas fases
    * da oportunidade e seus metadados.
    * 
    * @param \MapasCulturais\Entities\Opportunity $opportunity Oportunidade
    * @param array $query_data Dados da consulta
    * @param bool $enalble_quota Habilita controle de cotas
    * @return object Resultado da busca com contagem e registros
    */
    function apiFindRegistrations($opportunity, $query_data, $enalble_quota = false) {
        $app = App::i();
        $data = $query_data;

        $data['opportunity'] = API::EQ($opportunity->id);

        $enable_sensitive_seals = isset($data['sealStatus']) && $opportunity->canUser('@control') && !$app->user->is('admin');

        $_opportunity = $opportunity;
        $opportunity_tree = [$opportunity];
        while($_opportunity && ($parent = $_opportunity->previousPhase)){
            $opportunity_tree[] = $parent;
            $_opportunity = $parent;
        }

        $opportunity_tree = array_reverse($opportunity_tree);

        $query_select = array_map(function ($item) { return trim($item); }, explode(',', $data['@select'] ?? ''));

        $phase_builds = [];

        foreach($opportunity_tree as $phase){
            /** @var EntitiesOpportunity $phase */
            $phase->registerRegistrationMetadata();

            // Completa no pcache a leitura das inscrições da fase para quem a controla.
            if (!$phase->isUserAdmin($app->user) && $phase->canUser('@control')) {
                $phase->createRegistrationsViewPermissionCacheForUser($app->user);
            }

            $current_evaluation_method = $phase->evaluationMethod;

            if (!$current_evaluation_method && $phase->isLastPhase && $phase->previousPhase && $phase->previousPhase->evaluationMethod){
                $current_evaluation_method = $phase->previousPhase->evaluationMethod;
            }

            $current_phase_query_params = [
                'opportunity' => API::EQ($phase->id),
                // Cotas só na fase solicitada; fases anteriores são consulta complementar de merge.
                '__enableQuota' => $enalble_quota && $phase->equals($opportunity),
            ];
            
            // $phase é a fase que foi informada no parâmetro @opportunity
            if($phase->equals($opportunity)) {
                if($phase->publishedRegistrations && !$phase->canUser('viewEvaluations') && !$phase->canUser('@control')){
                    // usuários com permissão na oportunidade podem ver inscrições em rascunho
                    // usuários sem permissão só podem ver inscrições não pendentes (selecionadas, suplentes, não selecionadas e inválidas [status > 1])
                    $filter_status = $phase->canUser('@control') ? 
                        API::GTE(Registration::STATUS_DRAFT) : API::GT(Registration::STATUS_SENT);

                    if(isset($data['status'])){
                        $current_phase_query_params['status'] = API::AND($filter_status, $data['status']);
                    } else {
                        $current_phase_query_params['status'] = $filter_status;
                    }
                } else if(isset($data['status'])) {
                    $current_phase_query_params['status'] = $data['status'];
                }

                foreach(['id','createTimestamp','sentTimestamp','score'] as $prop) {
                    if(isset($data[$prop])){
                        $current_phase_query_params[$prop] = $data[$prop];
                    }
                }
                if(isset($data['@keyword'])) {
                    $current_phase_query_params['@keyword'] = $data['@keyword'];
                }
                if(isset($data['@limit'])) {
                    $current_phase_query_params['@limit'] = $data['@limit'];
                }
                if(isset($data['@page'])) {
                    $current_phase_query_params['@page'] = $data['@page'];
                }
                if(isset($data['@order'])) {
                    $_order = $data['@order'];
                    
                    if($current_evaluation_method && $current_evaluation_method->slug == "technical" && !preg_match('#consolidatedResult as \w+#i', $_order)){
                        $_order = str_replace('consolidatedResult', 'consolidatedResult AS FLOAT', $_order);
                    }
                    $current_phase_query_params['@order'] = $_order;
                }

                if(isset($data['sealStatus'])) {
                    $current_phase_query_params['sealStatus'] = $data['sealStatus'];
                }

                // Filtro por status de isenção por selos (spec-c49fa0bb §4.3 — Indicador de agente ausente).
                // Aplicado apenas na fase alvo: sealExemptionStatus é específico por fase.
                if(isset($data['sealExemptionStatus'])) {
                    $current_phase_query_params['sealExemptionStatus'] = $data['sealExemptionStatus'];
                }
            }

            foreach(['agent_id', 'category', 'proponentType', 'range', 'eligible', 'number'] as $prop) {
                if(isset($data[$prop])){
                    $current_phase_query_params[$prop] = $data[$prop];
                }
            }

            $current_phase_query_select = ['id', 'number'];
            
            foreach($phase->registrationFieldConfigurations as $field){
                // adiciona os metadados existentes na fase atual que estejam no select ao @select da consulta
                if(in_array($field->fieldName, $query_select)) {
                    $current_phase_query_select[] = $field->fieldName;

                    // remove o campo do $query_select para não ser usado nas próximas fases
                    $query_select = array_diff($query_select, [$field->fieldName]);
                }

                // adiciona os metadados existentes na fase atual que estejam sendo usados como filtro
                if(isset($data[$field->fieldName])){
                    $current_phase_query_params[$field->fieldName] = $data[$field->fieldName];
                    unset($data[$field->fieldName]);
                }
            }

            // se $phase é a fase que foi informada no parâmetro @opportunity
            if($phase->equals($opportunity)) {
                $current_phase_query_select = array_unique(array_merge($current_phase_query_select, $query_select));
            }

            $current_phase_query_params['@select'] = implode(',', $current_phase_query_select);

            if($phase->isLastPhase && $phase->publishedRegistrations && !$phase->canUser('@control')) {
                $app->hook('ApiQuery(Registration).parseQueryParams', function() use ($current_phase_query_params) {
                    if(($this->apiParams['opportunity'] ?? false) == ($current_phase_query_params['opportunity'] ?? false)) {
                        $this->joins = "";
                        $params = $this->_dqlParams;
                        array_pop($params);
                        $this->_dqlParams = $params;
                    }
                });
            }

            if(!isset($current_phase_query_params['@order'])){
                $current_phase_query_params['@order'] = 'id ASC';
            }

            $phase_builds[] = [
                'phase' => $phase,
                'params' => $current_phase_query_params,
                'evaluation_method' => $current_evaluation_method,
            ];
        }

        $opportunity->registerRegistrationMetadata();

        // Com paginação em edital multi-fase: consulta a fase alvo primeiro e busca fases anteriores só pelos numbers da página.
        $use_paginated_phase_load = count($opportunity_tree) > 1
            && isset($data['@limit'])
            && !isset($data['number']);

        if ($use_paginated_phase_load) {
            $target_build = null;
            $previous_builds = [];

            foreach ($phase_builds as $build) {
                if ($build['phase']->equals($opportunity)) {
                    $target_build = $build;
                } else {
                    $previous_builds[] = $build;
                }
            }

            // Encadeia fases anteriores (como no legado) para filtros de campos do formulário e demais critérios.
            $previous_phase_query = null;
            $preceding_phases_have_filters = false;

            foreach ($previous_builds as $build) {
                /** @var EntitiesOpportunity $phase */
                $phase = $build['phase'];
                $params = $build['params'];
                $params['__supplementaryPhaseQuery'] = true;
                unset($params['__enableQuota'], $params['@limit'], $params['@page']);
                $params['@select'] = 'number';

                if ($this->phaseParamsHasUserFilters($params)) {
                    $preceding_phases_have_filters = true;
                }

                $phase_query = new ApiQuery(Registration::class, $params);
                if ($enable_sensitive_seals && isset($params['sealStatus'])) {
                    $phase_query->enableSealStatusIncludeSensitive();
                }
                if ($previous_phase_query && !$phase->isLastPhase) {
                    $phase_query->addFilterByApiQuery($previous_phase_query, 'number', 'number');
                }
                $previous_phase_query = $phase_query;
            }

            $current_phase_query = new ApiQuery(Registration::class, $target_build['params']);
            if ($enable_sensitive_seals && isset($target_build['params']['sealStatus'])) {
                $current_phase_query->enableSealStatusIncludeSensitive();
            }
            if ($previous_phase_query) {
                $chain_target = !$opportunity->isLastPhase || $preceding_phases_have_filters;
                if ($chain_target) {
                    $current_phase_query->addFilterByApiQuery($previous_phase_query, 'number', 'number');
                }
            }

            $current_phase_result = $current_phase_query->find();

            $registrations_by_number = [];
            foreach ($current_phase_result as $registration) {
                $registrations_by_number[$registration['number']] = $registration;
            }

            $numbers = array_keys($registrations_by_number);

            if ($numbers) {
                foreach ($previous_builds as $build) {
                    /** @var EntitiesOpportunity $phase */
                    $phase = $build['phase'];
                    $params = $build['params'];
                    $params['number'] = API::IN($numbers);
                    $params['__supplementaryPhaseQuery'] = true;

                    $phase_query = new ApiQuery(Registration::class, $params);
                    if ($enable_sensitive_seals && isset($params['sealStatus'])) {
                        $phase_query->enableSealStatusIncludeSensitive();
                    }
                    $phase_result = $phase_query->find();

                    $evaluation_method = $build['evaluation_method'];
                    if ($evaluation_method) {
                        foreach ($phase_result as &$reg) {
                            if (in_array('consolidatedResult', $phase_query->selecting)) {
                                $reg['evaluationResultString'] = $evaluation_method->resultToString($phase, $reg['consolidatedResult']);
                            }
                        }
                        unset($reg);
                    }

                    foreach ($phase_result as $registration) {
                        $registration_number = $registration['number'];
                        if (isset($registrations_by_number[$registration_number])) {
                            $registrations_by_number[$registration_number] += $registration;
                        }
                    }

                    if (count($opportunity_tree) > 1 && $phase->id != $opportunity_tree[0]->id) {
                        $phase->unregisterRegistrationMetadata();
                    }
                }
            }

            $ordered_result = [];
            foreach ($current_phase_result as $registration) {
                $ordered_result[] = $registrations_by_number[$registration['number']];
            }

            $target_evaluation_method = $target_build['evaluation_method'];
            if ($target_evaluation_method) {
                foreach ($ordered_result as &$reg) {
                    if (in_array('consolidatedResult', $current_phase_query->selecting)) {
                        $reg['evaluationResultString'] = $target_evaluation_method->resultToString($target_build['phase'], $reg['consolidatedResult']);
                    }
                }
                unset($reg);
            }

            return (object) [
                'count' => $current_phase_query->count(),
                'registrations' => $ordered_result,
            ];
        }

        $previous_phase_result = null;
        $previous_phase_query = null;
        $current_phase_query = null;
        $current_phase_result = [];

        foreach ($phase_builds as $build) {
            /** @var EntitiesOpportunity $phase */
            $phase = $build['phase'];
            $current_evaluation_method = $build['evaluation_method'];

            $current_phase_query = new ApiQuery(Registration::class, $build['params']);
            if ($enable_sensitive_seals && isset($build['params']['sealStatus'])) {
                $current_phase_query->enableSealStatusIncludeSensitive();
            }
            if (isset($previous_phase_query) && !$phase->isLastPhase) {
                $current_phase_query->addFilterByApiQuery($previous_phase_query, 'number', 'number');
            }
            $previous_phase_query = $current_phase_query;
            $current_phase_result = $current_phase_query->find();

            $new_previous_phase_result = [];
            foreach ($current_phase_result as &$registration) {
                $registration += $previous_phase_result[$registration['number']] ?? [];
                $new_previous_phase_result[$registration['number']] = $registration;
            }

            $previous_phase_result = $new_previous_phase_result;

            if (count($opportunity_tree) > 1 && $phase->id != $opportunity_tree[0]->id) {
                $phase->unregisterRegistrationMetadata();
            }

            if ($current_evaluation_method) {
                foreach ($current_phase_result as &$reg) {
                    if (in_array('consolidatedResult', $current_phase_query->selecting)) {
                        $reg['evaluationResultString'] = $current_evaluation_method->resultToString($phase, $reg['consolidatedResult']);
                    }
                }
                unset($reg);
            }
        }

        return (object) ['count' => $current_phase_query->count(), 'registrations' => $current_phase_result,];
    }

    /**
     * Indica se os parâmetros de uma fase incluem filtros definidos pelo usuário (não só defaults da consulta).
     */
    protected function phaseParamsHasUserFilters(array $params): bool {
        static $ignore = [
            'opportunity',
            '__enableQuota',
            '__supplementaryPhaseQuery',
            '@select',
            '@permissions',
            '@permission',
        ];

        foreach ($params as $key => $value) {
            if (in_array($key, $ignore, true)) {
                continue;
            }
            if ($key === '@order' && in_array($value, ['id ASC', 'id DESC'], true)) {
                continue;
            }
            return true;
        }

        return false;
    }

    /**
    * Busca inscrições via API
    * 
    * Esta ação busca inscrições de uma oportunidade com suporte a
    * paginação, filtros e ordenação.
    * 
    * @return void
    */
    function API_findRegistrations() {
        $app = App::i();
        
        $opportunity = $this->_getOpportunity();
        
        $query_data = $this->data;

        if(!isset($query_data['status'])){
            $query_data['status'] = API::GT(0);
        }

        $result = $this->apiFindRegistrations($opportunity, $query_data, enalble_quota: true);
        
        $this->apiAddHeaderMetadata($query_data, $result->registrations, $result->count);
        $this->apiResponse($result->registrations);

        $app->applyHookBoundTo($this, "API.{$this->action}({$this->id}).result" , [$query_data,  &$result]);
    }

    /**
    * Obtém o comitê de avaliação de uma oportunidade
    * 
    * Retorna a lista de avaliadores do comitê de avaliação.
    * 
    * @param int $opportunity_id ID da oportunidade
    * @return array Comitê de avaliação
    */
    protected function _getOpportunityCommittee($opportunity_id) {
        $app = App::i();

        $opportunity = $this->_getOpportunity($opportunity_id);

        if (!$opportunity->evaluationMethodConfiguration) {
            return [];
        }

        $committee_relations = [];
        $sequential_by_agent = [];
        if($relations = $app->repo('EvaluationMethodConfigurationAgentRelation')->findBy(['owner' => $opportunity->evaluationMethodConfiguration->id])) {
            foreach($relations as $relation) {
                if ($relation->status <= 0) {
                    continue;
                }
                $agent_id = (int) $relation->agent->id;
                $committee_relations[] = [
                    'id' => $relation->id,
                    'agent' => $agent_id,
                ];
                $sequential_by_agent[$agent_id] = $relation->getCommitteeSequentialNumber();
            }
        }

        $committee_ids = implode(
            ',',
            array_map(
                function($e){return $e['agent']; },
                array_filter( $committee_relations, function($e){ return empty($e['agent']) ? false : $e['agent']; })
            )
        );

        if($committee_ids){
            $vdata = [
                '@select' => 'id,name,user,singleUrl',
                'id' => "IN({$committee_ids})"
            ];

            if(!$opportunity->canUser('@control')){
                $vdata['@permissions'] = '@control';
            }

            foreach($this->data as $k => $v){
                if(strtolower(substr($k, 0, 7)) === 'valuer:'){
                    $vdata[substr($k, 7)] = $v;
                }
            }

            $committee_query = new ApiQuery('MapasCulturais\Entities\Agent', $vdata);

            $committee = $committee_query->find();
        } else {
            $committee = [];
        }

        $enriched_committee = [];
        foreach ($committee as $valuer) {
            $row = is_object($valuer) ? $valuer->jsonSerialize() : (array) $valuer;
            $agent_id = (int) ($row['id'] ?? 0);
            $row['committeeSequentialNumber'] = $sequential_by_agent[$agent_id] ?? null;
            $enriched_committee[] = $row;
        }

        return $enriched_committee;
    }

    /**
    * Obtém avaliadores por usuário
    * 
    * Retorna um mapeamento de usuários para seus respectivos avaliadores.
    * 
    * @param int $opportunity_id ID da oportunidade
    * @return array Mapeamento usuário → avaliador
    */
    function _getOpportunityValuerByUser($opportunity_id){
        $committee = $this->_getOpportunityCommittee($opportunity_id);

        $valuer_by_user = [];

        foreach($committee as $valuer){
            $valuer_by_user[$valuer['user']] = $valuer;
        }

        return $valuer_by_user;
    }

    /**
    * Obtém inscrições de uma oportunidade
    * 
    * Retorna as inscrições com base nos números de inscrição fornecidos.
    * 
    * @param \MapasCulturais\Entities\Opportunity $opportunity Oportunidade
    * @param array $registration_numbers Números das inscrições
    * @param array $query_data Dados da consulta
    * @return array Inscrições encontradas
    */
    function _getOpportunityRegistrations($opportunity, array $registration_numbers, array $query_data){
        if (empty($registration_numbers)) {
            return [];
        }

        $select = $query_data['registration:@select'] ?? 
                  $query_data['@select'] ??
                  'id,status,category,range,proponentType,eligible,score,consolidatedResult,projectName,owner.name,previousPhaseRegistrationId,agentsData,createTimestamp,updateTimestamp,goalStatuses';
        
        $order = $query_data['@order'] ?? 'createTimestamp ASC';

        sort($registration_numbers);
        if($registration_numbers){
            $rdata = [
                '@select' => $select,
                'number' => API::IN($registration_numbers),
                'opportunity' => API::EQ($opportunity->id),
                '@permissions' => 'view',
                '@order' => $order
            ];

            $_opportunity = $opportunity;
            $opportunity_tree = [$opportunity];
            while($_opportunity && ($parent = $_opportunity->previousPhase)){
                $opportunity_tree[] = $parent;
                $_opportunity = $parent;
            }

            $opportunity_tree = array_reverse($opportunity_tree);
            
            foreach($opportunity_tree as $phase) {
                foreach($phase->registrationFieldConfigurations as $field){        
                    // adiciona os metadados existentes na fase atual que estejam sendo usados como filtro
                    if(isset($query_data[$field->fieldName])){
                        $rdata[$field->fieldName] = $query_data[$field->fieldName];
                        unset($query_data[$field->fieldName]);
                    }
                }
            }

            
            foreach($query_data as $k => $v){
                if(strtolower(substr($k, 0, 13)) === 'registration:' && $k != 'registration:@select'){
                    $rdata[substr($k, 13)] = $v;
                }
            }
            $registrations = [];
            foreach($this->apiFindRegistrations($opportunity, $rdata)->registrations as $reg){
                $registrations[$reg['id']] = $reg;
            }

            return $registrations;
        } else {
            return [];
        }

    }

    /**
    * Obtém avaliações de uma oportunidade
    * 
    * Retorna as avaliações com base nos IDs fornecidos.
    * 
    * @param \MapasCulturais\Entities\Opportunity $opportunity Oportunidade
    * @param array $evaluation_ids IDs das avaliações
    * @return array Avaliações encontradas
    */
    function _getOpportunityEvaluations($opportunity, $evaluation_ids) {
        $app = App::i();

        if (empty($evaluation_ids)) {
            return [];
        }

        sort($evaluation_ids);

        $edata = [
            // F4 (#20): colunas computadas de nota por slot (CA-11), preenchidas
            // pelo hook ApiQuery(registrationevaluation).findResult do módulo
            // OpportunityAppealPhase quando há @select com essas chaves.
            '@select' => 'id,result,evaluationData,registration,user,status,createTimestamp,updateTimestamp,originalScore,correctedScore,scoreDifference',
            'id' => API::IN($evaluation_ids),
            "status" => API::GTE(0),
            '@permissions' => 'view'
        ];

        foreach($this->data as $k => $v){
            if(strtolower(substr($k, 0, 11)) === 'evaluation:'){
                $edata[substr($k, 11)] = $v;
            }
        }

        $evaluations_query = new ApiQuery('MapasCulturais\Entities\RegistrationEvaluation', $edata);
        $evaluations = [];

        $valuer_by_user = $this->_getOpportunityValuerByUser($opportunity->id);
        foreach($evaluations_query->find() as $e){
            if(isset($valuer_by_user[$e['user']])){
                $evaluation_result = $e['status'] == 0 ? i::__('Não avaliado') : $e['result'];

                $e['agent'] = $valuer_by_user[$e['user']];
                $e['singleUrl'] = $app->createUrl('registration', 'view', [$e['registration'], 'uid' => $e['user']]);
                $e['resultString'] = $opportunity->getEvaluationMethod()->resultToString($opportunity, $evaluation_result);
                $evaluations[$e['id']] = $e;
            }
        }
        return $evaluations;

    }

    /**
    * Busca inscrições e avaliações via API
    * 
    * Esta ação requer autenticação.
    * Retorna inscrições e suas avaliações para o usuário atual.
    * 
    * @param bool $return Se true, retorna os dados em vez de emitir resposta
    * @return mixed Dados ou void
    */
    function API_findRegistrationsAndEvaluations($return = false) {
        $app = App::i();

        $opportunity = $this->_getOpportunity();
        $data = $this->data;

        $conn = $app->em->getConnection();

        $resultLength = "
        SELECT
            count(r.id)
        FROM
            registration r
        INNER JOIN pcache pc
            ON pc.object_id = r.id
                AND pc.object_type = 'MapasCulturais\Entities\Registration'
                AND pc.action = 'evaluate'
                AND pc.user_id = :user_id
        WHERE r.status > 0
                AND r.opportunity_id = :opportunity_id
                AND r.seal_exemption_status IS DISTINCT FROM 'granted'
        ";

        $length = $conn->fetchAll($resultLength, [
            'user_id' => $app->user->id,
            'opportunity_id' => $opportunity->id,
            ]);


        $limit = isset($data['@limit']) ? $data['@limit'] : 50;
        $page = isset($data['@page'] ) ? $data['@page'] : 1;
        $offset = ($page -1) * $limit;

        $complement = "LIMIT
        :limit OFFSET :offset";

        if($limit == 0){
            unset($this->data['@limit']);
           $complement = "";
        }

        if(isset($this->data['@pending'])){
            $sql = "
            SELECT
                r.id as registrationId,
                r.status as registrationStatus,
                r.consolidated_result as registrationConsolidated_result,
                r.number as registrationNumber,
                r.create_timestamp,
                re.*,
                a.id as agentId,
                a.name as agentName
            FROM
                registration r
                INNER JOIN pcache pc ON
                    pc.object_id = r.id
                    AND pc.object_type = 'MapasCulturais\Entities\Registration'
                    AND pc.action = 'evaluate'
                    AND pc.user_id = :user_id
                LEFT JOIN registration_evaluation re ON
                    r.id = re.registration_id
                    AND re.user_id = :user_id
                INNER JOIN agent a ON 
                    a.id = r.agent_id
            WHERE
                r.status > 0
                AND r.opportunity_id = :opportunity_id
                AND r.seal_exemption_status IS DISTINCT FROM 'granted'
                AND r.id NOT IN (
                    SELECT registration_id 
                    FROM registration_evaluation 
                    WHERE user_id = :user_id
                )
            ORDER BY
                r.id
                {$complement}
            ";
        }else{
            $sql = "
            SELECT
                r.id as registrationId,
                r.status as registrationStatus,
                r.consolidated_result as registrationConsolidated_result,
                r.number as registrationNumber,
                r.create_timestamp,
                re.*,
                a.id as agentId,
                a.name as agentName
            FROM
                registration r
                INNER JOIN pcache pc ON
                    pc.object_id = r.id
                    AND pc.object_type = 'MapasCulturais\Entities\Registration'
                    AND pc.action = 'evaluate'
                    AND pc.user_id = :user_id
                LEFT JOIN registration_evaluation re ON
                    r.id = re.registration_id
                    AND re.user_id = :user_id
                INNER JOIN agent a ON 
                    a.id = r.agent_id
            WHERE
                r.status > 0
                AND r.opportunity_id = :opportunity_id
                AND r.seal_exemption_status IS DISTINCT FROM 'granted'
            ORDER BY
                r.id
                {$complement}
            ";
        }

        if($limit > 0){
            $registrations = $conn->fetchAll($sql, [
                'user_id' => $app->user->id,
                'opportunity_id' => $opportunity->id,
                'limit' => $limit,
                'offset' => $offset
            ]);
        }else{
            $registrations = $conn->fetchAll($sql, [
                'user_id' => $app->user->id,
                'opportunity_id' => $opportunity->id,
            ]);
        }

        $registrationWithResultString = array_map(function($registration) use ($opportunity) {
            return [
                "registrationid" => $registration['registrationid'],
                "registrationstatus" => $registration['registrationstatus'],
                "registrationconsolidated_result" => $registration['registrationconsolidated_result'],
                "registrationnumber" => $registration['registrationnumber'],
                "id" => $registration['id'],
                "registration_id" => $registration['registration_id'],
                "user_id" => $registration['user_id'],
                "result" => $registration['result'],
                "evaluation_data" => $registration['evaluation_data'],
                "status" => $registration['status'],
                "agentid" => $registration['agentid'],
                "agentname" => $registration['agentname'],
                "resultString" => $opportunity->getEvaluationMethod()->resultToString($opportunity, $registration['result']),
                "createTimestamp" => $registration['create_timestamp']
            ];
        },$registrations);

        if($return){
            return $registrationWithResultString;
        }
        
        $this->apiAddHeaderMetadata($this->data, $registrationWithResultString, $length[0]['count']);
        $this->apiResponse($registrationWithResultString);
    }

    /**
    * Busca avaliações via API
    * 
    * Esta ação requer autenticação.
    * Retorna avaliações de uma oportunidade.
    * 
    * @param int|null $opportunity_id ID da oportunidade (opcional)
    * @return void
    */
    function API_findEvaluations($opportunity_id = null) {
        $this->requireAuthentication();
        
        if($result = $this->apiFindEvaluations($opportunity_id, $this->data)) {
            if (!is_null($opportunity_id) && is_int($opportunity_id)) {
                return $result->evaluations;
            }
    
            $this->apiAddHeaderMetadata($this->data, $result->evaluations, $result->count);
            $this->apiResponse($result->evaluations);
        }
    }

    /**
    * Busca avaliações
    * 
    * Executa uma busca complexa de avaliações considerando comitê,
    * usuários e filtros.
    * 
    * @param int|null $opportunity_id ID da oportunidade
    * @param array $query_data Dados da consulta
    * @return object Resultado da busca com contagem e avaliações
    */
    function apiFindEvaluations(int $opportunity_id = null, array $query_data = []) {
        $app = App::i();
        $conn = $app->em->getConnection();

        $opportunity = $this->_getOpportunity($opportunity_id);

        $committee = $this->_getOpportunityCommittee($opportunity_id);

        foreach($committee as $valuer){
            $valuer_by_id[$valuer['user']] = $valuer;
        }

        if ($opportunity->canUser('@control')) {
            if(isset($this->data['@evaluationId'])) {
                $evaluation_id = $this->data['@evaluationId'];

                // the value goes straight into the SQL: only user ids are allowed
                if(!is_scalar($evaluation_id) || !preg_match('#^\d+(,\d+)*$#D', (string) $evaluation_id)) {
                    $this->apiErrorResponse('parameter @evaluationId is invalid');
                    return;
                }

                $users = [$evaluation_id];
            }else {
                $users = implode(',', array_map(function ($el){ return $el['user']; }, $committee));
            }
        } else if($app->auth->isUserAuthenticated()) {
            $users = [$app->user->id];
        } else {
            $users = [];
        }

        if(empty($users)){
            if ($opportunity->canUser('@control')) {
                $users = '-1';
            } else {
                $this->apiAddHeaderMetadata($query_data, [], 0);
                $this->apiResponse([]);
                return;
            }
        }

        $params = ['opp' => $opportunity->id];

        $complement_where = "";
        if(isset($this->data['@pending'])){
            $complement_where = "evaluation_id IS NULL AND ";
        }
        
        $cookie_key = "evaluation-status-filter-{$opportunity->id}";

        if(isset($this->data['@filterStatus'])){
            $filter = $this->data['@filterStatus'];

            // the value goes straight into the SQL: only the known options and status numbers are allowed
            if(!is_scalar($filter) || !preg_match('#^(all|pending|-?\d{1,4})$#D', (string) $filter)) {
                $this->apiErrorResponse('parameter @filterStatus is invalid');
                return;
            }

            if($filter != 'all') {
                if($filter === 'pending') {
                    $complement_where = "evaluation_id IS NULL AND ";
                }else {
                    $complement_where = "evaluation_status = {$filter} AND ";
                }
            }
            
            $_SESSION[$cookie_key] = $filter;
        }

        if(is_array($users)){
            $users = implode(",", $users);
        }
        
        $queryNumberOfResults = $conn->fetchScalar("
            SELECT count(*) 
            FROM evaluations 
            WHERE 
                {$complement_where}
                opportunity_id = :opp AND
                valuer_user_id IN({$users})
        ", $params);

        $valuer_by_id = [];

        foreach($committee as $valuer){
            $valuer_by_id[$valuer['id']] = $valuer;
        }

        $sql_limit = "";
        if (isset($query_data['@limit'])) {
            $limit = intval($query_data['@limit']);

            $sql_limit = "LIMIT $limit";

            if (isset($query_data['@page'])) {
                $page = intval($query_data['@page']);
                $offset = ($page - 1) * $limit;
                $sql_limit .= " OFFSET {$offset}";
            }
        }

        $sql_status = "";
        if (isset($query_data['status'])) {
            if(preg_match('#EQ\( *(-?\d) *\)#', $query_data['status'], $matches)) {
                $status = $matches[1];
                if(isset($this->data['@date'])){
                    $sql_status = " AND e.evaluation_status = {$status}";
                } else {
                    $sql_status = " AND evaluation_status = {$status}";
                }
            }
        }

        $rdata = [
            '@select' => 'id',
            'opportunity' => "EQ({$opportunity->id})",
            '@order' => $this->data['@order'] ?? 'id ASC',
            'status' => API::GT(0)
        ];

        $seal_exemption_filter = $query_data['sealExemptionStatusFilter'] ?? null;
        unset($query_data['sealExemptionStatusFilter']);

        foreach($query_data as $k => $v){
            if(strtolower(substr($k, 0, 13)) === 'registration:' && $k != 'registration:@select'){
                $rdata[substr($k, 13)] = $v;
            }
        }
      
        if(isset($query_data['valuer:id'])){
            if(preg_match('#EQ\( *(\d+) *\)#', $query_data['valuer:id'], $matches)) {
                $valuer_id = $matches[1];
                $valuer = $app->repo("Agent")->find($valuer_id);
                $rdata['@permissionsuser'] = $valuer->userId;
            }
        }

        $app->disableAccessControl();
        $registrations_query = new ApiQuery('MapasCulturais\Entities\Registration', $rdata);
        $registration_ids_array = $registrations_query->findIds() ?: [-1];
        $app->enableAccessControl();

        if (in_array($seal_exemption_filter, ['granted', 'not_granted'], true) && $registration_ids_array !== [-1]) {
            $ids = implode(',', array_map('intval', $registration_ids_array));
            $seal_condition = $seal_exemption_filter === 'granted'
                ? "seal_exemption_status = 'granted'"
                : "seal_exemption_status IS DISTINCT FROM 'granted'";
            $registration_ids_array = array_map('intval', array_column($conn->fetchAllAssociative("
                SELECT id
                FROM registration
                WHERE id IN ({$ids})
                    AND {$seal_condition}
            "), 'id'));
            $registration_ids_array = $registration_ids_array ?: [-1];
        }

        $registration_ids = implode(",", array_map('intval', $registration_ids_array));

        $query = "
            SELECT 
                registration_id,
                registration_number, 
                evaluation_id, 
                valuer_agent_id,
                evaluation_status,
                valuer_committee
            FROM evaluations
            WHERE
                {$complement_where}
                opportunity_id = :opp AND
                valuer_user_id IN({$users}) AND
                registration_id IN({$registration_ids})
                $sql_status
            ORDER BY registration_sent_timestamp ASC, registration_id ASC, valuer_user_id ASC
            $sql_limit
        ";

        if(isset($this->data['@date'])){
            $oper =  "";
            $between = "/(BETWEEN) '(\d{2}\/\d{2}\/\d{4})' AND '(\d{2}\/\d{2}\/\d{4})'/";
            if(preg_match($between, $this->data['@date'], $matches)) {
                $oper = $matches[1];
                $firstDate = DateTime::createFromFormat(Utils::detectDateFormat($matches[2]), $matches[2]);
                $_firstDate = $firstDate->format('Y-m-d');

                $lastDate = DateTime::createFromFormat(Utils::detectDateFormat($matches[3]), $matches[3]);
                $_lastDate = $lastDate->format('Y-m-d');

                $complement_where = " re.create_timestamp {$oper} '{$_firstDate}' AND '{$_lastDate}' AND";
            }

            $gte = "/(>=) '(\d{2}\/\d{2}\/\d{4})'/";
            if(preg_match($gte, $this->data['@date'], $matches)) {
                $oper = $matches[1];
                $date = DateTime::createFromFormat(Utils::detectDateFormat($matches[2]), $matches[2]);
                $_date = $date->format('Y-m-d');
                $complement_where = " re.create_timestamp {$oper} '{$_date}' AND";
            }

            $lte = "/(<=) '(\d{2}\/\d{2}\/\d{4})'/";
            if(preg_match($gte, $this->data['@date'], $matches)) {
                $oper = $matches[1];
                $date = DateTime::createFromFormat(Utils::detectDateFormat($matches[2]), $matches[2]);
                $_date = $date->format('Y-m-d');
                $complement_where = " re.create_timestamp {$oper} '{$_date}' AND";
            }

            $query = "
                SELECT 
                    e.registration_id, 
                    e.evaluation_id, 
                    e.valuer_agent_id,
                    e.registration_number,
                    e.evaluation_status,
                    e.valuer_committee
                FROM evaluations e
                LEFT JOIN registration_evaluation re ON re.registration_id = e.registration_id
                WHERE
                    {$complement_where}
                    e.opportunity_id = :opp AND
                    e.valuer_user_id IN({$users}) AND
                    e.registration_id IN({$registration_ids})
                    $sql_status
                ORDER BY e.registration_sent_timestamp ASC, e.registration_id ASC, e.valuer_user_id ASC
                $sql_limit
            ";
        }


        $evaluations = $conn->fetchAll($query, $params);

        $can_include_synthetic_exemptions = $opportunity->canUser('@control')
            && !isset($this->data['@evaluationId'])
            && !isset($this->data['@date'])
            && (!$seal_exemption_filter || $seal_exemption_filter === 'granted')
            && (
                !isset($this->data['@filterStatus'])
                || in_array($this->data['@filterStatus'], ['all', 'pending'], true)
            );

        if ($can_include_synthetic_exemptions && $registration_ids !== '-1') {
            $synthetic_sql = "
                SELECT
                    r.id AS registration_id,
                    r.number AS registration_number,
                    NULL AS evaluation_id,
                    NULL AS valuer_agent_id,
                    NULL AS evaluation_status,
                    NULL AS valuer_committee
                FROM registration r
                WHERE
                    r.opportunity_id = :opp
                    AND r.id IN({$registration_ids})
                    AND r.status > 0
                    AND r.seal_exemption_status = 'granted'
                    AND NOT EXISTS (
                        SELECT 1
                        FROM evaluations e
                        WHERE
                            e.registration_id = r.id
                            AND e.valuer_user_id IN({$users})
                    )
                ORDER BY r.sent_timestamp ASC, r.id ASC
            ";

            $synthetic_evaluations = $conn->fetchAllAssociative($synthetic_sql, $params);
            if ($synthetic_evaluations) {
                $real_total = (int) $queryNumberOfResults;
                $queryNumberOfResults = $real_total + count($synthetic_evaluations);

                // Sem paginação: anexa todas. Com @limit/@page: as sintéticas vêm
                // DEPOIS das avaliações reais — só entram no restante da página atual.
                // Sem este recorte, páginas > 1 reanexavam todas as sintéticas e o
                // export de planilha entrava em loop infinito (while getBatch).
                if (!isset($query_data['@limit'])) {
                    $evaluations = array_merge($evaluations, $synthetic_evaluations);
                } else {
                    $limit = intval($query_data['@limit']);
                    $page = isset($query_data['@page']) ? max(1, intval($query_data['@page'])) : 1;
                    $offset = ($page - 1) * $limit;
                    $remaining = $limit - count($evaluations);

                    if ($remaining > 0) {
                        $synth_start = max(0, $offset - $real_total);
                        if ($synth_start < count($synthetic_evaluations)) {
                            $evaluations = array_merge(
                                $evaluations,
                                array_slice($synthetic_evaluations, $synth_start, $remaining)
                            );
                        }
                    }
                }
            }
        }
        
        $app->disableAccessControl();
        
        $registration_numbers = array_filter(array_unique(array_map(function($r) { return $r['registration_number']; }, $evaluations)));
        $evaluations_ids = array_filter(array_unique(array_map(function($r) { return $r['evaluation_id']; }, $evaluations)));

        
        $_registrations = $this->_getOpportunityRegistrations($opportunity, $registration_numbers, $query_data);
        $_evaluations = $this->_getOpportunityEvaluations($opportunity, $evaluations_ids);

        $app->disableAccessControl();

        $_result = [];

        foreach($evaluations as $eval) {
            if($_registrations[$eval['registration_id']]) {
                $_result[] = [
                    'registration_id' => $eval['registration_id'],
                    'evaluation' => $_evaluations[$eval['evaluation_id']] ?? null,
                    'registration' => $_registrations[$eval['registration_id']] ?? null,
                    'valuer' => $valuer_by_id[$eval['valuer_agent_id']] ?? null,
                    'committee' => $eval['valuer_committee'] ?? null
                ];
            }
        }

        // Verifica se há uma diretiva de ordenação
        if (!empty($query_data['@order'])) {
            $order_parts = explode(' ', $query_data['@order']);
            $field = $order_parts[0];
            $direction = strtoupper($order_parts[1] ?? 'ASC');

            usort($_result, function($a, $b) use ($field, $direction) {
                $valA = $a['registration'][$field] ?? null;
                $valB = $b['registration'][$field] ?? null;

                if ($valA == $valB) return 0;

                if ($direction === 'DESC') {
                    return $valA < $valB ? 1 : -1;
                } else {
                    return $valA > $valB ? 1 : -1;
                }
            });
        }

        if(!$opportunity->canUser("@control")){
            $avaliableEvaluationFields = (!empty($opportunity->avaliableEvaluationFields) || $opportunity->avaliableEvaluationFields != "") ? $opportunity->avaliableEvaluationFields : [];
            foreach($_result as $key => $res){
                if(!isset($avaliableEvaluationFields['agentsSummary']) || ($avaliableEvaluationFields['agentsSummary'] !== true && $avaliableEvaluationFields['agentsSummary'] !== 'true')){
                    $_result[$key]['registration']['owner'] =  [];
                    $_result[$key]['registration']['agentsData'] =  [];
                }
            }
        }

        return (object) ['evaluations' => $_result, 'count' => $queryNumberOfResults];
    }

    /**
    * Reconcilia resultados de avaliações
    * 
    * Esta ação requer autenticação e permissão '@control' na oportunidade.
    * Recalcula e atualiza os resultados consolidados das avaliações.
    * 
    * @return void
    */
    function ALL_reconsolidateResults() {
        $this->requireAuthentication();

        ini_set('max_execution_time', 0);
        ini_set('memory_limit', '-1');

        $opportunity = $this->requestedEntity;

        $opportunity->checkPermission('@control');

        $app = App::i();

        $conn = $app->em->getConnection();

        $conn->executeQuery("
            UPDATE 
                registration
            SET
                consolidated_result = '0'
            WHERE
                opportunity_id = :opp AND
                id IN (
                    SELECT registration_id 
                    FROM registration_evaluation
                )
        ", ['opp' => $opportunity->id]);

        $registrations = $conn->fetchAll("
            SELECT r.id 
            FROM registration r
            WHERE
                opportunity_id = :opp AND
                status > 0
            ORDER BY r.id ASC
        ", ['opp' => $opportunity->id]);

        $repo = $app->repo('Registration');
        $c = 0;
        $num = count($registrations);

        $app->applyHookBoundTo($this, 'controller(opportunity).reconsolidateResult', [$opportunity, &$registrations]);

        foreach ($registrations as $reg) {
            $c++;
            $reg = (object) $reg;
            $registration = $repo->find($reg->id);
            /** @var Registration $registration */
            $app->log->debug("({$c}/{$num}) reconsolidando avaliaçoes da inscrição {$registration->number} (ID: {$registration->id})");
            
            $registration->__skipQueuingPCacheRecreation = true;
            
            $registration->consolidateResult();

            $app->em->clear();
        }

        $url = $app->createUrl('oportunidade', $opportunity->id);
        $app->redirect($url);
    }

    /**
    * Exporta configuração de campos
    * 
    * Esta ação requer autenticação e permissão 'modify' na oportunidade.
    * Exporta a configuração de campos e arquivos da oportunidade.
    * 
    * @return void
    */
    function GET_exportFields() {
        $this->requireAuthentication();

        $app = App::i();

        if(!key_exists('id', $this->urlData)){
            $app->pass();
        }

        $fields = $app->repo("RegistrationFieldConfiguration")->findBy(array('owner' => $this->urlData['id']));

        foreach ($fields as &$field) {
            if ($field->conditionalField) {
                $conditional_field_id = str_replace('field_', '', $field->conditionalField);
    
                $conditional_field_exists = false;
                foreach ($fields as $f) {
                    if (isset($f->id) && $f->id == $conditional_field_id) {
                        $conditional_field_exists = true;
                        break;
                    }
                }
    
                if (!$conditional_field_exists) {
                    $field->conditionalField = null;
                    $field->conditional = false;
                    $field->conditionalValue = false;
                }
            }
        }

        $files = $app->repo("RegistrationFileConfiguration")->findBy(array('owner' => $this->urlData['id']));

        foreach ($files as &$file) {
            if ($file->conditionalField) {
                $conditional_field_id = str_replace('field_', '', $file->conditionalField);
    
                $conditional_field_exists = false;
                foreach ($fields as $f) {
                    if (isset($f->id) && $f->id == $conditional_field_id) {
                        $conditional_field_exists = true;
                        break;
                    }
                }
    
                if (!$conditional_field_exists) {
                    $file->conditionalField = null;
                    $file->conditional = false;
                    $file->conditionalValue = false;
                }
            }
        }

        $opportunity =  $app->repo("Opportunity")->find($this->urlData['id']);

        if (!$opportunity->canUser('modify'))
            return false; //TODO return error message?

        $opportunityMeta = array(
            'registrationCategories',
            'useAgentRelationColetivo',
            'registrationLimitPerOwner',
            'registrationCategDescription',
            'registrationCategTitle',
            'useAgentRelationInstituicao',
            'introInscricoes',
            'useSpaceRelationIntituicao',
            'registrationSeals',
            'registrationLimit',
            'registrationRanges',
            'registrationProponentTypes',
            'isContinuousFlow',
            'continuousFlow',
            'hasEndDate',
            'publishTimestamp',
            'registrationTo'
        );

        $metadata = [];

        foreach ($opportunityMeta as $key) {
            if($key == 'publishTimestamp') {
                $metadata[$key] = $opportunity->lastPhase->{$key};
                continue;
            }
            $metadata[$key] = $opportunity->{$key};
        }

        $result = array(
            'files' => $files,
            'fields' => $fields,
            'meta' => $metadata
        );

        header('Content-disposition: attachment; filename=opportunity-'.$this->urlData['id'].'-fields.txt');
        header('Content-type: text/plain');
        echo json_encode($result);
    }

    /**
    * Importa configuração de campos
    * 
    * Esta ação requer autenticação e permissão 'modify' na oportunidade.
    * Importa configuração de campos e arquivos para a oportunidade.
    * 
    * @return void
    */
    function POST_importFields() {
        $this->requireAuthentication();

        $app = App::i();

        if(!key_exists('id', $this->urlData)){
            $app->pass();
        }

        $opportunity_id = $this->urlData['id'];

        if (isset($_FILES['fieldsFile']) && isset($_FILES['fieldsFile']['tmp_name']) && is_readable($_FILES['fieldsFile']['tmp_name'])) {

            $importFile = fopen($_FILES['fieldsFile']['tmp_name'], "r");
            $importSource = fread($importFile,filesize($_FILES['fieldsFile']['tmp_name']));
            $importSource = json_decode($importSource);

            /** @var Entities\Opportunity */
            $opportunity =  $app->repo("Opportunity")->find($opportunity_id);

            $app->enqueueOrReplaceJob(ImportFields::SLUG, [
                'opportunity' => $opportunity,
                'importSource' => $importSource,
                'authenticatedUser' => $app->user,
            ], 'now');

            return $this->json(true);
        }

        return $this->json(false);

    }

    /**
    * Salva ordem dos campos
    * 
    * Esta ação requer autenticação e permissão 'modify' na oportunidade.
    * Salva a ordem de exibição dos campos e arquivos.
    * 
    * @return void
    */
    function POST_saveFieldsOrder() {

        $this->requireAuthentication();

        $app = App::i();

        $owner = $this->requestedEntity;

        if(!$owner){
            $app->pass();
        }

        $owner->checkPermission('modify');

        $savedFields = array();

        $savedFields['fields'] = $owner->registrationFieldConfigurations;
        $savedFields['files'] = $owner->registrationFileConfigurations;

        if (!is_array($this->postData['fields'])){
            return false;
        }

        foreach ($this->postData['fields'] as $field) {

            $type = $field['fieldType'] == 'file' ? 'files' : 'fields';

            foreach ($savedFields[$type] as $savedField) {

                if ($field['id'] == $savedField->id) {

                    $savedField->displayOrder = (int) $field['displayOrder'];
                    $savedField->save(true);

                    break;

                }

            }

        }

    }

    /**
    * Exibe construtor de formulário
    * 
    * Esta ação requer autenticação e permissão 'modify' na oportunidade.
    * Exibe a interface para construção do formulário de inscrição.
    * 
    * @return void
    */
    function GET_formBuilder() {
        $this->requireAuthentication();
        $app = App::i();

        $entity = $this->requestedEntity;

        if (!$entity) {
            $app->pass();
        }

        $entity->checkPermission('modify');
        
        if($entity->usesLock()) {
            if($lock = $entity->isLocked()) {
                $current_token = $_COOKIE['lockToken'] ?? null;
    
                if(!($current_token 
                    && $current_token == $lock['token']
                    && $app->user->id == $lock['userId'])   
                ) {
                    if($app->user->id !== $lock['userId']) {
                        unset($lock['token']);
                    } else {
                        $app->view->jsObject['lockToken'] = $lock['token'];
                    }

                    $app->view->jsObject['entityLock'] = $lock;
    
                    $app->hook("controller({$this->id}).render(edit)", function(&$template) use($entity) {
                        $template = "locked";
                    });
                } else {
                    $app->view->jsObject['lockToken'] = $current_token;
                }
            } else {
                $lock_token = $entity->lock();
                $app->view->jsObject['lockToken'] = $lock_token;
            }
        }

        $this->render('form-builder', ['entity' => $entity]);
    }

    /**
    * Exibe lista de inscrições
    * 
    * Esta ação requer autenticação e permissão 'modify' na oportunidade.
    * Exibe a lista de inscrições da oportunidade.
    * 
    * @return void
    */
    function GET_registrations() {
        $this->requireAuthentication();
        $app = App::i();

        $entity = $this->requestedEntity;
        
        $entity->registerRegistrationMetadata(true);
        
        if (!$entity) {
            $app->pass();
        }

        $entity->checkPermission('modify');

        $this->render('registrations', ['entity' => $entity]);
    }

    /**
    * Exibe avaliações do usuário
    * 
    * Esta ação requer autenticação e permissão 'viewEvaluations' na oportunidade.
    * Exibe as avaliações realizadas pelo usuário atual.
    * 
    * @return void
    */
    function GET_userEvaluations() {
        $this->requireAuthentication();

        $app = App::i();

        $opportunity = $this->requestedEntity;

        if(!$opportunity || !$opportunity->evaluationMethodConfiguration) {
            $app->pass();
        }

        $opportunity->checkPermission('viewEvaluations');

        $this->entityClassName = EvaluationMethodConfiguration::class;

        if($user_id = (int) ($this->data['user'] ?? false)) {
            $valuer_user = $app->repo('User')->find($user_id);

            if(!$valuer_user) {
                $app->pass();
            }

            if(!$valuer_user->equals($app->user)) {
                $opportunity->checkPermission('@control');
            }
        } else {
            $valuer_user = $app->user;
        }

        $opportunity->registerRegistrationMetadata(true);

        $this->render('evaluations-list--user', ['entity' => $opportunity->evaluationMethodConfiguration, 'valuer_user' => $valuer_user]);
    }

    /**
    * Exibe todas as avaliações
    * 
    * Esta ação requer autenticação e permissão '@control' na oportunidade.
    * Exibe todas as avaliações da oportunidade.
    * 
    * @return void
    */
    function GET_allEvaluations() {
        $this->requireAuthentication();

        $app = App::i();

        $opportunity = $this->requestedEntity;

        if(!$opportunity || !$opportunity->evaluationMethodConfiguration) {
            $app->pass();
        }

        $opportunity->checkPermission('@control');

        $this->entityClassName = EvaluationMethodConfiguration::class;

        $opportunity->registerRegistrationMetadata(true);

        $this->render('evaluations-list--all', ['entity' => $opportunity->evaluationMethodConfiguration]);
    }

    /**
    * Reabre avaliações
    * 
    * Esta ação requer autenticação e permissão 'manageEvaluationCommittee'.
    * Reabre avaliações enviadas por um usuário específico.
    * 
    * @return void
    */
    public function POST_reopenEvaluations() {
        $this->requireAuthentication();

        $app = App::i();

        if (!$this->data['opportunityId']) {
            $app->pass();
        }

        $opportunity = $this->repository->find($this->data['opportunityId']);

        if(!$opportunity ||!$opportunity->evaluationMethodConfiguration) {
            $app->pass();
        }

        $opportunity->evaluationMethodConfiguration->checkPermission('manageEvaluationCommittee');
        
        $user = $app->repo("User")->find($this->data['uid']);

        $query = $app->em->createQuery(
            "SELECT e.id 
                FROM 
                    MapasCulturais\\Entities\\RegistrationEvaluation e 
                JOIN 
                    e.registration r
                WHERE 
                    e.user =:user AND 
                    r.opportunity =:opportunity AND 
                    e.status = 2"
        );

        $query->setParameters([
            'user' => $user,
            'opportunity' => $opportunity
        ]);

        if ($evaluation_ids = $query->getScalarResult()) {
            foreach ($evaluation_ids as $id) {
                $id = $id['id'];
                $evaluation = $app->repo('RegistrationEvaluation')->find($id);
                $evaluation->status = RegistrationEvaluation::STATUS_EVALUATED;
                $evaluation->save(true);
                $app->log->info("Reabrindo avaliação - " . $evaluation);
            }
        }
        $this->json($opportunity);
    }

    /**
     * Lista avaliações enviadas que o gestor pode reabrir para um avaliador.
     */
    public function GET_reopenableEvaluations() {
        $this->requireAuthentication();

        $opportunity_id = $this->data['opportunityId'] ?? null;
        $user_id = $this->data['uid'] ?? null;
        $after_id = $this->data['afterId'] ?? null;
        $requested_limit = $this->data['limit'] ?? 25;

        if (!filter_var($opportunity_id, FILTER_VALIDATE_INT) ||
            !filter_var($user_id, FILTER_VALIDATE_INT) ||
            ($after_id !== null && (!filter_var($after_id, FILTER_VALIDATE_INT) || (int) $after_id < 1)) ||
            !filter_var($requested_limit, FILTER_VALIDATE_INT) ||
            (int) $requested_limit < 1) {
            $this->errorJson(i::__('Parâmetros inválidos para listar as avaliações enviadas.'), 400);
        }

        $app = App::i();
        $opportunity = $this->repository->find((int) $opportunity_id);
        if (!$opportunity || !$opportunity->evaluationMethodConfiguration) {
            $this->errorJson(i::__('Oportunidade não encontrada.'), 404);
        }

        $opportunity->evaluationMethodConfiguration->checkPermission('manageEvaluationCommittee');

        $user = $app->repo('User')->find((int) $user_id);
        if (!$user) {
            $this->errorJson(i::__('Avaliador não encontrado.'), 404);
        }

        $limit = min((int) $requested_limit, 50);
        $parameters = ['user' => $user, 'opportunity' => $opportunity];
        $where = 'e.user = :user AND r.opportunity = :opportunity AND e.status = :status';
        $parameters['status'] = RegistrationEvaluation::STATUS_SENT;

        $count_query = $app->em->createQuery(
            'SELECT COUNT(e.id) FROM MapasCulturais\\Entities\\RegistrationEvaluation e JOIN e.registration r WHERE ' . $where
        );
        $count_query->setParameters($parameters);
        $total = (int) $count_query->getSingleScalarResult();

        if ($after_id !== null) {
            $where .= ' AND e.id > :afterId';
            $parameters['afterId'] = (int) $after_id;
        }

        $query = $app->em->createQuery(
            'SELECT e.id AS id, r.number AS registrationNumber ' .
            'FROM MapasCulturais\\Entities\\RegistrationEvaluation e JOIN e.registration r ' .
            'WHERE ' . $where . ' ORDER BY e.id ASC'
        );
        $query->setParameters($parameters);
        $query->setMaxResults($limit + 1);
        $rows = $query->getScalarResult();
        $has_more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $evaluations = array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'registrationNumber' => $row['registrationNumber'],
            ];
        }, $rows);

        $this->json([
            'evaluations' => $evaluations,
            'total' => $total,
            'nextCursor' => $has_more ? end($evaluations)['id'] : null,
        ]);
    }

    /**
     * Reabre somente as avaliações enviadas selecionadas pelo gestor.
     */
    public function POST_reopenSelectedEvaluations() {
        $this->requireAuthentication();

        $opportunity_id = $this->data['opportunityId'] ?? null;
        $user_id = $this->data['uid'] ?? null;
        $evaluation_ids = $this->data['evaluationIds'] ?? null;

        if (!filter_var($opportunity_id, FILTER_VALIDATE_INT) ||
            !filter_var($user_id, FILTER_VALIDATE_INT) ||
            !is_array($evaluation_ids) || !$evaluation_ids) {
            $this->errorJson(i::__('Informe a oportunidade, o avaliador e as avaliações enviadas.'), 400);
        }

        $ids = [];
        foreach ($evaluation_ids as $id) {
            if ((!is_int($id) && !is_string($id)) || !filter_var($id, FILTER_VALIDATE_INT)) {
                $this->errorJson(i::__('A seleção de avaliações é inválida.'), 400);
            }
            $ids[] = (int) $id;
        }
        $ids = array_values(array_unique($ids));

        $app = App::i();
        $opportunity = $this->repository->find((int) $opportunity_id);
        if (!$opportunity || !$opportunity->evaluationMethodConfiguration) {
            $this->errorJson(i::__('Oportunidade não encontrada.'), 404);
        }

        $opportunity->evaluationMethodConfiguration->checkPermission('manageEvaluationCommittee');

        $user = $app->repo('User')->find((int) $user_id);
        if (!$user) {
            $this->errorJson(i::__('Avaliador não encontrado.'), 404);
        }

        $evaluations = [];
        foreach ($ids as $id) {
            $evaluation = $app->repo('RegistrationEvaluation')->find($id);
            if (!$evaluation ||
                $evaluation->user->id !== $user->id ||
                $evaluation->registration->opportunity->id !== $opportunity->id) {
                $this->errorJson(i::__('A seleção contém avaliação fora desta oportunidade ou deste avaliador.'), 400);
            }
            if ($evaluation->status !== RegistrationEvaluation::STATUS_SENT) {
                $this->errorJson(i::__('A seleção contém avaliação que não está enviada. Atualize a lista e tente novamente.'), 409);
            }
            $evaluations[] = $evaluation;
        }

        $app->em->beginTransaction();
        try {
            foreach ($evaluations as $evaluation) {
                $evaluation->status = RegistrationEvaluation::STATUS_EVALUATED;
                $evaluation->save(true);
            }
            $app->em->commit();
        } catch (\Throwable $error) {
            $app->em->rollback();
            throw $error;
        }

        $this->json(['reopened' => count($evaluations)]);
    }

    /**
     * Corrige ponteiros entre fases de inscrições
     * 
     * Esta ação requer autenticação.
     * Corrige os IDs de inscrição entre fases sequenciais da oportunidade.
     * 
     * @return void
     */
    public function ALL_fixNextPhaseRegistrationIds():void
    {
        $this->requireAuthentication();

        $opportunity = $this->requestedEntity;

        $opportunity->fixNextPhaseRegistrationIds();

    }

    /**
    * Busca oportunidades avaliáveis
    * 
    * Esta ação requer autenticação.
    * Retorna oportunidades que o usuário pode avaliar.
    * 
    * @return void
    */
    public function API_findEvaluable(): void {
        $this->requireAuthentication();

        $app = App::i();

        $user_id = $this->data['@user'] ?? $app->user->id;
        $user = $app->repo('User')->find($user_id);
        
        $user->profile->checkPermission('@control');

        $opportunity_ids = $app->repo('Opportunity')->findValuerOpportunities($user->id, only_ids: true); 

        if (empty($opportunity_ids)) {
            $this->apiAddHeaderMetadata($this->data, [], 0);
            $this->apiResponse([]);
            return;
        }

        $query_params = $this->data;
        $query_params['id'] = API::IN($opportunity_ids);

        unset($query_params['@user']);

        $query = new ApiQuery(EntitiesOpportunity::class, $query_params);
        $result = $query->find();

        $this->apiAddHeaderMetadata($query_params, $result, $query->count());
        $this->apiResponse($result);
    }

    /**
    * Recalcula o campo eligible das inscrições de uma oportunidade
    * 
    * Esta ação requer autenticação e permissão '@control' na oportunidade.
    * Recalcula o campo eligible para todas as inscrições da primeira fase
    * baseado na configuração atual de políticas afirmativas/cotas.
    * 
    * @return void
    */
    public function API_recalculateEligible(): void {
        $this->requireAuthentication();

        $app = App::i();
        $opportunity_id = (int) ($this->data['id'] ?? $this->data['@opportunity'] ?? 0);
        $opportunity = $this->_getOpportunity($opportunity_id);
        $opportunity->checkPermission('@control');

        $first_phase = $opportunity->firstPhase;
        $em = $opportunity->evaluationMethodConfiguration;

        if (!$em || $em->type->id !== 'technical') {
            $this->errorJson(i::__('Esta oportunidade não possui avaliação técnica configurada.'), 400);
            return;
        }

        $quota_config = $em->quotaConfiguration;
        if (!$quota_config || !($quota_config->rules ?? [])) {
            $this->errorJson(i::__('Esta oportunidade não possui cotas configuradas.'), 400);
            return;
        }

        $app->disableAccessControl();

        $first_phase->registerRegistrationMetadata();

        $query = new ApiQuery(Registration::class, [
            'opportunity' => API::EQ($first_phase->id),
            '@select' => 'id',
            'status' => API::GTE(0),
        ]);
        $registrations = $query->find();

        $updated = 0;
        $eligible_count = 0;
        $connection = $app->em->getConnection();

        foreach ($registrations as $reg_data) {
            $registration = $app->repo('Registration')->find($reg_data['id']);
            if (!$registration) {
                continue;
            }

            $eligible = false;
            $proponent_type = $registration->proponentType ?: 'default';

            foreach ($quota_config->rules as $rule) {
                $field_name = $rule->fields->$proponent_type->fieldName ?? null;
                if (!$field_name) {
                    continue;
                }

                $field_value = (array) ($registration->$field_name ?? []);
                $eligible_values = (array) ($rule->fields->$proponent_type->eligibleValues ?? []);

                if (array_intersect($field_value, $eligible_values)) {
                    $eligible = true;
                    break;
                }
            }

            $eligible_str = $eligible ? 'true' : 'false';

            $connection->executeQuery(
                "UPDATE registration SET eligible = :eligible WHERE id = :id",
                ['eligible' => $eligible_str, 'id' => $registration->id]
            );

            $updated++;
            if ($eligible) {
                $eligible_count++;
            }

            if ($registration->nextPhase) {
                $connection->executeQuery(
                    "UPDATE registration SET eligible = :eligible WHERE id = :id",
                    ['eligible' => $eligible_str, 'id' => $registration->nextPhase->id]
                );
            }
        }

        $app->enableAccessControl();

        $this->apiResponse([
            'success' => true,
            'message' => i::__('Campo eligible recalculado com sucesso.'),
            'total' => $updated,
            'eligible' => $eligible_count,
            'notEligible' => $updated - $eligible_count,
        ]);
    }
    
}
