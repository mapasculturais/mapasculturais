<?php

namespace EvaluationMethodQualification;

use MapasCulturais\i;
use MapasCulturais\App;
use MapasCulturais\Entities;
use MapasCulturais\Entities\EvaluationMethodConfiguration;
use MapasCulturais\Entities\Registration;

const STATUS_INVALID = 'invalid';
const STATUS_VALID = 'valid';


class Module extends \MapasCulturais\EvaluationMethod
{
    protected function _export(EvaluationMethodConfiguration $evaluation_method_configuration): array 
    { 
        return [
            'sections' => $evaluation_method_configuration->sections,
            'criteria' => $evaluation_method_configuration->criteria
        ];
    }

    protected function _import(EvaluationMethodConfiguration $evaluation_method_configuration, array $data) 
    {
        $evaluation_method_configuration->sections = $data['sections'];
        $evaluation_method_configuration->criteria = $data['criteria'];
    }

    protected function _getDefaultStatuses(EvaluationMethodConfiguration $evaluation_method_configuration): array
    {
        return [
            Registration::STATUS_DRAFT => i::__('Rascunho'),
            Registration::STATUS_SENT => i::__('Pendente'),
            Registration::STATUS_NOTAPPROVED => i::__('Inabilitado'),
            Registration::STATUS_APPROVED => i::__('Habilitado')
        ];
    }

    public function getSlug()
    {
        return 'qualification';
    }

    public function getName()
    {
        return i::__('Avaliação de habilitação documental');
    }

    public function getDescription()
    {
    }

    protected function _getConsolidatedResult(Entities\Registration $registration, array $evaluations)
    {
        if(empty($evaluations)){
            $statuses = [
                Entities\Registration::STATUS_DRAFT => 0,
                Entities\Registration::STATUS_SENT => 0,
                Entities\Registration::STATUS_INVALID => 'invalid',
                Entities\Registration::STATUS_NOTAPPROVED => 'invalid',
                Entities\Registration::STATUS_WAITLIST => 'invalid',
                Entities\Registration::STATUS_APPROVED => 'valid',
            ];

            return $statuses[$registration->status] ?? 0;
        }
        
        $committee = $registration->opportunity->getEvaluationCommittee();
        $users = [];
        foreach ($committee as $item) {
            $users[] = $item->agent->user->id;
        }

        $result = 'valid';
        foreach ($evaluations as $eval){
            if($this->getEvaluationResult($eval) == 'invalid'){
                $result = 'invalid';
            }
        }

        return $result;

    }

    /**
     * Retorna o resultado consolidado aplicado
     *
     * @param Entities\Registration $registration
     * @return string|int
     */
    public function _getConsolidatedAutoApplicationResult(Entities\Registration $registration): string|int
    {
        return $registration->consolidatedResult == 'valid' ? Registration::STATUS_APPROVED : Registration::STATUS_NOTAPPROVED;
    }

    public function getEvaluationStatues()
    {
        $status = [
            'valid' => i::__('Habilitado'),
            'invalid' => i::__('Inabilitado')
        ];

        return $status;
    }

    public function parseLegacyResult($result) {
        switch($result) {
            case i::__('Habilitado'):
                $result = ['valid'];
                break;
            case i::__('Inabilitado'):
                $result = ['invalid'];
                break;
            case i::__('Não se aplica'):
                $result = ['not-applicable'];
                break;
            default:
                $result = [$result];
                break;
        }
        return $result;
    }

    public function getEvaluationResult(Entities\RegistrationEvaluation $evaluation)
    {
        $approved = ['valid', 'not-applicable'];
        $result = 'valid';
        $cfg = $evaluation->getEvaluationMethodConfiguration();
        
        foreach(($cfg->sections ?? []) as $section) {
            $max_non_eliminatory = $section->maxNonEliminatory ?? false;
            $number_max_non_liminatory = $section->numberMaxNonEliminatory ?? 0;
            $non_eliminatory_count = 0;

            foreach(($cfg->criteria ?? []) as $cri){
                if($cri->sid != $section->id){
                    continue;
                }
                $key = $cri->id;

                $non_eliminatory = ($cri->nonEliminatory ?? false) == 'true';

                $val = isset($evaluation->evaluationData->$key) ? $evaluation->evaluationData->$key : null;

                if(!is_array($val)){
                    // para as avaliações legadas antes da versão 7.6
                    $val = $this->parseLegacyResult($val);
                }
                if(!isset($val)){
                    return null;
                } else {
                    if(($non_eliminatory)) {
                        if(array_diff($val, $approved)){
                            $non_eliminatory_count++;
                        }
                    } else {
                        if(array_diff($val, $approved)){
                            $result = 'invalid';
                            break;
                        }
                    }
                }

                if($max_non_eliminatory && $non_eliminatory_count > $number_max_non_liminatory){
                    $result = 'invalid';
                    break;
                }
            }

        }

        return $result;
    }

    protected function _valueToString($value)
    {
        $statuses = $this->getEvaluationStatues();
        if(is_null($value)){
            return '';
        } else {
            return $statuses[$value] ?? $value;
        }
    }

    function _getEvaluationDetails(Entities\RegistrationEvaluation $evaluation): array {
        $evaluation_configuration = $evaluation->registration->opportunity->evaluationMethodConfiguration;

        $sections = $evaluation_configuration->sections ?: [];
        $criteria = $evaluation_configuration->criteria ?: [];

        foreach($sections as &$section) {
            $section->criteria = [];

            foreach($criteria as &$cri){
                if(($cri->sid ?? false) == $section->id) {
                    unset($cri->sid);
                    $result = isset($evaluation->evaluationData->{$cri->id}) ? $evaluation->evaluationData->{$cri->id} : [];
                    
                    // para as avaliações legadas antes da versão 7.6
                    if(!is_array($result)){
                        $result = $this->parseLegacyResult($result);
                    }

                    $cri->result = $result;
                    if (is_array($result) && in_array('others', $result) && isset($evaluation->evaluationData->{$cri->id . '_reason'})) {
                        $cri->result[] = $evaluation->evaluationData->{$cri->id . '_reason'};
                        $key = array_search('others', $cri->result);
                        unset($cri->result[$key]);
                        $cri->result = array_values($cri->result);
                    }
                    $section->criteria[] = $cri;
                }
            }
        }

        return [
            'result' => $evaluation->result,
            'scores' => $sections,
            'obs' => $evaluation->evaluationData->obs
        ];
    }

    function _getConsolidatedDetails(Entities\Registration $registration): array {
        $evaluation_configuration = $registration->opportunity->evaluationMethodConfiguration;
        $sections =  [];
        $criteria = [];

        if($registration->sentEvaluations){
            $sections = $evaluation_configuration->sections ?: [];
            $criteria = $evaluation_configuration->criteria ?: [];
    
            foreach($sections as &$section) {
                $section->criteria = [];
    
                foreach($criteria as &$cri){
                    if(($cri->sid ?? false) == $section->id) {
                        unset($cri->sid);
                        $section->criteria[] = $cri;
                    }
                }
            }
        }
        
        return [
            'scores' => $sections,
        ];
    }

    protected function _register()
    {
        $app = App::i();

        $this->registerEvaluationMethodConfigurationMetadata('sections', [
            'label' => i::__('Seções'),
            'type' => 'json',
            'serialize' => function ($val) {
                return json_encode($val);
            },
            'unserialize' => function ($val) {
                return $val ? json_decode($val) : $val;
            }
        ]);

        $this->registerEvaluationMethodConfigurationMetadata('criteria', [
            'label' => i::__('Critérios'),
            'type' => 'json',
            'serialize' => function ($val) {
                return json_encode($val);
            },
            'unserialize' => function ($val) {
                return $val ? json_decode($val) : $val;
            }
        ]);

        $app->registerJobType(new JobTypes\Spreadsheet('qualification-spreadsheets'));
    }

    function getValidationErrors(Entities\EvaluationMethodConfiguration $evaluation_method_configuration, array $data)
    {
        $errors = [];
              
        foreach($evaluation_method_configuration->criteria as $key => $c){
            if(isset($data[$c->id])){
                $values = $data[$c->id];
                $options = ['valid', 'invalid', 'not-applicable', 'others'];
                
                if($c->options ?? false) {
                    $options = array_merge($c->options, $options);
                }

                if(is_array($values)) {
                    foreach($values as $val) {
                        if(!in_array($val, $options)){
                            $errors[] = sprintf(i::__("O valor do critério %s é inválido"), $c->name);
                            break;
                        } 
                    }
                }
            }
        }

        if(!$errors){
            foreach($data as $key => $val){
                // if($key === i::__('obs') && !trim($val)) {
                //     $errors[] = i::__('O campo Observações é obrigatório');
                // }
            }
        }

        return $errors;
    }

    function enqueueScriptsAndStyles()
    {
        $app = App::i();

        $app = App::i();
        $app->view->enqueueScript('app', 'qualification-evaluation-form', 'js/ng.evaluationMethod.qualification.js', ['entity.module.opportunity']);
        $app->view->enqueueStyle('app', 'qualification-evaluation-method', 'css/qualification-evaluation-method.css');

        $app->view->localizeScript('qualificationEvaluationMethod', [
            'sectionNameAlreadyExists' => i::__('Já existe uma seção com o mesmo nome'),
            'changesSaved' => i::__('Alteraçṍes salvas'),
            'changesError' => i::__('Erro ao salvar as alterações'),
            'deleteSectionConfirmation' => i::__('Deseja remover a seção? Esta ação não poderá ser desfeita e também removerá todas os critérios desta seção.'),
            'deleteCriterionConfirmation' => i::__('Deseja remover este critério de avaliação? Esta ação não poderá ser desfeita.'),
            'deleteAffirmativePolicy' => i::__('Deseja remover esta política afirmativa? Esta ação não poderá ser desfeita.'),
            'disabled' => i::__('Inabilitado'),
            'enabled' => i::__('Habilitado'),
            'notApplicable' => i::__('Não se aplica'),
            'notAvaliable' => i::__('Não avaliada'),
        ]);

        $app->view->jsObject['angularAppDependencies'][] = 'ng.evaluationMethod.qualification';

        $app->view->jsObject['evaluationStatus']['qualification'] = $this->evaluationStatues;
    }

    public function _init()
    {
        $app = App::i();

        $self = $this;

        $app->hook('entity(EvaluationMethodConfiguration).jsonSerialize', function (&$result) {
            if ($this->definition?->slug === 'qualification') {
                $result['hasStartedEvaluations'] = $this->hasStartedEvaluations();
            }
        });

        $app->hook('entity(EvaluationMethodConfiguration).get(hasStartedEvaluations)', function (&$value) {
            $value = $this->definition?->slug === 'qualification' && $this->hasStartedEvaluations();
        });

        $app->hook('module(OpportunityPhases).evaluationPhaseData', function (&$properties) {
            $properties .= ',criteria,sections,hasStartedEvaluations';
        });

        $app->hook('template(opportunity.registrations.registration-list-actions-entity-table):begin', function($entity){
            if($em = $entity->evaluationMethodConfiguration){
                if($em->getEvaluationMethod()->slug == "qualification"){
                    $this->part('qualification--evaluation-result-apply');
                }
            }
        });

        $app->hook('POST(opportunity.applyEvaluationsQualification)', function() use ($self) {
            $this->requireAuthentication();

            set_time_limit(0);
            ini_set('max_execution_time', 0);
            ini_set('memory_limit', '-1');

            $app = App::i();

            $opp = $this->requestedEntity;

            $type = $opp->evaluationMethodConfiguration->getDefinition()->slug;

            if($type != 'qualification') {
                $this->errorJson(i::__('Somente para avaliações de habilitação documental'), 400);
                die;
            }

            $valid_statuses = array_keys($self->getApplyResultStatuses($opp->evaluationMethodConfiguration));

            if (!is_numeric($this->data['to']) || !in_array((int) $this->data['to'], $valid_statuses, true)) {
                $this->errorJson(i::__('O status selecionado não está habilitado na configuração de status da fase'), 400);
                die;
            }

            $new_status = (int) $this->data['to'];

            $opp->checkPermission('@control');

            if (($this->data['tabSelected'] ?? 'result') === 'registration') {
                $registrations = $self->findRegistrationIdsForResultApplication(
                    $opp,
                    $this->data['registrationNumbers'] ?? [],
                    $new_status
                );
            } else {
                $apply_status = $this->data['status'] ?? false;
                $status = $apply_status == 'all' ? 'r.status > 0' : 'r.status = 1';

                $dql = "
                SELECT
                    r.id
                FROM
                    MapasCulturais\Entities\Registration r
                WHERE
                    r.opportunity = :opportunity_id AND
                    r.consolidatedResult = :consolidated_result AND
                    r.status <> $new_status AND
                    $status
                ";
                $query = $app->em->createQuery($dql);
                $query->setParameters([
                    'opportunity_id' => $opp->id,
                    'consolidated_result' => $this->data['from']
                ]);
                $registrations = $query->getScalarResult();
            }

            $count = 0;
            $total = count($registrations);

            // applies the new status to each registration
            foreach ($registrations as $reg) {
                $count++;
                /** @var Registration $registration */
                $registration_id = is_array($reg) ? $reg['id'] : $reg;
                $registration = $app->repo('Registration')->find($registration_id);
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
                    default:
                        $registration->_setStatusTo($new_status);
                }

                $app->em->clear();
            }

            if($next_phase = $opp->nextPhase) {
                $next_phase->enqueueRegistrationSync();
            }

            if ($total > 0) {
                $opp->enqueueToPCacheRecreation();
            }

            $this->finish(sprintf(i::__("Avaliações aplicadas à %s inscrições"), count($registrations)), 200);
        });

        $app->hook('evaluationsReport(qualification).sections', function (Entities\Opportunity $opportunity, &$sections) {
            $i = 0;
            $get_next_color = function ($last = false) use (&$i) {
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
            foreach ($cfg->sections as $sec) {
                $section = (object) [
                    'label' => $sec->name,
                    'color' => $get_next_color(),
                    'columns' => []
                ];

                foreach ($cfg->criteria as $crit) {
                    if ($crit->sid != $sec->id) {
                        continue;
                    }

                    $section->columns[] = (object) [
                        'label' => $crit->name,
                        'getValue' => function (Entities\RegistrationEvaluation $evaluation) use ($crit) {
                            $_result = "";

                            if(isset($evaluation->evaluationData->{$crit->id})){
                                switch ($evaluation->evaluationData->{$crit->id}) {
                                    case i::__('Habilitado'):
                                        $_result = i::__('Habilitado');
                                        break;
                                    case i::__('Não se aplica'):
                                        $_result = i::__('Não se aplica');
                                        break;
                                    default:
                                        $_result = i::__('Inabilitado');
                                        break;
                                }
                            }

                            return $_result;
                        }
                    ];
                }

                $result[] = $section;
            }

            $result['evaluation'] = $sections['evaluation'];

            $result['evaluation']->columns[] = (object) [
                'label' => i::__('Motivo(s) da inabilitação'),
                'getValue' => function (Entities\RegistrationEvaluation $evaluation) use ($crit) {
                    $_result = "";
                    if($evaluationData = (array) $evaluation->evaluationData){
                        $reasons = [];
                        foreach($evaluationData as $cri => $eval){
                            if($cri != "obs" && !in_array($eval, [i::__('Não se aplica'), i::__('Habilitado')])){
                                $reasons[] = $eval;
                            }
                        }                        
                        $_result = implode("; ", $reasons);
                    }

                    return $_result;
                }
            ];

            // adiciona coluna do parecer técnico
            $result['evaluation']->columns[] = (object) [
                'label' => i::__('Observações'),
                'getValue' => function (Entities\RegistrationEvaluation $evaluation) use ($crit) {
                    return isset($evaluation->evaluationData->obs) ? $evaluation->evaluationData->obs : '';
                }
            ];
            

            $sections = $result;

            $this->viability_status = [
                'valid' => i::__('Válido'),
                'invalid' => i::__('Inválido')
            ];
        });
    }

    /**
     * Returns the statuses that can be applied as destination in the bulk
     * application of consolidated results, according to the phase status
     * configuration. Only the draft status is excluded.
     *
     * @param EvaluationMethodConfiguration $evaluation_method_configuration
     * @return array [status => label]
     */
    public function getApplyResultStatuses(EvaluationMethodConfiguration $evaluation_method_configuration): array
    {
        $status_labels = $evaluation_method_configuration->opportunity->statusLabels ?: $evaluation_method_configuration->defaultStatuses;

        $statuses = [];
        foreach ($status_labels as $status => $label) {
            if ((int) $status !== Registration::STATUS_DRAFT) {
                $statuses[(int) $status] = $label;
            }
        }

        return $statuses;
    }

    public function findConsolidatedResult($opportunity)
    {
        $app = App::i();

        $consolidated_results = $app->em->getConnection()->fetchAll("
        SELECT
            consolidated_result evaluation,
            COUNT(*) as num
        FROM
            registration
        WHERE
            opportunity_id = :opportunity AND
            status > 0
        GROUP BY consolidated_result
        ORDER BY num DESC", ['opportunity' => $opportunity->id]);

        return $consolidated_results;
    }
}
