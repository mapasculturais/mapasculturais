<?php
namespace MapasCulturais\Controllers;

use DateTime;
use MapasCulturais\App;
use MapasCulturais\Traits;
use MapasCulturais\Entities;
use MapasCulturais\Definitions;
use MapasCulturais\Entities\Registration as EntityRegistration;
use MapasCulturais\Entities\OpportunityMeta;
use MapasCulturais\Entities\RegistrationEvaluation;
use MapasCulturais\Entities\RegistrationSpaceRelation as RegistrationSpaceRelationEntity;
use MapasCulturais\i;

/**
 * Registration Controller
 *
 * By default this controller is registered with the id 'registration'.
 *
 *  @property-read \MapasCulturais\Entities\Registration $requestedEntity The Requested Entity
 */
class Registration extends EntityController {
    use Traits\ControllerUploads,
        Traits\ControllerAgentRelation,
    	Traits\ControllerSealRelation,
        Traits\ControllerAPI;

    function __construct() {
        $app = App::i();
        $app->hook('POST(registration.upload):before', function() use($app) {
            $mime_types = [
                'application/pdf',
                'audio/.+',
                'video/.+',
                'image/(gif|jpeg|pjpeg|png)',

                // ms office
                'application/msword',
                'application/vnd\.openxmlformats-officedocument\.wordprocessingml\.document',
                'application/vnd\.openxmlformats-officedocument\.wordprocessingml\.template',
                'application/vnd\.ms-word\.document\.macroEnabled\.12',
                'application/vnd\.ms-word\.template\.macroEnabled\.12',
                'application/vnd\.ms-excel',
                'application/vnd\.openxmlformats-officedocument\.spreadsheetml\.sheet',
                'application/vnd\.openxmlformats-officedocument\.spreadsheetml\.template',
                'application/vnd\.ms-excel\.sheet\.macroEnabled\.12',
                'application/vnd\.ms-excel\.template\.macroEnabled\.12',
                'application/vnd\.ms-excel\.addin\.macroEnabled\.12',
                'application/vnd\.ms-excel\.sheet\.binary\.macroEnabled\.12',
                'application/vnd\.ms-powerpoint',
                'application/vnd\.openxmlformats-officedocument\.presentationml\.presentation',
                'application/vnd\.openxmlformats-officedocument\.presentationml\.template',
                'application/vnd\.openxmlformats-officedocument\.presentationml\.slideshow',
                'application/vnd\.ms-powerpoint\.addin\.macroEnabled\.12',
                'application/vnd\.ms-powerpoint\.presentation\.macroEnabled\.12',
                'application/vnd\.ms-powerpoint\.template\.macroEnabled\.12',
                'application/vnd\.ms-powerpoint\.slideshow\.macroEnabled\.12',

                // libreoffice / openoffice
                'application/vnd\.oasis\.opendocument\.chart',
                'application/vnd\.oasis\.opendocument\.chart-template',
                'application/vnd\.oasis\.opendocument\.formula',
                'application/vnd\.oasis\.opendocument\.formula-template',
                'application/vnd\.oasis\.opendocument\.graphics',
                'application/vnd\.oasis\.opendocument\.graphics-template',
                'application/vnd\.oasis\.opendocument\.image',
                'application/vnd\.oasis\.opendocument\.image-template',
                'application/vnd\.oasis\.opendocument\.presentation',
                'application/vnd\.oasis\.opendocument\.presentation-template',
                'application/vnd\.oasis\.opendocument\.spreadsheet',
                'application/vnd\.oasis\.opendocument\.spreadsheet-template',
                'application/vnd\.oasis\.opendocument\.text',
                'application/vnd\.oasis\.opendocument\.text-master',
                'application/vnd\.oasis\.opendocument\.text-template',
                'application/vnd\.oasis\.opendocument\.text-web',

                // compacted files
                'application/x-rar',
                'application/x-rar-compressed',
                'application/octet-stream',
                'application/x-zip-compressed',
                'application/x-zip',
                'application/zip'

            ];
            $registration = $this->requestedEntity;
            foreach($registration->opportunity->registrationFileConfigurations as $rfc){
                // Se o campo tem tipos de arquivo definidos, usa eles; senão usa os tipos padrão
                $allowed_mime_types = $mime_types;
                if(!empty($rfc->allowedFileTypes) && is_array($rfc->allowedFileTypes)) {
                    $allowed_mime_types = $rfc->allowedFileTypes;
                }

                $fileGroup = new Definitions\FileGroup($rfc->fileGroupName, $allowed_mime_types, \MapasCulturais\i::__('O arquivo enviado não é um documento válido.'), true, null, true);
                $app->registerFileGroup('registration', $fileGroup);
            }
        });

        $app->hook('entity(Registration).file(rfc_<<*>>).insert:before', function() use ($app){
            // find registration file configuration
            $rfc = null;
            foreach($this->owner->opportunity->registrationFileConfigurations as $r){
                if($r->fileGroupName === $this->group){
                    $rfc = $r;
                }
            }
            $finfo = pathinfo($this->name);
            $hash = uniqid();

            $fname_title_part = substr($app->slugify($rfc->title),0,64);
            
            $this->name = "{$this->owner->number} - {$hash} - {$fname_title_part}.{$finfo['extension']}";
            $tmpFile = $this->tmpFile;
            $tmpFile['name'] = $this->name;
            $this->tmpFile = $tmpFile;
        });

        $app->hook('entity(Registration).file(rfc_<<*>>).insert:after', function() use ($app){
            $registeredGroup = $app->getRegisteredFileGroup($this->owner->controllerId, $this->group);
            
            if($registeredGroup->unique) {
                if($old_files = $app->repo($this->className)->findBy(['owner' => $this->owner, 'group' => $this->group])) {
                    foreach($old_files as $old_file) {
                        if($old_file->id != $this->id) {
                            $old_file->delete(true);
                        }
                    }
                }
            }
        });

        $app->hook('<<GET|POST|PUT|PATCH|DELETE>>(registration.<<*>>):before', function() {
            $registration = $this->getRequestedEntity();
           
            if(!$registration || !$registration->id){
                return;
            }

            $registration->registerFieldsMetadata();
            
        });
        //Dados recebido vindo da criação do formulário quando seleciona opção do espaço
        $app->hook('POST(registration.spaceRel)' , function() {
           $this->createSpaceRelation();
        });

        parent::__construct();
    }
    

    function PATCH_single($data = null)
    {
        $entity = $this->requestedEntity;
        $data = $this->postData;

        // se estiver no modo "editableFields", filtra os dados da requisição para 
        // passar somente os que estão abertos para edição
        if ($entity->status > 0 && $entity->canUser('sendEditableFields')) {
            foreach(array_keys($data) as $key) {
                if($key !== 'editableFields' && !in_array($key, $entity->editableFields)) {
                    unset($data[$key]);
                }
            }
        }
        
        parent::PATCH_single($data);
    }

     /**
     * metodo vindo da edição da oportunidade, no campo de ESPAÇO CULTURAL tem que fazer a 
     * verificação se já tem registro na tabela, se tiver deve fazer um update para o novo
     * registro, caso contrário, deve fazer o registro
     */
    function createSpaceRelation() {
        $app = App::i();
        $sel = $app->repo('OpportunityMeta')->findOneBy([
            'owner' =>  $this->postData['object_id'],
            'key' => $this->postData['key']
        ]);

         if(empty($sel)) {
            $op = $app->repo('Opportunity')->find($this->postData['object_id']);
            $newOpMeta = new OpportunityMeta;
            $newOpMeta->owner = $op;
            $newOpMeta->key = $this->postData['key'];
            $newOpMeta->value = $this->postData['value'];
            $newOpMeta->save(true);
            $this->json(['message' => 'Edição realizada', 'status' => 200, 'type' => 'success']);
        }else{
            $sel->setValue($this->postData['value']);
            $sel->save(true);
            $this->json(['message' => 'Edição realizada', 'status' => 200, 'type' => 'success']);
        }
    }
    function POST_createSpaceRelation(){
        $this->requireAuthentication();
        
        $app = App::i();

        $space = $app->repo('Space')->find($this->postData['id']);
        $registration = $app->repo('Registration')->find($this->data['id']);

        $relation = new RegistrationSpaceRelationEntity();
        $relation->space = $space;
        $relation->owner = $registration;
        
        $this->_finishRequest($relation, true);
    }

    /**
     * Removes the space relation with the given id.
     * 
     * This action requires authentication.
     * 
     * @WriteAPI POST removeSpaceRelation
     */
    public function POST_removeSpaceRelation(){
        $this->requireAuthentication();
        $app = App::i();

        if(!$this->urlData['id'])
            $app->pass();

        $registrationEntity = $this->repository->find($this->data['id']);
        $space = $app->repo('Space')->find($this->postData['id']);
        
        $result = false;
        if(is_object($registrationEntity) && !is_null($space)){
            if ($spaceRelation = $app->repo('SpaceRelation')->findOneBy([
                'objectId' => $registrationEntity->id, 
                'space' => $space->id 
            ])) {
                $spaceRelation->delete(true);
                $result = true;
            }

        }       
        
        $this->json($result);
    }

    /**
    * Exclui uma inscrição (apenas se estiver com status rascunho)
    * 
    * Esta ação requer autenticação e permissão 'remove' na inscrição.
    * Apenas inscrições com status 0 (rascunho) podem ser excluídas.
    * 
    * @return void
    */
    public function POST_deleteRegistration()
    {
        $this->requireAuthentication();

        $entity = $this->requestedEntity;
        $result = false;
        try {
            $entity->checkPermission('remove');
            if ($entity->status == 0) {
                $entity->delete();
            }
            $result = $entity;
        } catch (\Throwable $th) {
            $result = false;
        }

        $this->json($result);
    }

    /**
    * Reabre uma avaliação para edição
    * 
    * Esta ação requer autenticação e permite que um avaliador reabra
    * uma avaliação que já foi enviada, desde que ainda esteja dentro
    * do período de avaliação.
    * 
    * @return void
    */
    public function POST_reopenEvaluation()
    {
        $this->requireAuthentication();

        $app = App::i();

        if (!$this->urlData['id']) {
            $app->pass();
        }

        $uid = isset($this->data['uid']) ? $this->data['uid'] : $app->user->id;
        $entity = $this->repository->find($this->data['id']);
        $user = $app->repo("User")->find($uid);

        if ($evaluation = $entity->getUserEvaluation($user)) {

            $today = new DateTime("now");
            $evaluationMethod = $evaluation->evaluationMethodConfiguration;

            if ($today >= $evaluationMethod->evaluationFrom && $today < $evaluationMethod->evaluationTo) {
                $evaluation->registration->checkPermission('evaluate');
                $evaluation->status = RegistrationEvaluation::STATUS_DRAFT;
                $evaluation->save(true);
                $this->json($evaluation);
            }

            return null;
        }
    }

    /**
    * Envia uma avaliação
    * 
    * Esta ação requer autenticação e permite que um avaliador envie
    * sua avaliação, desde que ainda esteja dentro do período de avaliação.
    * 
    * @return void
    */
    public function POST_sendEvaluation(){
        $this->requireAuthentication();

        $app = App::i();

        if(!$this->urlData['id']){
        $app->pass();
        }

        $entity = $this->repository->find($this->data['id']);
        $user = $app->user;
        
        if($evaluation = $entity->getUserEvaluation($user)){
            
            $today = new DateTime("now");
            $evaluationMethod = $evaluation->evaluationMethodConfiguration;
           
            if($today >= $evaluationMethod->evaluationFrom && $today < $evaluationMethod->evaluationTo){
                $evaluation->send(true);
                $this->json($evaluation);
            }

            return null;
        }
    }

    /**
    * Cria URL para ações do controlador
    * 
    * Sobrescreve o método padrão para mapear ações 'single' e 'edit'
    * para a ação 'view'.
    * 
    * @param string $actionName Nome da ação
    * @param array $data Dados para a URL
    * @return string URL gerada
    */
    public function createUrl($actionName, array $data = array()) {
        if($actionName == 'single' || $actionName == 'edit'){
            $actionName = 'view';
        }
        
        return parent::createUrl($actionName, $data);
    }

    function registerRegistrationMetadata(\MapasCulturais\Entities\Opportunity $opportunity){
        $opportunity->registerRegistrationMetadata();
    }
    
    function getPreviewEntity(){
        $app = App::i();
        
        $id = isset($this->urlData['id']) ? $this->urlData['id'] : (isset($this->urlData[0]) ? $this->urlData[0] : null);
        $referer = $app->request->getReferer()[0] ?? "";
        if($id == -1 && $referer && preg_match("#/(\d+-preview)/#", $referer, $matches)) {
            $id = $matches[1];
        }

        if(preg_match('/^(\d+)-preview$/', $id ?? '', $matches)){
            $opportunity = $app->repo('Opportunity')->find($matches[1]);

            $registration = new $this->entityClassName;
            $registration->id = -1;
            $registration->preview = true;

            $registration->opportunity = $opportunity;

            $registration->owner = $app->user->profile;
            
            return $registration;
        } else {
            return null;
        }
    }

    /**
     * @return \MapasCulturais\Entities\Registration
     */
    function getRequestedEntity(): ?EntityRegistration {
        $app = App::i();

        if($preview_entity = $this->getPreviewEntity()){
            if($app->request->getMethod() != "GET"){
                $this->errorJson(['message' => [\MapasCulturais\i::__('Este formulário é um pré-visualização da da ficha de inscrição.')]]);
            } else {
                return $preview_entity;
            }
        }

        /**
         * @var EntityRegistration
         */
        $requested_entity = parent::getRequestedEntity();
        
        if($app->auth->isUserAuthenticated() && !$app->isEntityPermissionCacheRecreated($requested_entity)) {
            $requested_entity->recreatePermissionCache([$app->user]);
        }

        return $requested_entity;
    }

    /**
     *
     * @return \MapasCulturais\Entities\Opportunity
     */
    function getRequestedOpportunity(){
        $app = App::i();
       
        if(!isset($this->urlData['opportunityId']) || !intval($this->urlData['opportunityId'])){
            $app->pass();
        }

        $opportunity = $app->repo('Opportunity')->find(intval($this->urlData['opportunityId']));
       
        if(!$opportunity){
            $this->pass();
        }

        return $opportunity;
    }

    function GET_preview(){
        $this->requireAuthentication();

        $opportunity = $this->getRequestedOpportunity();

        $opportunity->checkPermission('@control');

        $registration = $this->getPreviewEntity();

        $registration->opportunity = $opportunity;
        
        $this->_requestedEntity = $registration;
        
        $this->render('edit', ['entity' => $registration, 'preview' => true]);
    }

    function GET_create(){
        $this->requireAuthentication();

        $opportunity = $this->getRequestedOpportunity();

        $opportunity->checkPermission('register');

        $registration = new $this->entityClassName;

        $registration->opportunity = $opportunity;

        $this->render('create', ['entity' => $registration]);
    }

    function GET_view(){
        $this->requireAuthentication();
       
        $entity = $this->requestedEntity;

        if(!$entity){
            App::i()->pass();
        }
       
        $entity->checkPermission('view');

        if($entity->status === Entities\Registration::STATUS_DRAFT){
            $this->render('edit', ['entity' => $entity]);
        } else {
            if($entity->opportunity->parent) {
                $app = App::i();
                $parent_registration = $app->repo('Registration')->findOneBy([
                    'opportunity' => $entity->opportunity->parent->id, 
                    'number' => $entity->number
                ]);

                // Fallback para fases sem vínculo por number (ex: fase de execução):
                // redireciona para a inscrição linkada via previousPhaseRegistrationId.
                if (!$parent_registration && $entity->previousPhaseRegistrationId) {
                    $parent_registration = $app->repo('Registration')->find($entity->previousPhaseRegistrationId);
                }

                if ($parent_registration) {
                    $app->redirect($parent_registration->singleUrl);
                }
            }
            parent::GET_single();
        }
    }

    function GET_single(){
        $app = App::i();
        $app->redirect($this->createUrl('view', [$this->data['id']]));
    }

    function GET_edit(){
        $app = App::i();
        $app->redirect($this->createUrl('view', [$this->data['id']]));
    }

    function GET_registrationEdit() {
        $this->requireAuthentication();

        $this->entityClassName = "MapasCulturais\\Entities\\Registration";
        
        $this->layout = "registration";

        $entity = $this->requestedEntity;
        $entity->checkPermission('sendEditableFields');
        
        $this->layout = 'edit-layout';

        $this->render("registration-editable-field", ['entity' => $entity]);
    }

    function POST_setStatusTo(){
        $this->requireAuthentication();
        $app = App::i();

        $registration = $this->requestedEntity;

        if(!$registration){
            $app->pass();
        }

        $status = isset($this->postData['status']) ? $this->postData['status'] : null;

        if($registration->status === EntityRegistration::STATUS_DRAFT && $status != EntityRegistration::STATUS_SENT) {
            $this->errorJson('First status change should be pending');
        }

        $status_dict = $registration->getStatuses();
        $status_dict[1] = 'Sent';

        $method_name = 'setStatusTo' . ucfirst($status_dict[$status]);

        if(!method_exists($registration, $method_name)){
            if($this->isAjax()){
                $this->errorJson('Invalid status name');
            }else{
                $app->halt(200, 'Invalid status name');
            }
        }
        
        $registration->$method_name();

        $app->applyHookBoundTo($this, 'registration.setStatusTo:after', [$registration]);

        if($this->isAjax()){
            $this->json($registration);
        }else{
            $app->redirect($app->request->getReferer());
        }
    }

    function POST_setMultipleStatus() {
        $this->requireAuthentication();

        $_registrations = $this->data;

        if(!is_null($_registrations) && is_array($_registrations) && (count($_registrations) > 0)) {
            $final_statuses = $this->getSmallerStatuses($_registrations['evaluations']);
            foreach ($final_statuses as $reg => $status) {
                $ref = App::i()->em->getReference($this->entityClassName, $reg);
                $ref->_setStatusTo($status);
            }

            return $this->json($final_statuses);
        }
    }

    /**
    * Obtém os menores status de um conjunto de avaliações
    * 
    * Processa um array de avaliações e retorna um array com os menores
    * status encontrados para cada ID de inscrição.
    * 
    * @param array $registrations Array de avaliações
    * @return array Array com os menores status por ID de inscrição
    */
    private function getSmallerStatuses($registrations) {
        if (is_array($registrations)) {
            $filtered = [];
            foreach($registrations as $reg) {
                $_id = intval($reg["reg_id"]);
                $_result = intval($reg["result"]);

                if (key_exists($_id, $filtered)) {
                    if ($filtered[$_id] > $_result)
                        $filtered[$_id] = $_result;
                } else {
                    $filtered[$_id] = $_result;
                }
            }
            return $filtered;
        }

        return array();
    }

    function POST_send(){
        $this->requireAuthentication();
        $app = App::i();

        $registration = $this->requestedEntity;
        
        if(!$registration){
            $app->pass();
        }

        if($errors = $registration->getSendValidationErrors()){
            $this->errorJson($errors);
        }else{
            $registration->send();

            if($this->isAjax()){
                $this->json($registration);
            }else{
                $app->redirect($app->request->getReferer());
            }
        }
    }

    function POST_saveEvaluation(){
        $registration = $this->getRequestedEntity();
        if(isset($this->postData['uid'])){
            $user = App::i()->repo('User')->find($this->postData['uid']);
        } else {
            $user = null;
        }

        if (isset($this->urlData['status'])) {
            if ($this->urlData['status'] === 'evaluated') {
                if ($errors = $registration->getEvaluationMethod()->getValidationErrors($registration->getEvaluationMethodConfiguration(), $this->postData['data'])){
                    $this->errorJson($errors, 400);
                    return;
                }
                $status = Entities\RegistrationEvaluation::STATUS_EVALUATED;
            } else if ($this->urlData['status'] === 'draft') {
                $evaluation = $registration->getUserEvaluation($user);
                if ($evaluation && !$evaluation->canUser('modify', $user)) {
                    $this->errorJson("User {$user->id} is trying to modify evaluation {$evaluation->id}.", 401);
                    return;
                }
                $status = Entities\RegistrationEvaluation::STATUS_DRAFT;
            } else {
                $this->errorJson("Invalid evaluation status {$this->urlData["status"]} received from client.", 400);
                return;
            }
            $evaluation = $registration->saveUserEvaluation(($this->postData['data'] ?? []), $user, $status);
        } else {
            $evaluation = $registration->saveUserEvaluation($this->postData['data'], $user);
        }

        $this->setRegistrationStatus($registration);

        $this->json($evaluation);
    }

    function setRegistrationStatus(Entities\Registration $registration) {
        $evaluation_type = $registration->getEvaluationMethodDefinition()->slug;
        if ("technical" === $evaluation_type) {
            $app = App::i();
            $reg_evaluations = $app->repo('RegistrationEvaluation')->findBy(['registration' => $registration->id]);
            if (is_array($reg_evaluations) && count($reg_evaluations) > 0) {
                $valids = $invalids = 0;
                $_status = "pendent";
                foreach ($reg_evaluations as $_evaluation) {
                    if (property_exists($_evaluation->evaluationData, "viability")) {
                        if ("invalid" === $_evaluation->evaluationData->viability) {
                            $invalids++;
                        } else if ("valid" === $_evaluation->evaluationData->viability) {
                            $valids++;
                        }
                    }
                }

                if ($invalids > $valids) {
                    $_status = "invalid";
                    $registration->forceSetStatus($registration, $_status);
                }

            }
        }
    }

    function POST_saveEvaluationAndChangeStatus(){
        $registration = $this->getRequestedEntity();

        if(isset($this->postData['uid'])){
            $user = App::i()->repo('User')->find($this->postData['uid']);
        } else {
            $user = null;
        }

        if(isset($this->urlData['status']) && $this->urlData['status'] === 'evaluated'){
            if($errors = $registration->getEvaluationMethod()->getValidationErrors($registration->getEvaluationMethodConfiguration(), $this->postData['data'])){
                $this->errorJson($errors, 400);
                return;
            } else {
                $status = Entities\RegistrationEvaluation::STATUS_EVALUATED;
                $evaluation = $registration->saveUserEvaluation($this->postData['data'], $user, $status);
            }
        } else {
            $evaluation = $registration->saveUserEvaluation($this->postData['data'], $user);
        }

        $status = $evaluation->result === '-1' ?  'invalid' : 'approved';
        if ($registration->evaluationUserChangeStatus($user, $registration, $status)) {
            $this->json($evaluation);
        }
    }

    function PATCH_valuersExceptionsList(){
        $registration = $this->getRequestedEntity();

        $exclude = (array) @$this->data['valuersExcludeList'];
        $include = (array) @$this->data['valuersIncludeList'];

        $registration->checkPermission('modifyValuers');
        
        $registration->setValuersExcludeList($exclude);
        $registration->setValuersIncludeList($include);
        $app = App::i();
        $app->disableAccessControl();
        $this->_finishRequest($registration);
        $app->enableAccessControl();
    
    }

    function POST_deleteEvaluationAndRemoveValuer() {
        $app = App::i();
        $registration = $this->getRequestedEntity();
        if(!$registration) {
            $this->errorJson(['message' => [i::__('Inscrição não encontrada.')]], 400);
            return;
        }

        $registration->checkPermission('modifyValuers');

        $valuer_user_id = (int) ($this->data['valuerUserId'] ?? 0);
        $valuer_committee = (string) ($this->data['committee'] ?? '');
        $evaluation_id = (int) ($this->data['evaluationId'] ?? 0);

        if ($valuer_user_id <= 0) {
            $this->errorJson(['valuerUserId' => i::__('O id do avaliador é obrigatório.')], 400);
            return;
        }

        $exclude = array_map('intval', (array) $registration->valuersExcludeList);
        $include = array_map('intval', (array) $registration->valuersIncludeList);

        if (!in_array($valuer_user_id, $exclude, true)) {
            $exclude[] = $valuer_user_id;
        }

        $include = array_values(array_filter($include, fn($id) => (int) $id !== $valuer_user_id));
        $exclude = array_values(array_unique($exclude));

        $registration->setValuersIncludeList($include);
        $registration->setValuersExcludeList($exclude);

        $valuer_key = (string) $valuer_user_id;
        $conn = $app->em->getConnection();
        $conn->executeQuery(
            "UPDATE registration
                SET valuers = CASE
                    WHEN COALESCE(valuers->>:valuer_key, '') = :valuer_committee THEN valuers - :valuer_key
                    ELSE valuers
                END
              WHERE id = :registration_id",
            [
                'valuer_key' => $valuer_key,
                'valuer_committee' => $valuer_committee,
                'registration_id' => $registration->id,
            ]
        );

        $evaluation = null;
        if ($evaluation_id > 0) {
            $evaluation = $app->repo('RegistrationEvaluation')->find($evaluation_id);
        }

        if (
            !$evaluation &&
            $valuer_committee !== ''
        ) {
            $evaluation = $app->repo('RegistrationEvaluation')->findOneBy([
                'registration' => $registration->id,
                'user' => $valuer_user_id,
                'committee' => $valuer_committee,
            ]);
        }

        if (!$evaluation) {
            $evaluation = $app->repo('RegistrationEvaluation')->findOneBy([
                'registration' => $registration->id,
                'user' => $valuer_user_id,
            ]);
        }

        if ($evaluation instanceof RegistrationEvaluation) {
            $evaluation->checkPermission('remove');
            $evaluation->delete(true);
        } else {
            $app->em->flush();
        }

        $this->json(['success' => true]);
    }

    /**
     * Filter errors, returning only those matching the current step
     */
    private function stepErrors(array $errors, int $step_id, EntityRegistration $entity) {
        $fields = $entity->opportunity->getRegistrationFieldConfigurations();
        $files = $entity->opportunity->getRegistrationFileConfigurations();

        foreach ($errors as $field_name => $message) {
            if (str_starts_with($field_name, 'field_')) {
                $field_id = intval(substr($field_name, 6));
                
                foreach ($fields as $field) {
                    if ($field->id === $field_id && $field->step->id !== $step_id) {
                        unset($errors[$field_name]);
                    }
                }
            }

            if (str_starts_with($field_name, 'file_')) {
                $field_id = intval(substr($field_name, 5));

                foreach ($files as $file) {
                    if ($file->id === $field_id && $file->step->id !== $step_id) {
                        unset($errors[$field_name]);
                    } 
                }
            }
        }

        return $errors;
    }

    function POST_validateEntity() {
        $entity = $this->requestedEntity;

        if (!$entity) {
            App::i()->pass();
        }

        $entity->checkPermission('validate');
        
        foreach ($this->postData as $field => $value) {
            $entity->$field = $value;
        }

        $errors = $entity->getValidationErrors();
        if ($step_id = $this->data['step'] ?? null) {
            $errors = $this->stepErrors($errors, $step_id, $entity);
        }
        
        if (!empty($errors)) {
            $this->errorJson($errors);
        } else {
            $this->json(true);
        }
    }

    function POST_validateProperties() {
        $entity = $this->requestedEntity;

        if (!$entity) {
            App::i()->pass();
        }

        $entity->checkPermission('validate');
        
        foreach ($this->postData as $field => $value) {
            App::i()->log->debug("$field $value");
            $entity->$field = $value;
        }

        if ($_errors = $entity->getValidationErrors()) {
            $errors = [];
            foreach($this->postData as $field => $value){
                if(key_exists($field, $_errors)){
                    $errors[$field] = $_errors[$field];
                }
            }

            if($errors){
                $this->errorJson($errors);
            }
        } 
        
        $this->json(true);
    }

    function GET_evaluation() {
        $this->requireAuthentication();

        $app = App::i();

        $entity = $app->repo('Registration')->find($this->data['id']);

        if (!$entity) {
            $app->pass();
        }
        
        $entity->checkPermission('viewUserEvaluation');

        $valuer_user = $app->repo('User')->find($this->data['user'] ?? -1) ?: $app->user;

        $this->render('evaluation', ['entity' => $entity, 'valuer_user' => $valuer_user]);
    }

    function POST_sendEditableFields() {
        $this->requireAuthentication();
        $entity = $this->requestedEntity;
        
        $entity->sendEditableFields();

        $this->json(true);
    
    }

    function POST_reopenEditableFields() {
        $this->requireAuthentication();
        $entity = $this->requestedEntity;
        
        $entity->reopenEditableFields();

        $this->json(true);
    }

    /**
     * Troca o agente vinculado à inscrição (e à família de fases com o mesmo number).
     * Visível/acionável apenas por saasSuperAdmin (issue #126).
     *
     * @api POST changeLinkedAgent
     */
    function POST_changeLinkedAgent() {
        $this->requireAuthentication();

        $app = App::i();
        $entity = $this->requestedEntity;

        if (!$entity) {
            $app->pass();
        }

        $owner_id = abs((int) ($this->data['ownerId'] ?? $this->postData['ownerId'] ?? 0));

        if (!$owner_id) {
            $this->errorJson(i::__('O id do agente destino é obrigatório.'));
        }

        $new_owner = $app->repo('Agent')->find($owner_id);

        if (!$new_owner) {
            $this->errorJson(sprintf(i::__('O agente com id %s não foi encontrado.'), $owner_id));
        }

        try {
            $updated = $entity->changeLinkedAgent($new_owner);
        } catch (\InvalidArgumentException $e) {
            $this->errorJson($e->getMessage());
        }

        $this->json([
            'registration' => $entity->refreshed()->jsonSerialize(),
            'updatedIds' => array_map(fn($reg) => $reg->id, $updated),
        ]);
    }

    function GET_createZipFiles() {
        $app = App::i();
        $this->requireAuthentication();

        $entity = $this->requestedEntity;
        
        if (!$entity) {
            $app->pass(); 
        }
        
        $entity->checkPermission('view');

        $firstPhase = $entity->opportunity->firstPhase ?: $entity->opportunity;
        $phases = array_filter($firstPhase->allPhases ?: [$firstPhase], fn($phase) => $phase->isDataCollection);
        $registrations = [$entity->id => $entity];

        if ($phases) {
            foreach ($this->repository->findBy(['number' => $entity->number, 'opportunity' => $phases]) as $registration) {
                $registrations[$registration->id] = $registration;
            }
        }

        $files = [];
        foreach ($registrations as $registration) {
            if (!$registration->canUser('view')) {
                continue;
            }

            $phase = $registration->opportunity;
            $directory = $phase->id . '-' . $this->sanitizeFilename($phase->name);
            foreach ($registration->files as $group) {
                foreach (is_array($group) ? $group : [$group] as $file) {
                    $path = $file->path;
                    if (is_file($path)) {
                        $files[$directory . '/' . basename($path)] = $path;
                    }
                }
            }
        }

        if (!$files) {
            $this->json([
                'success' => false,
                'message' => \MapasCulturais\i::__('Não existem arquivos a serem baixados.')
            ], 400);
            return;
        }

        $fileName = preg_replace('/[^a-zA-Z0-9_\-.]/', '_', $entity->number . '-' . uniqid()) . '.zip';
        $tmpZipPath = sys_get_temp_dir() . '/' . uniqid('zip_') . '.zip';

        $zip = new \ZipArchive();
        if ($zip->open($tmpZipPath, \ZipArchive::CREATE) !== true) {
            error_log("Erro ao abrir ZIP para entidade {$entity->id}");
            $this->json([
                'success' => false,
                'message' => \MapasCulturais\i::__('Houve um problema ao preparar o arquivo. Fale com o administrador.')
            ], 500);
            return;
        }

        foreach ($files as $name => $path) {
            $zip->addFile($path, $name);
        }

        $zip->close();

        if (!file_exists($tmpZipPath)) {
            error_log("ZIP não encontrado após criação (entidade {$entity->id})");
            $this->json([
                'success' => false,
                'message' => \MapasCulturais\i::__('Não foi possível gerar o arquivo. Tente novamente.')
            ], 500);
            return;
        }

        // Cabeçalhos para forçar download
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . basename($fileName) . '"');
        header('Content-Length: ' . filesize($tmpZipPath));
        header('Pragma: public');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Expires: 0');

        // Envia e remove o arquivo
        readfile($tmpZipPath);
        unlink($tmpZipPath);
        exit;
    }

    function GET_exportPDF() {
        $app = App::i();
        $this->requireAuthentication();
        
        $entity = $this->requestedEntity;
        
        if (!$entity) {
            $app->pass(); 
        }
        
        $entity->checkPermission('view');
        
        try {
            $historyItems = $this->getPDFHistoryItems($entity);

            // 1. Renderizar HTML da ficha usando template
            $html = $app->view->partialRender(
                __template: 'registration/pdf', 
                __data: [
                    'registration' => $entity,
                    'historyItems' => $historyItems,
                ],
                _is_part: false
            );
            
            // 2. Converter HTML → PDF principal
            $mainPdf = $this->generatePDFFromHTML($html, $entity);
            
            // 3. Coletar anexos PDF
            $attachments = $this->collectPDFAttachments($entity);
            
            // 4. Mesclar PDFs
            $finalPdf = $this->mergePDFs($mainPdf, $attachments);
            
            // 5. Retornar para download
            $filename = $this->sanitizeFilename($entity->number) . '.pdf';
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($finalPdf));
            header('Pragma: public');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
            header('Expires: 0');
            
            echo $finalPdf;
            exit;
            
        } catch (\Exception $e) {
            error_log("Erro ao gerar PDF da inscrição {$entity->id}: " . $e->getMessage());
            $this->json([
                'success' => false,
                'message' => \MapasCulturais\i::__('Erro ao gerar PDF. Tente novamente.')
            ], 500);
        }
    }

    /**
    * Gera PDF a partir de HTML
    * 
    * Utiliza DomPDF para converter HTML em PDF.
    * 
    * @param string $html Conteúdo HTML
    * @param \MapasCulturais\Entities\Registration $registration Inscrição
    * @return string Conteúdo do PDF gerado
    */
    private function generatePDFFromHTML($html, $registration) {
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', true);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');
        
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        
        return $dompdf->output();
    }

    /**
    * Coleta anexos PDF de uma inscrição
    * 
    * Percorre os arquivos da inscrição e coleta os que são PDF.
    * 
    * @param \MapasCulturais\Entities\Registration $registration Inscrição
    * @return array Array com caminhos dos arquivos PDF
    */
    private function getPDFRegistrationPhases($registration) {
        $phases = [];
        foreach ($this->getPDFHistoryItems($registration) as $item) {
            if ($item['type'] !== 'data_collection') {
                continue;
            }

            $phaseRegistration = $item['registration'] ?? null;
            if ($phaseRegistration) {
                $phases[] = $phaseRegistration;
            }
        }

        return $phases ?: [$registration];
    }

    private function getPDFRegistrationsByOpportunity(EntityRegistration $registration): array {
        $registrations = App::i()->repo('Registration')->findBy(['number' => $registration->number]);
        $result = [];

        foreach ($registrations as $phaseRegistration) {
            $result[(int) $phaseRegistration->opportunity->id] = $phaseRegistration;
        }

        return $result;
    }

    private function getPDFHistoryItems(EntityRegistration $registration): array {
        $items = [];
        $registrationsByOpportunity = $this->getPDFRegistrationsByOpportunity($registration);
        $currentOpportunity = $registration->opportunity->firstPhase ?? $registration->opportunity;

        while ($currentOpportunity) {
            $phaseRegistration = $registrationsByOpportunity[(int) $currentOpportunity->id] ?? null;

            if ($currentOpportunity->isDataCollection && $phaseRegistration) {
                $items[] = [
                    'type' => 'data_collection',
                    'title' => $currentOpportunity->isFirstPhase ? i::__('Inscrição') : $currentOpportunity->name,
                    'opportunity' => $currentOpportunity,
                    'registration' => $phaseRegistration,
                ];
            }

            if ($currentOpportunity->evaluationMethodConfiguration && $phaseRegistration) {
                $items[] = $this->getPDFEvaluationHistoryItem($phaseRegistration);
            }

            $currentOpportunity = $currentOpportunity->nextPhase;
        }

        return $items;
    }

    private function getPDFEvaluationHistoryItem(EntityRegistration $registration): array {
        $app = App::i();
        // Re-hidrata a inscrição da fase: o findBy(number) pode devolver
        // instância detached sem o mesmo grafo da avaliação enviada no teste/fluxo.
        $registration = $app->repo('Registration')->find($registration->id) ?: $registration;
        $opportunity = $registration->opportunity;
        $evaluationConfiguration = $opportunity->evaluationMethodConfiguration;
        $evaluationMethod = $evaluationConfiguration->getEvaluationMethod();
        $canDisplayResults = $this->canDisplayPDFEvaluationResults($registration);
        $canDisplayDetails = $this->canDisplayPDFEvaluationDetails($registration);
        $evaluations = [];

        if ($canDisplayDetails) {
            foreach ($registration->sentEvaluations as $evaluation) {
                $detail = $evaluationMethod->getEvaluationDetails($evaluation);

                if ($evaluationConfiguration->publishValuerNames) {
                    $detail['valuer'] = $evaluation->user->profile->simplify('id,name,singleUrl');
                }

                $evaluations[] = [
                    'detail' => $detail,
                    'statusLabel' => $evaluation->getStatusString(),
                    'resultLabel' => $evaluationMethod->evaluationToString($evaluation),
                    'valuerName' => $detail['valuer']->name ?? null,
                    'evaluation' => $evaluation,
                ];
            }
        }

        return [
            'type' => 'evaluation',
            'title' => $evaluationConfiguration->name,
            'opportunity' => $opportunity,
            'registration' => $registration,
            'evaluationMethodConfiguration' => $evaluationConfiguration,
            'evaluationMethodSlug' => $evaluationConfiguration->getDefinition()->slug,
            'statusLabel' => $this->getPDFRegistrationStatusLabel($registration),
            'statusClass' => $this->getPDFRegistrationStatusClass($registration),
            'showResults' => $canDisplayResults,
            'showDetails' => $canDisplayDetails,
            'consolidatedResult' => $canDisplayResults ? $registration->consolidatedResult : null,
            'consolidatedResultLabel' => $canDisplayResults ? $evaluationMethod->valueToString($registration->consolidatedResult) : null,
            'consolidatedDetails' => $canDisplayDetails ? $evaluationMethod->getConsolidatedDetails($registration) : [],
            'evaluations' => $evaluations,
        ];
    }

    private function canDisplayPDFEvaluationResults(EntityRegistration $registration): bool {
        $app = App::i();
        $opportunity = $registration->opportunity;
        $user = $app->user;

        if ($user && ($registration->canUser('evaluate', $user) || $opportunity->canUser('@control', $user))) {
            return true;
        }

        return (bool) ($opportunity->publishedRegistrations || $opportunity->allow_proponent_response);
    }

    private function canDisplayPDFEvaluationDetails(EntityRegistration $registration): bool {
        $app = App::i();
        $opportunity = $registration->opportunity;
        $evaluationConfiguration = $opportunity->evaluationMethodConfiguration;
        $user = $app->user;

        if (!$evaluationConfiguration) {
            return false;
        }

        if ($user && ($registration->canUser('evaluate', $user) || $opportunity->canUser('@control', $user))) {
            return true;
        }

        return $this->canDisplayPDFEvaluationResults($registration) &&
            (bool) ($evaluationConfiguration->publishEvaluationDetails || $opportunity->allow_proponent_response);
    }

    private function getPDFRegistrationStatusLabel(EntityRegistration $registration): string {
        if ($registration->status == 0) {
            return i::__('Não enviada');
        }

        if ($registration->status == 1) {
            return i::__('Enviada');
        }

        return $registration->opportunity->statusLabels[$registration->status] ?? (string) $registration->status;
    }

    private function getPDFRegistrationStatusClass(EntityRegistration $registration): string {
        return match ((int) $registration->status) {
            10, 1 => 'success',
            2, 0, 3 => 'danger',
            8 => 'warning',
            default => 'neutral',
        };
    }

    private function collectPDFAttachments($registration) {
        $pdfs = [];

        foreach ($this->getPDFRegistrationPhases($registration) as $phaseRegistration) {
            foreach ($phaseRegistration->files as $group => $files) {
                if (!is_array($files)) {
                    $files = [$files];
                }

                foreach ($files as $file) {
                    if ($file->mimeType === 'application/pdf' && file_exists($file->path)) {
                        $pdfs[] = $file->path;
                    }
                }
            }
        }

        return array_values(array_unique($pdfs));
    }

    /**
    * Mescla múltiplos PDFs em um único PDF
    * 
    * Utiliza FPDI para mesclar o PDF principal com os anexos.
    * 
    * @param string $mainPdfContent Conteúdo do PDF principal
    * @param array $attachmentPaths Caminhos dos PDFs anexos
    * @return string Conteúdo do PDF mesclado
    */
    private function mergePDFs($mainPdfContent, $attachmentPaths) {
        $pdf = new \setasign\Fpdi\Fpdi();
        
        // 1. Adicionar PDF principal
        $tmpMain = tempnam(sys_get_temp_dir(), 'main_');
        file_put_contents($tmpMain, $mainPdfContent);
        
        try {
            $pageCount = $pdf->setSourceFile($tmpMain);
            for ($i = 1; $i <= $pageCount; $i++) {
                $tplId = $pdf->importPage($i);
                $size = $pdf->getTemplateSize($tplId);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tplId);
            }
        } catch (\Exception $e) {
            error_log("Erro ao adicionar PDF principal: " . $e->getMessage());
        }
        
        unlink($tmpMain);
        
        // 2. Adicionar anexos
        foreach ($attachmentPaths as $path) {
            if (file_exists($path)) {
                try {
                    $pageCount = $pdf->setSourceFile($path);
                    for ($i = 1; $i <= $pageCount; $i++) {
                        $tplId = $pdf->importPage($i);
                        $size = $pdf->getTemplateSize($tplId);
                        $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                        $pdf->useTemplate($tplId);
                    }
                } catch (\Exception $e) {
                    error_log("Erro ao adicionar anexo {$path}: " . $e->getMessage());
                }
            }
        }
        
        return $pdf->Output('S'); // Retorna como string
    }

    /**
    * Sanitiza nome de arquivo
    * 
    * Remove caracteres inválidos de nomes de arquivo.
    * 
    * @param string $str String original
    * @return string String sanitizada
    */
    private function sanitizeFilename($str) {
        return preg_replace('/[^a-zA-Z0-9_\-]/', '_', $str);
    }

}
