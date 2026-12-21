<?php

namespace EvaluationMethodTechnical;

use MapasCulturais\i;
use MapasCulturais\API;
use MapasCulturais\App;
use MapasCulturais\ApiQuery;
use MapasCulturais\Entities;
use MapasCulturais\Controller;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Exceptions\PermissionDenied;
use MapasCulturais\Entities\EvaluationMethodConfiguration;
use MapasCulturais\Controllers\Opportunity as ControllersOpportunity;

class Module extends \MapasCulturais\EvaluationMethod
{
    private array $pendingPointRewardRecalculation = [];

    protected function _export(EvaluationMethodConfiguration $evaluation_method_configuration): array 
    {
        $result = [
            'sections' => $evaluation_method_configuration->sections,
            'criteria' => $evaluation_method_configuration->criteria,
            'scoreMode' => $evaluation_method_configuration->scoreMode ?: 'typed',
            'pointReward' => $evaluation_method_configuration->pointReward,
            'isActivePointReward' => $evaluation_method_configuration->isActivePointReward,
            'pointRewardRoof' => $evaluation_method_configuration->pointRewardRoof,
            'quota' => $evaluation_method_configuration->quota,
            'enableViability' => $evaluation_method_configuration->enableViability,
            'geoQuotaConfiguration' => $evaluation_method_configuration->geoQuotaConfiguration,
            'tiebreakerCriteriaConfiguration' => $evaluation_method_configuration->tiebreakerCriteriaConfiguration,
            'quotaConfiguration' => $evaluation_method_configuration->quotaConfiguration,
            'cutoffScore' => $evaluation_method_configuration->cutoffScore,
            
            'enableQuotasQuestion' => $evaluation_method_configuration->opportunity->firstPhase->enableQuotasQuestion,
            'considerQuotasInGeneralList' => $evaluation_method_configuration->opportunity->firstPhase->considerQuotasInGeneralList,
        ];
        
        return $result;
    }

    protected function _import(EvaluationMethodConfiguration $evaluation_method_configuration, array $data) 
    { 
        $evaluation_method_configuration->sections = $data['sections'];
        $evaluation_method_configuration->criteria = $data['criteria'];
        $evaluation_method_configuration->scoreMode = $data['scoreMode'] ?? 'typed';
        $evaluation_method_configuration->pointReward = $data['pointReward'];
        $evaluation_method_configuration->isActivePointReward = $data['isActivePointReward'];
        $evaluation_method_configuration->pointRewardRoof = $data['pointRewardRoof'];
        $evaluation_method_configuration->quota = $data['quota'];
        $evaluation_method_configuration->enableViability = $data['enableViability'];
        $evaluation_method_configuration->geoQuotaConfiguration = $data['geoQuotaConfiguration'];
        $evaluation_method_configuration->tiebreakerCriteriaConfiguration = $data['tiebreakerCriteriaConfiguration'];
        $evaluation_method_configuration->quotaConfiguration = $data['quotaConfiguration'];
        $evaluation_method_configuration->cutoffScore = $data['cutoffScore'];

        $evaluation_method_configuration->opportunity->firstPhase->enableQuotasQuestion = $data['enableQuotasQuestion'];
        $evaluation_method_configuration->opportunity->firstPhase->considerQuotasInGeneralList = $data['considerQuotasInGeneralList'];
    }

    protected function _getDefaultStatuses(EvaluationMethodConfiguration $evaluation_method_configuration): array
    {
        return [
            Registration::STATUS_DRAFT => i::__('Rascunho'),
            Registration::STATUS_SENT => i::__('Pendente'),
            Registration::STATUS_INVALID => i::__('Inválida'),
            Registration::STATUS_NOTAPPROVED => i::__('Não selecionada'),
            Registration::STATUS_WAITLIST => i::__('Suplente'),
            Registration::STATUS_APPROVED => i::__('Selecionada')
        ];
    }
    
    protected static Module $instance;
    private $viability_status;

    public static $quotaData = null;

    function __construct(array $config = []) {
        self::$instance = $this;
        $config += ['step' => '0.1'];
        parent::__construct($config);
    }

    /**
     * Retorna a instância do módulo
     * @return Module
     */
    public static function i(): Module {
        return self::$instance;
    }

    public function getSlug() {
        return 'technical';
    }

    public function getName() {
        return i::__('Avaliação Técnica');
    }

    public function getDescription() {
        return i::__('Consiste em avaliação por critérios e cotas.');
    }

    public function filterEvaluationsSummary(array $data) {
        $items = array_filter(array_keys($data), function($item) {
            return is_numeric($item) ? $item : null;            
        });
        
        // encontra o maior valor do array
        $max_value = $items ? max($items) + 1 : null;
        
        // divide em 5 faixas
        $result = [];

        $non_numeric = [];
        foreach($data as $val => $sum) {
            if(!is_numeric($val)) {
                $non_numeric[$val] = $non_numeric[$val] ?? 0;
                $non_numeric[$val] += $sum;
            
            } else if($max_value) {
                for($i=0;$i<5;$i++){
                    $min = $i * $max_value / 5;
                    $max = ($i+1) * $max_value / 5;
                    if($val >= $min && $val < $max) {
                        $min = number_format($i * $max_value / 5,       1, ',', '.');
                        $max = number_format(($i+1) * $max_value / 5,   1, ',', '.');

                        $key = "{$min} - {$max}";
                        $result[$key] = $result[$key] ?? 0;
                        $result[$key] += $sum;
                    }
                }
            }
        }

        $result += $non_numeric;
        return $result;
    }

    public function cmpValues($value1, $value2){
        $value1 = (float) $value1;
        $value2 = (float) $value2;
        
        return parent::cmpValues($value1, $value2);
    }

    public function getStep(){
        return $this->_config['step'];
    }
    
    protected function _register() {
        $app = App::i();

        $this->registerEvaluationMethodConfigurationMetadata('scoreMode', [
            'label' => i::__('Modo de atribuição de notas'),
            'type' => 'string',
            'default_value' => 'typed',
        ]);
        
        $this->registerEvaluationMethodConfigurationMetadata('sections', [
            'label' => i::__('Seções'),
            'type' => 'json',
            'serialize' => function ($val){
                return json_encode($val);
            },
            'unserialize' => function($val){
                return json_decode((string) $val);
            }
        ]);

        $this->registerEvaluationMethodConfigurationMetadata('criteria', [
            'label' => i::__('Critérios'),
            'type' => 'json',
            'serialize' => function ($val){
                return json_encode($val);
            },
            'unserialize' => function($val){
                return json_decode((string) $val);
            }
        ]);
        
        $this->registerEvaluationMethodConfigurationMetadata('pointReward', [
            'label' => i::__('Bônus por pontuação'),
            'type' => 'json',
            'serialize' => function ($val){
                return (!empty($val)) ? json_encode($val) : "[]";
            },
            'unserialize' => function($val){
                return json_decode((string) $val);
            }
        ]);

        $this->registerRegistrationMetadata('appliedPointReward', [
            'label' => i::__('Bônus por pontuação aplicadas a inscrição'),
            'type' => 'json',
            'private' => true,
            'serialize' => function ($val){
                $val = (!empty($val)) ? $val : [
                    'raw'        => null,
                    'type'       => 'percentage',
                    'percentage' => null,
                    'fixed'      => 0,
                    'roof'       => 0,
                    'rules'      => [],
                ];
                return json_encode($val);
            },
            'unserialize' => function($val){
                return json_decode((string) $val);
            }
        ]);

        $this->registerEvaluationMethodConfigurationMetadata('isActivePointReward', [
            'label' => i::__('Controla se as induções por pontuação estão ou não ativadas'),
            'type' => 'boolean'
        ]);

        $this->registerEvaluationMethodConfigurationMetadata('pointRewardRoof', [
            'label' => i::__('Define o valor máximo das induções por pontuação'),
            'type' => 'string',
        ]);

        $this->registerEvaluationMethodConfigurationMetadata('quota', [
            'label' => i::__('Cotas'),
            'type' => 'json',
            'serialize' => function ($val){
                return json_encode($val);
            },
            'unserialize' => function($val){
                return json_decode((string) $val);
            }
        ]);

        $this->registerEvaluationMethodConfigurationMetadata('enableViability',[
            'label' => i::__('Exequibilidade da inscrição'),
            'description' => i::__('Ao habilitar esta configuração, os avaliadores deverão considerar a exequibilidade da inscrição. Se a maioria dos avaliadores considerarem a inabilitação por exequibilidade, a mesma será marcada com o status de inválida para o dono do edital, que ainda assim poderá mudar seu status para válida.'),
            'type' => 'radio',
            'options' => array(
                'true' => i::__('Habilitar'),
                'false' => i::__('Não habilitar'),
            ),
        ]);

        $this->registerEvaluationMethodConfigurationMetadata('geoQuotaConfiguration', [
            'label' => i::__('Configuração territorial'),
            'type' => 'json',
            'default' => json_encode(['distribution' => (object) [], 'geoDivision' => null])
        ]);

        $this->registerEvaluationMethodConfigurationMetadata('tiebreakerCriteriaConfiguration', [
            'label' => i::__('Definição dos critérios de desempate'),
            'type' => 'json',
        ]);

        $this->registerEvaluationMethodConfigurationMetadata('quotaConfiguration', [
            'label' => i::__('Configuração de cotas'),
            'type' => 'json',
            'serialize' => function ($val){
                return (!empty($val)) ? json_encode($val) : "[]";
            },
            'unserialize' => function($val){
                return json_decode((string) $val);
            }
        ]);

        $this->registerRegistrationMetadata('appliedForQuota', [
            'label' => i::__('A inscrição está concorrendo por cotas?'),
            'type' => 'boolean',
            'private' => false,
        ]);

        $this->registerEvaluationMethodConfigurationMetadata('cutoffScore', [
            'label' => i::__('Nota de corte'),
            'type' => 'float',
        ]);

        $this->registerOpportunityMetadata('enableQuotasQuestion', [
            'label' => "Vai concorrer às cotas",
            'type' => 'boolean',
            'private' => false,
            'field_type' => 'radio',
            'default' => '0',
            'options' => (object) array(
                '0' => \MapasCulturais\i::__('Desabilitado'),
                '1' => \MapasCulturais\i::__('Habilitado'),
            ),
        ]);

        $this->registerOpportunityMetadata('considerQuotasInGeneralList', [
            'label' => i::__('Considerar os cotistas dentro da listagem da ampla concorrência'),
            'description' => i::__('Ao habilitar esta configuração, os cotistas seráo considerados na listagem da ampla concorrência.'),
            'type' => 'boolean',
            'private' => false,
            'default' => true,
        ]);

        $app->registerJobType(new JobTypes\Spreadsheet('technical-spreadsheets'));
        $app->registerJobType(new JobTypes\RecalculateQuotaRanking(JobTypes\RecalculateQuotaRanking::SLUG));
    }

    function enqueueScriptsAndStyles() {
        $app = App::i();
        $app->view->enqueueStyle('app', 'technical-evaluation-method', 'css/technical-evaluation-method.css');
        $app->view->enqueueScript('app', 'technical-evaluation-form', 'js/ng.evaluationMethod.technical.js', ['entity.module.opportunity']);

        $app->view->localizeScript('technicalEvaluationMethod', [
            'sectionNameAlreadyExists' => i::__('Já existe uma seção com o mesmo nome'),
            'changesSaved' => i::__('Alteraçṍes salvas'),
            'invalidScoreOptions' => i::__('Informe notas permitidas válidas, sem repetições, separadas por vírgula. Use ponto para decimais.'),
            'deleteSectionConfirmation' => i::__('Deseja remover a seção? Esta ação não poderá ser desfeita e também removerá todas os critérios desta seção.'),
            'deleteCriterionConfirmation' => i::__('Deseja remover este critério de avaliação? Esta ação não poderá ser desfeita.'),
            'deleteAffirmativePolicy' => i::__('Deseja remover esta política afirmativa? Esta ação não poderá ser desfeita.')
        ]);
        $app->view->jsObject['angularAppDependencies'][] = 'ng.evaluationMethod.technical';
    }

    public function _init() {
        $app = App::i();

        $self = $this;

        $app->hook('entity(RegistrationEvaluation).save:before', function() use($self) {
            $self->assertFixedScoreEvaluation($this);
        });

        $app->hook('entity(EvaluationMethodConfiguration).jsonSerialize', function(&$result) {
            if ($this->definition?->slug === 'technical') {
                $result['hasStartedEvaluations'] = $this->hasStartedEvaluations();
            }
        });

        $app->hook('entity(EvaluationMethodConfiguration).get(hasStartedEvaluations)', function(&$value) {
            $value = $this->definition?->slug === 'technical' && $this->hasStartedEvaluations();
        });

        $app->hook('module(OpportunityPhases).evaluationPhaseData', function(&$properties) {
            $properties .= ',scoreMode,criteria,sections,hasStartedEvaluations';
        });

        $app->hook('entity(EvaluationMethodConfiguration).validations', function(&$validations) {
            if ($this->definition?->slug === 'technical') {
                $validations['name']['$this->evaluationMethod->validateScoreConfiguration($this)'] =
                    i::__('Informe notas permitidas válidas, sem repetições, separadas por vírgula. Use ponto para decimais.');
            }
        });

        $app->hook('entity(EvaluationMethodConfiguration).set(<<pointReward|pointRewardRoof|isActivePointReward>>)', function(&$value, string $metadata) use($app, $self) {
            /** @var EvaluationMethodConfiguration $this */
            if (!$this->definition || $this->definition->slug !== 'technical' || !$this->opportunity?->publishedRegistrations) {
                return;
            }

            if (!$self->pointRewardMetadataHasChanged($metadata, $this->$metadata, $value)) {
                return;
            }

            throw new PermissionDenied(
                $app->user,
                message: i::__('Não é possível alterar o bônus de pontuação após a publicação do resultado da fase.')
            );
        });

        // Remove seções sem critérios antes de salvar a configuração técnica
        $app->hook('entity(EvaluationMethodConfiguration).save:before', function() use($app) {
            /** @var EvaluationMethodConfiguration $this */
            if (!$this->definition || $this->definition->slug !== 'technical') {
                return;
            }

            $sections = is_array($this->sections) ? $this->sections : [];
            $criteria = is_array($this->criteria) ? $this->criteria : [];

            if (empty($sections)) {
                return;
            }

            $section_ids_with_criteria = [];
            foreach ($criteria as $cri) {
                if ($sid = ($cri->sid ?? null)) {
                    $section_ids_with_criteria[$sid] = true;
                }
            }

            $clean_sections = array_values(array_filter($sections, function ($section) use ($section_ids_with_criteria) {
                return isset($section->id) && isset($section_ids_with_criteria[$section->id]);
            }));

            if (count($clean_sections) !== count($sections)) {
                $app->disableAccessControl();
                $this->sections = $clean_sections;
                $app->enableAccessControl();
            }
        });

        $app->hook('entity(EvaluationMethodConfiguration).save:before', function() use($self) {
            /** @var EvaluationMethodConfiguration $this */
            if ($self->shouldReapplyPointRewardOnSave($this)) {
                $self->schedulePointRewardRecalculation($this);
            }
        });

        $app->hook('entity(EvaluationMethodConfiguration).save:finish', function() use($self) {
            /** @var EvaluationMethodConfiguration $this */
            $self->reapplyScheduledPointReward($this);
        });

        // Define o valor da coluna eligible
        $app->hook('entity(Registration).<<save|send>>:before', function() use($app){
            /** @var Registration $this */
            if($this->evaluationMethod && $this->evaluationMethod->slug == 'technical') {
                $this->eligible = $this->isEligibleForAffirmativePolicies();
            }
        });

        // Torna obrigatória a pergunta "Vai concorrer às cotas?" quando habilitada na oportunidade
        $app->hook('entity(Registration).sendValidationErrors', function(&$errorsResult) {
            /** @var Registration $this */
            if($this->opportunity->enableQuotasQuestion && is_null($this->appliedForQuota)) {
                $errorsResult['appliedForQuota'] = [i::__('Informe se vai concorrer às cotas.')];
            }
        });

        // Define o valor da coluna eligible da inscrição no momento do update
        $app->hook('entity(Registration).<<save|send>>:after', function() use($app){
            /** @var Registration $this */
            $app->disableAccessControl();

            if($next_phase = $this->nextPhase){
                $next_phase->eligible = $this->eligible;
                $next_phase->save(true);
            }
            $app->enableAccessControl();
        });

        // Devolve se a inscrição é elegível a participar das cotas
        $app->hook('Entities\\Registration::isEligibleForAffirmativePolicies', function() use($self) {
            /** 
             * @var Registration $this 
             * @var Module $self 
             **/
            $registration = $this;
            $em = $registration->evaluationMethodConfiguration;
            
            $registration->isFirstPhase;
            $opportunity_first_phase = $registration->opportunity->firstPhase;
            $_registration = $registration->isFirstPhase ? $this : $this->firstPhase;
            if($opportunity_first_phase->enableQuotasQuestion && !$_registration->appliedForQuota) {
                return false;
            }
            
            if(!$em) {
                return false;
            }

            if($quota_configurations = $em->quotaConfiguration) {
                if($rules = $quota_configurations->rules) {
                    foreach($rules as $rule) {
                        if($self->qualifiesForQuotaRule($rule, $registration)) {
                            return true;
                        }
                    }
                }
            }

            return false;
        });

        $app->hook('Entities\\Opportunity::isAffirmativePoliciesActive', function() use($self) {
            /** @var Opportunity $this */
        
            $result = false;
            $opportunity = $this;

            do{
                $em = $opportunity->evaluationMethodConfiguration;
                
                if($em && ($em->quotaConfiguration || $em->pointReward)) {
                    $result = true;
                }

                if($opportunity->isFirstPhase) {
                    $opportunity = null;
                } else {
                    $opportunity = $opportunity->previousPhase;
                }
                
            } while ($opportunity);

            return $result;
        });

        $app->hook('Entities\\Opportunity::hadTechnicalEvaluationPhase', function() use($self) {
            /** @var Opportunity $this */
        
            $result = false;
            $opportunity = $this;
            
            do{
                $em = $opportunity->getEvaluationMethod();
                
                if($em && $em->slug == 'technical') {
                    $result = true;
                }

                if($opportunity->isFirstPhase) {
                    $opportunity = null;
                } else {
                    $opportunity = $opportunity->previousPhase;
                }
                
            } while ($opportunity);

            return $result;
        });
        
        $app->hook('entity(Registration).consolidateResult', function(&$result) use ($self) {
            /** @var Registration $this */
            $app = App::i();

            $em = $this->evaluationMethod;
            if($em->slug === "technical") {
                $registration = $this;
                $connection = $app->em->getConnection();

                $app->disableAccessControl();

                $score = $self->applyPointReward((float) $this->consolidatedResult, $registration);
                $eligible = $this->isEligibleForAffirmativePolicies() ? 'true' : 'false';

                $previous_values = $connection->fetchAssociative('SELECT score, eligible FROM registration WHERE id = :id', ['id' => $registration->id]) ?: [];
                
                do {
                    $connection->executeQuery("UPDATE registration SET score = :score, eligible = '{$eligible}' WHERE id = :id", [
                        'score' => $score,
                        'id' => $registration->id
                    ]);
                }
                while ($registration = $registration->nextPhase);
               
                $app->enableAccessControl();

                // a classificação com cotas só precisa ser recalculada se a nota ou o indicador de cota mudou
                QuotaRankingHooks::onResultConsolidated(
                    $this,
                    $previous_values['score'] ?? null,
                    $previous_values['eligible'] ?? null,
                    $score,
                    $eligible === 'true'
                );
                
            }
           
        });

        $app->hook('ApiQuery(registration).params', function(&$params) use($app) {
            /** @var ApiQuery $this */

            if($params['__supplementaryPhaseQuery'] ?? false) {
                unset($params['__supplementaryPhaseQuery']);
                return;
            }

            if($params['__enableQuota'] ?? false) {
                Module::$quotaData = null;
                unset($params['__enableQuota']);
            } else {
                return;
            }

            $order = $params['@order'] ?? '';
            preg_match('#EQ\((\d+)\)#', $params['opportunity'] ?? '', $matches);
            $phase_id = $matches[1] ?? null;
            if(!$phase_id) {
                return;
            }
            $opportunity = $app->repo('Opportunity')->find($phase_id);
            $evaluation_method = $opportunity->evaluationMethodConfiguration;
            $quota = $evaluation_method && $evaluation_method->type->id == 'technical' ? 
                Quotas::instance($phase_id) : null;
            
            if($phase_id && $quota && is_null(Module::$quotaData)) {
                $order_by_quota = ($order === '@quota');
                $needs_quota_fields = Quotas::selectRequiresQuotaFields($params['@select'] ?? '');

                if (!$order_by_quota && !$needs_quota_fields) {
                    return;
                }

                Module::$quotaData = (object) [];

                Module::$quotaData->objectId = spl_object_id($this);
                Module::$quotaData->params = $params;
                Module::$quotaData->quota = $quota;
                Module::$quotaData->orderByQuota = $order_by_quota;
                Module::$quotaData->enrichFieldsOnly = !$order_by_quota;

                if (Module::$quotaData->enrichFieldsOnly) {
                    $select = $params['@select'] ?? '';
                    if ($select !== '*' && !preg_match('/\beligible\b/', $select)) {
                        $params['@select'] = $select === '' ? 'eligible' : "{$select},eligible";
                    }
                    return;
                }

                $quota_order = Module::$quotaData->quota->getRegistrationsOrderByScoreConsideringQuotas();

                $opportunity = $app->repo('Opportunity')->find($phase_id);
                $opportunity->registerRegistrationMetadata();
                
                if(Module::$quotaData->orderByQuota && $limit = (int) ($params['@limit'] ?? 0)) {
                    unset($params['@order']);

                    $ids = Module::$quotaData->quota->filterRegistrationIdsMatchingParams($params, $quota_order);

                    Module::$quotaData->foundIds = $ids;

                    $page = $params['@page'] ?? 1;
                    $offset = ($page - 1) * $limit;
                    $ids = array_slice($ids, $offset, $limit);
                    
                } else {
                    $ids = array_map(fn($reg) => $reg->id, $quota_order);
                    Module::$quotaData->foundIds = $ids;
                }

                if(Module::$quotaData->orderByQuota){
                    
                    $params['id'] = API::IN($ids);
                    unset(
                        $params['@page'],
                        $params['@limit']
                    );
                }

                Module::$quotaData->order = $quota_order;
                Module::$quotaData->ids = $ids;

            }
        });

        $app->hook('ApiQuery(registration).findResult', function(&$result) {
            /** @var ApiQuery $this */
            if((Module::$quotaData->objectId ?? false) == spl_object_id($this)) {
                if (Module::$quotaData->enrichFieldsOnly ?? false) {
                    $quota = Module::$quotaData->quota;
                    foreach ($result as &$registration) {
                        $reg = (object) $registration;
                        $quota->getRegistrationQuotas($reg);
                        $quota->getRegistrationRegion($reg);
                        $registration = array_merge($registration, $quota->registrationFields[$reg->id] ?? []);
                    }
                    unset($registration);
                    return;
                }

                $app = App::i();
                $_new_result = [];
                $quota_fields = Module::$quotaData->quota->registrationFields;
                foreach(Module::$quotaData->ids as $id) {
                    foreach($result as &$registration) {
                        if($registration['id'] == $id) {
                            $registration = array_merge($registration, $quota_fields[$id] ?? []);
                            $_new_result[] = $registration;
                        }
                    }
                }

                if(Module::$quotaData->orderByQuota) {
                    $result = $_new_result;
                }

                Module::$quotaData->result = $result;
            }
        });

        $app->hook('ApiQuery(registration).countResult', function(&$result) {
            if((Module::$quotaData->objectId ?? false) == spl_object_id($this)) {
                if (Module::$quotaData->enrichFieldsOnly ?? false) {
                    return;
                }
                $result = count(Module::$quotaData->foundIds);
            }
        });
        
        
        $app->hook('API.findRegistrations(opportunity).result', function() {
            /** @var Controller $this */
            $params = $this->data;
            
            if(Module::$quotaData && empty(Module::$quotaData->enrichFieldsOnly) && API::EQ($params['@opportunity'] ?? 0) ==  Module::$quotaData->params['opportunity']) {
                $params['opportunity'] = API::EQ($params['@opportunity']);

                $count_query = new ApiQuery(Registration::class, Module::$quotaData->params);
                $count = $count_query->count();
                
                $this->apiAddHeaderMetadata(Module::$quotaData->params, Module::$quotaData->result, $count);
            }
        });

        $app->hook('template(opportunity.registrations.registration-list-actions-entity-table):begin', function($entity){
            if($em = $entity->evaluationMethodConfiguration){
                if($em->getEvaluationMethod()->slug == "technical"){
                    $this->part('technical--apply-results');
                }
            }
        });

        $app->hook('POST(opportunity.applyTechnicalEvaluation)', function() use($self) {
            /** @var ControllersOpportunity $this */
            $this->requireAuthentication();

            set_time_limit(0);
            ini_set('max_execution_time', 0);
            ini_set('memory_limit', '-1');
    
            $app = App::i();

            $opp = $this->requestedEntity;
    
            $opp->checkPermission('@control');

            $type = $opp->evaluationMethodConfiguration->definition->slug;
    
            if($type != 'technical') {
                $this->errorJson(i::__('Somente para avaliações técnicas'), 400);
                die;
            }
            
            $statusIn = API::IN([1,3,8,10]);
            $query_params = [
                '@select' => 'id,score', 
                'opportunity' => "EQ({$opp->id})",
                '@order' => 'score DESC'
            ];

            $tab_selected = $this->data['tabSelected'] ?? null;
            $applies_single_status = in_array($tab_selected, ['score', 'registration'], true);

            if($applies_single_status) {
                if(!isset($this->data['setStatusTo'])) {
                    $this->errorJson(i::__('Por favor selecione um status para ser aplicado.'), 400);
                }
                
                if ($this->data['setStatusTo'] && (!is_numeric($this->data['setStatusTo']) || !in_array($this->data['setStatusTo'], [0,1,2,3,8,10]))) {
                    $this->errorJson(i::__('Os status válidos são 0, 1, 2, 3, 8 e 10'), 400);
                    die;
                }

                $new_status = intval($this->data['setStatusTo']);
            }

            // TAB POR PONTUAÇÃO
            if($tab_selected === 'score') {
                $statusNotEqual =  API::NOT_EQ($new_status);
                $min = $this->data['from'][0];
                $max = $this->data['from'][1];
                
                $query_params['status'] = "AND($statusNotEqual, $statusIn)";
                $query_params['score'] = "AND(GTE({$min}), LTE({$max}))";

                $query = new ApiQuery(Registration::class, $query_params);
                $registrations = $query->findIds();
            }

            // TAB POR INSCRIÇÃO
            if($tab_selected === 'registration') {
                $registrations = $self->findRegistrationIdsForResultApplication(
                    $opp,
                    $this->data['registrationNumbers'] ?? [],
                    $new_status
                );
            }

            if($applies_single_status) {
                $total = count($registrations);

                foreach($registrations as $i => $reg) {
                    $count = $i+1;
                    /** @var Registration $registration */
                    $registration = $app->repo('Registration')->find($reg);
                    $registration->skipSync = true;
                    $registration->__skipQueuingPCacheRecreation = true;

                    $app->log->debug("{$count}/{$total} Alterando status da inscrição {$registration->number} para {$new_status}");
                    switch ($new_status) {
                        case Registration::STATUS_DRAFT:
                            $registration->setStatusToDraft();
                        break;
                        case Registration::STATUS_INVALID:
                            $registration->setStatusToInvalid();
                        break;
                        case Registration::STATUS_NOTAPPROVED:
                            $registration->setStatusToNotApproved();
                        break;
                        case Registration::STATUS_WAITLIST:
                            $registration->setStatusToWaitlist();
                        break;
                        case Registration::STATUS_APPROVED:
                            $registration->setStatusToApproved();
                        break;
                        case Registration::STATUS_SENT:
                            $registration->setStatusToSent();
                        break;
                        default:
                            $registration->_setStatusTo($new_status);
                    }

                    $app->em->clear();
                }
            }

            // TAB POR CLASSIFICAÇÃO
            if($tab_selected === 'classification') {
                $early_registrations = $this->data['earlyRegistrations'];
                $wait_list = $this->data['waitList'];
                $invalidate_registrations = $this->data['invalidateRegistrations'];

                $cutoff_score = (float) $this->data['cutoffScore'];
                $quantity_vacancies = (int) $this->data['quantityVacancies'];
                $consider_quotas = $this->data['considerQuotas'];

                $query_params['status'] = $statusIn;
                
                // considerar cotas
                if($consider_quotas) {
                    $query_params['@order'] = '@quota';
                    $query_params['__enableQuota'] = true;
                }

                $query = new ApiQuery(Registration::class, $query_params);
                $registrations = $query->getFindResult();
                $total = count($registrations);
                
                // selecionar os primeiros
                if($early_registrations) {
                    for($i = 0; $i < $quantity_vacancies; $i++) {
                        $count = $i+1;
                        if($registrations[$i]['score'] >= $cutoff_score) {
                            $registration_id = $registrations[$i]['id'];
                            /** @var Registration $registration */
                            $registration = $app->repo('Registration')->find($registration_id);
                            $registration->skipSync = true;
                            $registration->__skipQueuingPCacheRecreation = true;

                            $app->log->debug("{$count}/{$total} Alterando status da inscrição {$registration->number} para SELECIONADO");
                            $registration->setStatusToApproved();
                            $app->em->clear();
                        }
                        
                    }
                }

                // marcar como suplente as inscrições com nota acima da nota de corte mas que não foram selecionados (posição inferior ao máximo de vagas)
                if($wait_list) {
                    for($i = $quantity_vacancies; $i < count($registrations); $i++) {
                        $count = $i+1;
                        if($registrations[$i]['score'] >= $cutoff_score) {
                            $registration_id = $registrations[$i]['id'];
                            /** @var Registration $registration */
                            $registration = $app->repo('Registration')->find($registration_id);
                            $registration->skipSync = true;
                            $registration->__skipQueuingPCacheRecreation = true;

                            $app->log->debug("{$count}/{$total} Alterando status da inscrição {$registration->number} para SUPLENTE");
                            $registration->setStatusToWaitlist();
                            $app->em->clear();
                        }  
                    }
                }

                // eliminar as inscrições com nota inferior a nota de corte
                if($invalidate_registrations) {
                    foreach($registrations as $i => $reg) {
                        $count = $i+1;
                        if($reg['score'] < $cutoff_score) {
                            /** @var Registration $registration */
                            $registration = $app->repo('Registration')->find($reg['id']);
                            $registration->skipSync = true;
                            $registration->__skipQueuingPCacheRecreation = true;

                            $app->log->debug("{$count}/{$total} Alterando status da inscrição {$registration->number} para NÃO SELECIONADO");
                            $registration->setStatusToNotApproved();
                            $app->em->clear();
                        }
                    }
                }
            }

            if($next_phase = $opp->nextPhase) {
                $next_phase->enqueueRegistrationSync();
            }

            $opp->enqueueToPCacheRecreation();

            $this->finish(sprintf(i::__("Avaliações aplicadas à %s inscrições"), count($registrations)), 200);
        });


         // Reconsolida a avaliação da inscrição caso em fases posteriores exista avaliação técnica com bônus por pontuação aplicadas
         $app->hook('entity(Registration).update:after', function() use ($app){
            /** @var \MapasCulturais\Entities\Registration $this */
            $phase = $this;
            
            do{
                if($em = $phase->getEvaluationMethod()){
                    if($em->getSlug() == "technical"){
                        $app->disableAccessControl();
                        $phase->consolidateResult();
                        $app->enableAccessControl();
                    }
                }
            }while($phase = $phase->nextPhase);
        });


        // Insere valores das bônus por pontuação aplicadas na planilha de inscritos
        $app->hook('opportunity.registrations.reportCSV', function(\MapasCulturais\Entities\Opportunity $opportunity, $registrations, &$header, &$body) use ($app){
            
            $isActivePointReward = $opportunity->evaluationMethodConfiguration ? filter_var($opportunity->evaluationMethodConfiguration->isActivePointReward, FILTER_VALIDATE_BOOL) : false;

            if($isActivePointReward){

                $header[] = 'POLITICAS-AFIRMATIVAS';
                            
                foreach($body as $i => $line){    
                    $reg = $app->repo("Registration")->findOneBy(['number' => $line[0], 'opportunity' => $opportunity]);

                    $policies = $reg->appliedPointReward;

                    if(!$policies || !$policies->rules){
                        continue;
                    }

                    $type = $policies->type ?? 'percentage';
                    $cell = "";
                    $cell .= i::__('Bônus por pontuação atribuídos') . "\n\n";

                    foreach ($policies->rules as $rule) {
                        $_value      = is_array($rule->value) ? implode(',', $rule->value) : $rule->value;
                        $bonusValue  = $rule->bonusValue ?? $rule->percentage ?? 0;
                        $unit        = $type === 'fixed' ? ' ponto(s)' : '%';
                        $cell .= "{$rule->field->title}: {$_value} (+{$bonusValue}{$unit})\n";
                        $cell .= "-------------------- \n";
                    }

                    $cell .= "\nAvaliação Técnica: {$policies->raw} \n";

                    if ($type === 'fixed') {
                        $fixed = $policies->fixed ?? 0;
                        $roof  = $policies->roof ?? 0;
                        $cell .= "valor somado ao resultado: +{$fixed} ponto(s)\n";
                        if ($roof > 0) {
                            $cell .= "Teto de bônus: {$roof} ponto(s)\n";
                        }
                    } else {
                        $percentage   = $policies->percentage ?? 0;
                        $roof         = $policies->roof ?? 0;
                        $valuePercent = ($policies->raw * $percentage) / 100;
                        $cell .= "valor somado ao resultado: {$valuePercent} (+{$percentage}%)\n";
                        if ($roof > 0) {
                            $cell .= "Teto de bônus: {$roof}%\n";
                        }
                    }

                    $cell .= "Resultado final: {$reg->consolidatedResult} \n";
                    $body[$i][] = $cell;
                }

            }

        });

        // passa os dados de configuração das bônus por pontuação para JS
        $app->hook('GET(opportunity.edit):before', function() use ($app, $self){
            $entity = $this->requestedEntity;
            if($entity->evaluationMethodConfiguration){
                $app->view->jsObject['pointsByInductionFieldsList'] = $self->getFieldsAllPhases($entity);
               
                $evaluationMethodConfiguration = $entity->evaluationMethodConfiguration;
    
                $app->view->jsObject['isActivePointReward'] = $evaluationMethodConfiguration->isActivePointReward;
                $app->view->jsObject['pointReward'] = $evaluationMethodConfiguration->pointReward;
                $app->view->jsObject['pointRewardRoof'] = $evaluationMethodConfiguration->pointRewardRoof;
            }
        });

        $app->hook('evaluationsReport(technical).sections', function(Entities\Opportunity $opportunity, &$sections){
            $i = 0;
            $get_next_color = function($last = false) use(&$i){
                $colors = [
                    '#FFAAAA',
                    '#BB8888',
                    '#FFAA66',
                    '#AAFF00',
                    '#AAFFAA'
                ];

                $result = $colors[$i];

                $i++;

                return $result;
            };

            $cfg = $opportunity->evaluationMethodConfiguration;

            $result = [
                'registration' => $sections['registration'],
                'committee' => $sections['committee'],
            ];
            foreach($cfg->sections as $sec){
                $section = (object) [
                    'label' => $sec->name,
                    'color' => $get_next_color(),
                    'columns' => []
                ];

                foreach($cfg->criteria as $crit){
                    if($crit->sid != $sec->id) {
                        continue;
                    }

                    $section->columns[] = (object) [
                        'label' => $crit->title . ' ' . sprintf(i::__('(peso: %s)'), $crit->weight),
                        'getValue' => function(Entities\RegistrationEvaluation $evaluation) use($crit) {
                            return isset($evaluation->evaluationData->{$crit->id}) ? $evaluation->evaluationData->{$crit->id} : '';
                        }
                    ];
                }

                $max = 0;
                foreach($cfg->criteria as $crit){
                    if($crit->sid != $sec->id) {
                        continue;
                    }

                    $max += $crit->max * $crit->weight;
                }

                $section->columns[] = (object) [
                    'label' => sprintf(i::__('Subtotal (max: %s)'),$max),
                    'getValue' => function(Entities\RegistrationEvaluation $evaluation) use($sec, $cfg) {
                        $result = 0;
                        foreach($cfg->criteria as $crit){
                            if($crit->sid != $sec->id) {
                                continue;
                            }

                            $val =  isset($evaluation->evaluationData->{$crit->id}) ? (float) $evaluation->evaluationData->{$crit->id} : 0;
                            $weight = (float) $crit->weight;
                            $result += $val * $weight;

                        }

                        return $result;
                    }
                ];

                $result[] = $section;
            }

            $result['evaluation'] = $sections['evaluation'];
//            $result['evaluation']->color = $get_next_color(true);


            // adiciona coluna do parecer técnico
            $result['evaluation']->columns[] = (object) [
                'label' => i::__('Parecer Técnico'),
                'getValue' => function(Entities\RegistrationEvaluation $evaluation) use($crit) {
                    return isset($evaluation->evaluationData->obs) ? $evaluation->evaluationData->obs : '';
                }
            ];

            $viability = [
                'label' => i::__('Esta proposta apresenta exequibilidade?'),
                'getValue' => function(Entities\RegistrationEvaluation $evaluation) {
                    return $this->viabilityLabel($evaluation);
                }
            ];

            $result['evaluation']->columns[] = (object) $viability;

            $sections = $result;

            $this->viability_status = [
                'valid' => i::__('Válido'),
                'invalid' => i::__('Inválido')
            ];
        });

        $app->hook('entity(Opportunity).propertiesMetadata', function(&$result) {
            $result['affirmativePoliciesEligibleFields'] = [
                'label' => i::__('Campos disponíveis para políticas afirmativas'),
                'type' => 'array',
                'isEntityRelation' => false,
                'isMetadata' => false,
                'private' => false,
                'required' => false
            ];
        });
        
        // Cria a affirmativePoliciesEligibleFields com os campos da fase atual e anterior
        $app->hook('entity(Opportunity).jsonSerialize', function(&$result) {
            /** @var Entities\Opportunity $this */
            if($this->evaluationMethodConfiguration && $this->evaluationMethodConfiguration->definition && $this->evaluationMethodConfiguration->definition->slug == 'technical') {
                $result['affirmativePoliciesEligibleFields'] = $this->getFields();
            }
        });

        // classificação com cotas gravada em segundo plano (posição + motivo) e espelhada nas fases seguintes.
        // Registrado por último de propósito: o gancho "antes de salvar" da inscrição precisa rodar depois
        // do que recalcula o indicador de cota (eligible), senão enxerga um valor temporário e marca à toa.
        QuotaRankingHooks::register();
    }

    public function normalizeScoreCriteria(EvaluationMethodConfiguration $configuration): void
    {
        if (ScoreOptions::mode($configuration->scoreMode) === 'typed') {
            return;
        }
        $criteria = $configuration->criteria ?: [];
        if (is_string($criteria)) {
            $criteria = json_decode($criteria);
            if (!is_array($criteria)) {
                throw new \InvalidArgumentException('A configuração dos critérios é inválida.');
            }
        }
        $configuration->criteria = ScoreOptions::normalizeCriteria(
            $configuration->scoreMode,
            (array) $criteria
        );
    }

    public function validateScoreConfiguration(EvaluationMethodConfiguration $configuration): bool
    {
        try {
            $this->normalizeScoreCriteria($configuration);
            return true;
        } catch (\InvalidArgumentException $e) {
            return false;
        }
    }

    /** Verifica a configuração persistida, pois os metadados já podem ter sido alterados na requisição. */
    protected function persistedScoreConfiguration(EvaluationMethodConfiguration $configuration): array
    {
        $values = App::i()->em->getConnection()->fetchAllKeyValue(
            "SELECT key, value FROM evaluationmethodconfiguration_meta WHERE object_id = :id AND key IN ('scoreMode', 'criteria')",
            ['id' => $configuration->id]
        );
        return [$values['scoreMode'] ?? 'typed', json_decode($values['criteria'] ?? '[]') ?: []];
    }

    public function prepareScoreConfiguration(EvaluationMethodConfiguration $configuration): void
    {
        $this->normalizeScoreCriteria($configuration);
        if ($configuration->isNew() || !$configuration->hasStartedEvaluations()) {
            return;
        }
        [$old_mode, $old_criteria] = $this->persistedScoreConfiguration($configuration);
        if (ScoreOptions::hasChanged($old_mode, $old_criteria, $configuration->scoreMode, (array) $configuration->criteria)) {
            throw new PermissionDenied(message: i::__('Não é possível alterar o modo ou as notas permitidas após o início das avaliações.'));
        }
    }

    public function getFixedScoreValidationErrors(EvaluationMethodConfiguration $configuration, array $data, bool $require_all = true): array
    {
        if ($configuration->scoreMode !== 'fixed') {
            return [];
        }
        $errors = [];
        try {
            $criteria = ScoreOptions::normalizeCriteria('fixed', (array) $configuration->criteria);
            foreach ($criteria as $criterion) {
                $value = $data[$criterion->id] ?? null;
                if (!$require_all && ($value === null || $value === '')) {
                    continue;
                }
                if (!ScoreOptions::contains($criterion->scoreOptions, $value)) {
                    $errors[] = sprintf(i::__('Selecione uma nota permitida para o critério "%s".'), $criterion->title);
                }
            }
        } catch (\InvalidArgumentException $e) {
            $errors[] = i::__('A configuração das notas permitidas é inválida.');
        }
        return $errors;
    }

    /** Valida também autosaves/rascunhos, sem exigir critérios ainda não respondidos. */
    public function assertFixedScoreEvaluation(Entities\RegistrationEvaluation $evaluation): void
    {
        $configuration = $evaluation->getEvaluationMethodConfiguration();
        if (!$configuration || $configuration->evaluationMethod?->getSlug() !== 'technical' || $configuration->scoreMode !== 'fixed') {
            return;
        }
        $data = (array) $evaluation->evaluationData;
        $errors = $this->getFixedScoreValidationErrors($configuration, $data, $evaluation->status > 0);
        if ($errors) {
            throw new \MapasCulturais\Exceptions\BadRequest(implode("\n", $errors));
        }
        foreach ($configuration->criteria as $criterion) {
            if (isset($data[$criterion->id]) && $data[$criterion->id] !== '') {
                $data[$criterion->id] = (float) $data[$criterion->id];
            }
        }
        $evaluation->setEvaluationData($data);
    }

    function getValidationErrors(Entities\EvaluationMethodConfiguration $evaluation_method_configuration, array $data){
        $errors = $this->getFixedScoreValidationErrors($evaluation_method_configuration, $data);
        $empty = false;

        if ($evaluation_method_configuration->enableViability === "true" && !array_key_exists('viability',$data)) {
            $empty = true;
            $errors[] = i::__('Informe sobre a exequibilidade orçamentária desta inscrição!');
        }

        foreach($data as $key => $val){
            if ($key === 'viability' && empty($val)) {
                $empty = true;
            } else if($key === 'obs' && !trim($val)) {
                $empty = true;
            } else if($key !== 'obs' && $key !== 'viability' && !is_numeric($val)){
                $empty = true;
            }
        }

        if($empty){
            $errors[] = i::__('Todos os campos devem ser preenchidos');
        }

        if(!$errors){
            foreach($evaluation_method_configuration->criteria as $c){
                if(isset($data[$c->id])){
                    $val = (float) $data[$c->id];
                    if($val > (float) $c->max){
                        $errors[] = sprintf(i::__('O valor do campo "%s" é maior que o valor máximo permitido'), $c->title);
                        break;
                    } else if($val < (float) $c->min) {
                        $errors[] = sprintf(i::__('O valor do campo "%s" é menor que o valor mínimo permitido'), $c->title);
                        break;
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * Retorna se método de avaliação deve ou não auto aplicar os resultados
     *
     * @return boolean
     */
    function useAutoApplication(): bool
    {
        return false;
    }

    public function _getConsolidatedResult(\MapasCulturais\Entities\Registration $registration, array $evaluations) {
        if(empty($evaluations)){
            return 0;
        }

        $committee = $registration->opportunity->getEvaluationCommittee();
        $users = [];
        foreach ($committee as $item) {
            $users[] = $item->agent->user->id;
        }

        $result = 0;
        foreach ($evaluations as $eval){
            $result += $this->getEvaluationResult($eval);
        }

        $num = count($evaluations);
        if($num){
            return number_format($result / $num, 2);
        } else {
            return null;
        }
    }

    /**
     * Retorna o resultado consolidado aplicado
     *
     * @param Entities\Registration $registration
     * @return string|int
     */
    public function _getConsolidatedAutoApplicationResult(Entities\Registration $registration): string|int
    {
        return $registration->consolidatedResult;
    }

    /**
     * Normaliza a configuração de pointReward para o formato canônico:
     * objeto com 'type' (percentage|fixed) e 'rules' (array de regras com bonusValue).
     *
     * Aceita:
     * - array legado de regras com fieldPercent → type=percentage
     * - objeto sem type → type=percentage
     * - objeto com type válido → preservado
     * - null/vazio → type=percentage, rules=[]
     */
    public function normalizePointRewardConfig(mixed $config): object
    {
        $default = (object) ['type' => 'percentage', 'rules' => []];

        if (empty($config)) {
            return $default;
        }

        // Formato legado: array de regras
        if (is_array($config)) {
            $default->rules = array_map(fn($rule) => $this->normalizePointRewardRule($rule), $config);
            return $default;
        }

        if (!is_object($config)) {
            return $default;
        }

        // Objeto: garante type e rules
        $type = $config->type ?? 'percentage';
        if (!in_array($type, ['percentage', 'fixed'], true)) {
            $type = 'percentage';
        }

        $rules = [];
        if (!empty($config->rules) && is_array($config->rules)) {
            $rules = array_map(fn($rule) => $this->normalizePointRewardRule($rule), $config->rules);
        }

        return (object) ['type' => $type, 'rules' => $rules];
    }

    private function normalizePointRewardRule(mixed $rule): object
    {
        if (!is_object($rule)) {
            $rule = (object) $rule;
        }

        // Deriva bonusValue de fieldPercent quando ausente (compatibilidade legada)
        if (!isset($rule->bonusValue) && isset($rule->fieldPercent)) {
            $rule->bonusValue = $rule->fieldPercent;
        }

        return $rule;
    }

    private function pointRewardMetadataHasChanged(string $metadata, mixed $current_value, mixed $new_value): bool
    {
        if ($metadata === 'isActivePointReward') {
            return (bool) $current_value !== (bool) $new_value;
        }

        if ($metadata === 'pointRewardRoof') {
            return (float) ($current_value ?: 0) !== (float) ($new_value ?: 0);
        }

        return $this->normalizeComparablePointRewardValue($current_value) !== $this->normalizeComparablePointRewardValue($new_value);
    }

    private function normalizeComparablePointRewardValue(mixed $value): string
    {
        if (is_object($value)) {
            $value = get_object_vars($value);
        }

        if (is_array($value)) {
            $value = $this->sortComparablePointRewardArray($value);
        }

        return (string) json_encode($value);
    }

    private function sortComparablePointRewardArray(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_object($item)) {
                $item = get_object_vars($item);
            }

            if (is_array($item)) {
                $value[$key] = $this->sortComparablePointRewardArray($item);
            }
        }

        if (array_keys($value) !== range(0, count($value) - 1)) {
            ksort($value);
        }

        return $value;
    }

    private function shouldReapplyPointRewardOnSave(EvaluationMethodConfiguration $evaluation_method_configuration): bool
    {
        if (!$evaluation_method_configuration->definition || $evaluation_method_configuration->definition->slug !== 'technical') {
            return false;
        }

        $changed_metadata = array_keys($evaluation_method_configuration->getChangedMetadata());
        $point_reward_metadata = ['pointReward', 'pointRewardRoof', 'isActivePointReward'];

        return !empty(array_intersect($point_reward_metadata, $changed_metadata));
    }

    private function schedulePointRewardRecalculation(EvaluationMethodConfiguration $evaluation_method_configuration): void
    {
        if ($evaluation_method_configuration->id) {
            $this->pendingPointRewardRecalculation[$evaluation_method_configuration->id] = true;
        }
    }

    private function reapplyScheduledPointReward(EvaluationMethodConfiguration $evaluation_method_configuration): void
    {
        if (!$evaluation_method_configuration->id || empty($this->pendingPointRewardRecalculation[$evaluation_method_configuration->id])) {
            return;
        }

        unset($this->pendingPointRewardRecalculation[$evaluation_method_configuration->id]);
        $this->reapplyPointRewardForEvaluatedRegistrations($evaluation_method_configuration);
    }

    public function reapplyPointRewardForEvaluatedRegistrations(EvaluationMethodConfiguration $evaluation_method_configuration): int
    {
        $app = App::i();

        if (!$evaluation_method_configuration->opportunity || !$evaluation_method_configuration->definition || $evaluation_method_configuration->definition->slug !== 'technical') {
            return 0;
        }

        $conn = $app->em->getConnection();
        $rows = $conn->fetchAllAssociative(
            "SELECT DISTINCT r.id
                FROM registration r
                INNER JOIN registration_evaluation e ON e.registration_id = r.id
                WHERE r.opportunity_id = :opportunity_id
                    AND e.status = :sent_status
                    AND r.consolidated_result IS NOT NULL
                    AND r.consolidated_result <> ''
                ORDER BY r.id",
            [
                'opportunity_id' => $evaluation_method_configuration->opportunity->id,
                'sent_status' => Entities\RegistrationEvaluation::STATUS_SENT,
            ]
        );

        $updated = 0;
        $app->disableAccessControl();

        try {
            foreach ($rows as $row) {
                $registration = $app->repo('Registration')->find($row['id']);
                if (!$registration) {
                    continue;
                }

                $registration->consolidateResult(true, $evaluation_method_configuration);
                $updated++;
            }
        } finally {
            $app->enableAccessControl();
        }

        return $updated;
    }

    private function clearAppliedPointReward(Registration $registration): void
    {
        $applied_point_reward = $registration->appliedPointReward;

        if (!$applied_point_reward || (($applied_point_reward->raw ?? null) === null && empty($applied_point_reward->rules ?? []))) {
            return;
        }

        $registration->appliedPointReward = null;
        $registration->save(true);
    }

    private function getPointRewardRuleMatch(object $rule, mixed $registration_value): array
    {
        $result = ['applied' => false, 'value' => null];

        if (isset($rule->eligibleValues)) {
            $eligible_values = is_object($rule->eligibleValues)
                ? get_object_vars($rule->eligibleValues)
                : (array) $rule->eligibleValues;

            if (!array_is_list($eligible_values)) {
                $eligible_values = array_keys($eligible_values);
            }

            $eligible_values = array_map(
                fn($value) => is_string($value) ? explode(':', $value, 2)[0] : $value,
                $eligible_values
            );

            $registration_values = is_array($registration_value) ? $registration_value : [$registration_value];
            $matched_values = array_values(array_intersect($registration_values, $eligible_values));

            if ($matched_values) {
                return ['applied' => true, 'value' => $matched_values[0]];
            }

            return $result;
        }

        if (isset($rule->value) && (is_object($rule->value) || is_array($rule->value))) {
            foreach ($rule->value as $key => $value) {
                if (is_array($registration_value)) {
                    if (in_array($key, $registration_value) && filter_var($value, FILTER_VALIDATE_BOOL)) {
                        $result = ['applied' => true, 'value' => $key];
                    }
                } elseif ($registration_value == $key && filter_var($value, FILTER_VALIDATE_BOOL)) {
                    $result = ['applied' => true, 'value' => $key];
                }
            }
        } elseif (isset($rule->value) && filter_var($registration_value, FILTER_VALIDATE_BOOL) == filter_var($rule->value, FILTER_VALIDATE_BOOL)) {
            $result = ['applied' => true, 'value' => $registration_value];
        }

        return $result;
    }

    public function applyPointReward($result, \MapasCulturais\Entities\Registration $registration)
    {
        $app = App::i();

        $reg = $registration;
        do {
            $reg->registerFieldsMetadata();
        } while ($reg = $reg->previousPhase);

        $emc = $registration->opportunity->evaluationMethodConfiguration;
        $isActivePointReward = filter_var($emc->isActivePointReward, FILTER_VALIDATE_BOOL);

        if (!$isActivePointReward) {
            $this->clearAppliedPointReward($registration);
            return $result;
        }

        $config       = $this->normalizePointRewardConfig($emc->pointReward);
        $pointRewardRoof = (float) ($emc->pointRewardRoof ?? 0);
        $metadata     = $registration->getRegisteredMetadata();

        if (empty($config->rules)) {
            $this->clearAppliedPointReward($registration);
            return $result;
        }

        $totalBonus    = 0.00;
        $appliedRules  = [];

        foreach ($config->rules as $rule) {
            if (empty($metadata) || empty($rule)) {
                continue;
            }

            $fieldName  = 'field_' . $rule->field;

            if (empty($metadata[$fieldName])) {
                continue;
            }

            $field_conf = $metadata[$fieldName]->config['registrationFieldConfiguration'];

            if ($field_conf->categories && !in_array($registration->category, $field_conf->categories)) {
                continue;
            }

            if ($field_conf->conditional) {
                $_field_name = $field_conf->conditionalField;
                $_field_value = $registration->$_field_name;
                $_conditional_value = $field_conf->conditionalValue;

                if (is_array($_field_value)) {
                    if (!in_array($_conditional_value, $_field_value)) {
                        continue;
                    }
                } elseif ($_field_value != $_conditional_value) {
                    continue;
                }
            }

            $match = $this->getPointRewardRuleMatch($rule, $registration->$fieldName);

            if (!$match['applied']) {
                continue;
            }

            $bonusValue = (float) ($rule->bonusValue ?? 0);
            $totalBonus += $bonusValue;

            $field = $app->repo('RegistrationFieldConfiguration')->find($rule->field);
            $ruleRecord = [
                'field'      => ['title' => $field->title, 'id' => $rule->field],
                'type'       => $config->type,
                'bonusValue' => $bonusValue,
                'value'      => $match['value'],
            ];

            // Mantém 'percentage' para compatibilidade de leitura legada
            if ($config->type === 'percentage') {
                $ruleRecord['percentage'] = $bonusValue;
            }

            $appliedRules[] = $ruleRecord;
        }

        // Aplica teto (roof=0 = sem limite)
        $limitedBonus = ($pointRewardRoof > 0 && $totalBonus > $pointRewardRoof)
            ? $pointRewardRoof
            : $totalBonus;

        if ($config->type === 'percentage') {
            $registration->appliedPointReward = [
                'raw'        => $result,
                'type'       => 'percentage',
                'percentage' => $limitedBonus,
                'fixed'      => 0,
                'roof'       => $pointRewardRoof,
                'rules'      => $appliedRules,
            ];
            $registration->save(true);

            return $limitedBonus > 0 ? $this->percentCalc($result, $limitedBonus) : $result;
        }

        // type === 'fixed'
        $registration->appliedPointReward = [
            'raw'        => $result,
            'type'       => 'fixed',
            'percentage' => 0,
            'fixed'      => $limitedBonus,
            'roof'       => $pointRewardRoof,
            'rules'      => $appliedRules,
        ];
        $registration->save(true);

        return $limitedBonus > 0 ? $result + $limitedBonus : $result;
    }

    private function percentCalc($value, $percent)
    {
        return (($value * (float) $percent) / 100) + $value;
    }

    /**
     * @param object $rule
     * @param Registration $registration
     * @return boolean
     */
    public function qualifiesForQuotaRule(object $rule, Registration $registration): bool
    {     
        foreach($rule->fields as $field) {
            if($field_name = $field->fieldName) {
                if($val = $registration->$field_name) {
                    
                    if(is_array($val) && array_intersect($val, $field->eligibleValues)) {
                        return true;
    
                    } else if(is_object($field->eligibleValues)) {
                        $eligibleValues = json_decode(json_encode($field->eligibleValues), true);

                        if(array_keys($eligibleValues) !== range(0, count($eligibleValues) - 1)){
                            return in_array($val, array_keys($eligibleValues)) ? true : false;
                            
                        }else {
                            return in_array($val, $eligibleValues) ? true : false;

                        }
                    } else if(in_array($val, ["true", "false"])) {
                        return $val === "true" ? true : false;

                    } else if(in_array($val, $field->eligibleValues)) {
                        return true;

                    }
                }
            }
        }

        return false;
    }
    

    public function getFieldsAllPhases($entity)
    {
            $previous_phases = $entity->previousPhases;

            if($entity->firstPhase->id != $entity->id){
                $previous_phases[] = $entity;
            }

            $fieldsPhases = [];
            foreach($previous_phases as $phase){
                foreach($phase->registrationFieldConfigurations as $field){
                    $fieldsPhases[] = $field;
                }

                foreach($phase->registrationFileConfigurations as $file){
                    $fieldsPhases[] = $file;
                }
            }

            return $fieldsPhases;
    }

    public function getEvaluationResult(Entities\RegistrationEvaluation $evaluation) {
        $total = 0;

        if($cfg = $evaluation->getEvaluationMethodConfiguration()) {
            foreach(($cfg->criteria ?: []) as $cri){
                $key = $cri->id;
                if(!isset($evaluation->evaluationData->$key)){
                    return null;
                } else {
                    $val = $evaluation->evaluationData->$key;
                    $total += is_numeric($val) ? $cri->weight * $val : 0;
                }
            }
        }

        return $total;
    }

    protected function _valueToString($value) {
        if(is_null($value)){
            return i::__('Avaliação incompleta');
        } else {
            return $value;
        }
    }

    function _getEvaluationDetails(Entities\RegistrationEvaluation $evaluation): array {
        $evaluation_configuration = $evaluation->registration->opportunity->evaluationMethodConfiguration;

        $sections = $evaluation_configuration->sections ?: [];
        $criteria = $evaluation_configuration->criteria ?: [];

        foreach($sections as &$section) {
            $section->criteria = [];
            $section->score = 0;
            $section->maxScore = 0;

            foreach($criteria as &$cri){
                if(($cri->sid ?? false) == $section->id) {
                    unset($cri->sid);
                    $score = $evaluation->evaluationData->{$cri->id};
                    $cri->score = is_numeric($score) ? $cri->weight * $score : 0;
                    $section->score += $cri->score;
                    $cri->maxScore = $cri->max * $cri->weight;
                    $section->maxScore += $cri->maxScore;
                    $section->criteria[] = $cri;
                }
            }
        }

        return [
            'scores' => $sections,
            'obs' => $evaluation->evaluationData->obs
        ];
    }

    function _getConsolidatedDetails(Entities\Registration $registration): array {
        $evaluation_configuration = $registration->opportunity->evaluationMethodConfiguration;
        $sections =  [];
        $criteria = [];
        $max_score = 0;
        $affirmative_policy = null;

        if($evaluations = $registration->sentEvaluations){
            $sections = $evaluation_configuration->sections ?: [];
            $criteria = $evaluation_configuration->criteria ?: [];
            $max_score = 0;
    
            foreach($sections as &$section) {
                $section->criteria = [];
                $section->score = 0;
                $section->maxScore = 0;
    
                foreach($criteria as &$cri){
                    if(($cri->sid ?? false) == $section->id) {
                        unset($cri->sid);
                        $score = 0;
    
                        foreach($evaluations as $evaluation) {
                            $_score = $evaluation->evaluationData->{$cri->id};
                            $score += is_numeric($_score) ? $cri->weight * $_score : 0;
                        }
    
                        $cri->score = $score / count($evaluations);
                        $cri->maxScore = $cri->max * $cri->weight;
                        $section->score += $cri->score;
                        $section->maxScore += $cri->maxScore;
                        $section->criteria[] = $cri;
                    }
                }
    
                $max_score += $section->maxScore;
            }
    
            if($affirmative_policy = $registration->appliedPointReward){
                $affirmative_policy->roof = $evaluation_configuration->pointRewardRoof;
            }
            
        }
       
        return [
            'maxScore' => $max_score,
            'scores' => $sections,
            'appliedPointReward' => $affirmative_policy,
        ];
    }

    private function viabilityLabel($evaluation) {
        if (isset($evaluation->evaluationData->viability)) {
            $viability = $evaluation->evaluationData->viability;

            return $this->viability_status[$viability];
        }

        return '';
    }

    public function useCommitteeGroups(): bool {
        return false;
    }

    public function evaluateSelfApplication(): bool {
        return false;
    }
}
