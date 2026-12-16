<?php
namespace MapasCulturais;

use MapasCulturais\Entities\RegistrationEvaluation;
use MapasCulturais\i;
use MapasCulturais\Entities;
use MapasCulturais\Entities\EvaluationMethodConfiguration;
use MapasCulturais\Entities\EvaluationMethodConfigurationAgentRelation;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\User;

/**
 * Classe base para métodos de avaliação de inscrições
 * 
 * @property-read string $slug Identificador único do método de avaliação
 * @property-read string $name Nome do método de avaliação
 * @property-read string $description Descrição do método de avaliação
 * @property-read array  $defaultStatuses Status padrão da fase de avaliação
 * @property-read string $hookPrefix Prefixo para hooks deste método
 * 
 * @package MapasCulturais
 */
abstract class EvaluationMethod extends Module implements \JsonSerializable{
    abstract protected function _register();

    abstract function enqueueScriptsAndStyles();

    /**
     * Retorna o slug do método
     * @return string
     */
    abstract function getSlug();

    /**
     * Retorna o nome do método
     * @return string
     */
    abstract function getName();

    /**
     * Retorna a descrição do método
     * @return string
     */
    abstract function getDescription();

    /**
     * Exporta as configurações de uma fase de avaliação
     * @return array 
     */
    abstract protected function _export(EvaluationMethodConfiguration $evaluation_method_configuration): array;

    /**
     * Importa as configurações de uma fase de avaliação
     * @return array 
     */
    abstract protected function _import(EvaluationMethodConfiguration $evaluation_method_configuration, array $data);
    
    abstract protected function _valueToString($value);

    abstract protected function _getConsolidatedResult(Entities\Registration $registration, array $evaluations);

    abstract protected function _getConsolidatedAutoApplicationResult(Entities\Registration $registration);

    /**
     * Retorna o resultado da avaliação
     * @param Entities\RegistrationEvaluation $evaluation
     * @return mixed
     */
    abstract function getEvaluationResult(Entities\RegistrationEvaluation $evaluation);

    /**
     * Retorna os detalhes de uma avaliação (implementação dependente do método)
     */
    abstract function _getEvaluationDetails(Entities\RegistrationEvaluation $evaluation): ?array;

    /**
     * Retorna os detalhes consolidados de uma inscrição (implementação dependente do método)
     */
    abstract function _getConsolidatedDetails(Entities\Registration $registration): ?array;

    /**
     * Retorna os status padrão (implementação dependente do método)
     */
    protected abstract function _getDefaultStatuses(EvaluationMethodConfiguration $evaluation_method_configuration): array;

    /**
     * Retorna o prefixo para hooks deste método
     * @return string
     */
    public function getHookPrefix(): string
    {
        return "evaluationMethod({$this->slug})";
    }

    /**
     * Retorna os IDs das inscrições aptas a receber a aplicação de um resultado.
     *
     * A busca considera apenas inscrições da oportunidade informada, com os números
     * solicitados, em status válidos e com status diferente do que será aplicado.
     *
     * @param Opportunity $opportunity Oportunidade à qual as inscrições pertencem
     * @param string[] $registration_numbers Números das inscrições a serem filtradas
     * @param int $new_status Status que será aplicado às inscrições encontradas
     * @return int[] IDs das inscrições aptas
     */
    public function findRegistrationIdsForResultApplication(
        Opportunity $opportunity,
        array $registration_numbers,
        int $new_status
    ): array {
        $registration_numbers = array_values(array_unique(array_filter(array_map(
            fn ($number) => is_string($number) ? trim($number) : '',
            $registration_numbers
        ))));

        if (!$registration_numbers) {
            return [];
        }

        $status_in = API::IN([
            Registration::STATUS_SENT,
            Registration::STATUS_NOTAPPROVED,
            Registration::STATUS_WAITLIST,
            Registration::STATUS_APPROVED,
        ]);
        $status_not_equal = API::NOT_EQ($new_status);
        $query = new ApiQuery(Registration::class, [
            '@select' => 'id',
            'opportunity' => API::EQ($opportunity->id),
            'number' => API::IN($registration_numbers),
            'status' => "AND($status_not_equal, $status_in)",
        ]);

        return $query->findIds();
    }

    /**
     * Exporta as configurações do método para array
     * 
     * @param EvaluationMethodConfiguration $evaluation_method_configuration
     * @return array
     */
    public function export(EvaluationMethodConfiguration $evaluation_method_configuration): array
    {
        $app = App::i();

        $app->applyHookBoundTo($evaluation_method_configuration, "{$this->hookPrefix}.export:before");
        
        $result = $this->_export($evaluation_method_configuration);
        
        $app->applyHookBoundTo($evaluation_method_configuration, "{$this->hookPrefix}.export:after", [&$result]);

        return $result;
    }

    /**
     * Importa as configurações do método a partir de um array
     * 
     * @param EvaluationMethodConfiguration $evaluation_method_configuration
     * @param array $data
     * @return void
     */
    public function import(EvaluationMethodConfiguration $evaluation_method_configuration, array $data)
    {
        $app = App::i();

        $app->applyHookBoundTo($evaluation_method_configuration, "{$this->hookPrefix}.import:before", [&$data]);
        
        $this->_import($evaluation_method_configuration, $data);
        
        $app->applyHookBoundTo($evaluation_method_configuration, "{$this->hookPrefix}.import:after", [&$data]);
    }

    /**
     * Retorna os status padrão da fase de avaliação
     * 
     * @return array
     */
    public function getDefaultStatuses(EvaluationMethodConfiguration $evaluation_method_configuration): array {
        $app = App::i();
        $config_key = $this->getDefaultStatusesConfigKey($evaluation_method_configuration);
        $config = $app->config[$config_key] ?? [];
        $statuses = $config ?: $this->_getDefaultStatuses($evaluation_method_configuration);

        $app->applyHookBoundTo($this, "opportunityPhase({$this->slug}).defaultStatuses", [&$statuses]);

        return $statuses;
    }

    /**
     * Retorna a chave de configuração para os status padrão
     * 
     * @param EvaluationMethodConfiguration $evaluation_method_configuration
     * @return string
     */
    public function getDefaultStatusesConfigKey(EvaluationMethodConfiguration $evaluation_method_configuration): string {
        return "opportunityPhase.defaultStatuses.{$evaluation_method_configuration->slug}";
    }

    /**
     * Retorna os status que o avaliador pode atribuir, conforme a configuração de status da fase
     * 
     * @param EvaluationMethodConfiguration $evaluation_method_configuration
     * @return array [status => label]
     */
    public function getEvaluatorStatuses(EvaluationMethodConfiguration $evaluation_method_configuration): array {
        $status_labels = $evaluation_method_configuration->opportunity->statusLabels ?: $evaluation_method_configuration->defaultStatuses;

        $statuses = [];
        foreach ($status_labels as $status => $label) {
            if (!in_array((int) $status, [Registration::STATUS_DRAFT, Registration::STATUS_SENT], true)) {
                $statuses[$status] = $label;
            }
        }

        return $statuses;
    }

    /**
     * Retorna os status de inscrição que o resultado de uma avaliação pode assumir
     *
     * Array vazio significa que o resultado deste método não é um status de inscrição.
     *
     * @param EvaluationMethodConfiguration $evaluation_method_configuration
     * @return array [status => label]
     */
    public function getResultStatuses(EvaluationMethodConfiguration $evaluation_method_configuration): array {
        return [];
    }


    /**
     * Retorna a próxima data e hora para redistribuição de inscrições
     * 
     * @return \DateTime
     */
    static function getNextRedistributionDateTime(): \DateTime {
        $app = App::i();
        $str_time = date($app->config['registrations.distribution.dateString']) . ' ' . $app->config['registrations.distribution.incrementString'];
        $datetime = new \DateTime($str_time);
        return $datetime;
    }

    /**
     * Compara dois valores de resultado
     * 
     * @param mixed $value1
     * @param mixed $value2
     * @return int
     */
    public function cmpValues($value1, $value2){
        if($value1 > $value2){
            return 1;
        } elseif($value1 < $value2){
            return -1;
        } else {
            return 0;
        }
    }

    /**
     * Filtra o resultado do sumário da fase de avaliação
     * 
     * @param array $data 
     * @return array 
     */
    public function filterEvaluationsSummary(array $data) {
        return $data;
    }

    /**
     * @param Entities\RegistrationEvaluation $evaluation
     *
     * @return array of errors
     */
    function getValidationErrors(Entities\EvaluationMethodConfiguration $evaluation_method_configuration, array $data){
        return [];
    }

    /**
     * Retorna a configuração do relatório para este método
     * 
     * @param Opportunity $opportunity
     * @param bool $call_hooks
     * @return array
     */
    function getReportConfiguration($opportunity, $call_hooks = true){
        $app = App::i();

        // Registration Section Columns
        $registration_columns = [];
        if($opportunity->projectName){
            $registration_columns['projectName'] = (object) [
                'label' => i::__('Nome do projeto'),
                'getValue' => function(Entities\RegistrationEvaluation $evaluation){
                    return $evaluation->registration->projectName;
                }
            ];
        }

        if($opportunity->registrationCategories){
            $registration_columns['category'] = (object) [
                'label' => i::__('Categoria de inscrição'),
                'getValue' => function(Entities\RegistrationEvaluation $evaluation){
                    return $evaluation->registration->category;
                }
            ];
        }

        $registration_columns = $registration_columns + [
            'owner' => (object) [
                'label' => i::__('Agente Responsável'),
                'getValue' => function(Entities\RegistrationEvaluation $evaluation){
                    return $evaluation->registration->owner->name;
                }
            ],
            'number' => (object) [
                'label' => i::__('Número de inscrição'),
                'getValue' => function(Entities\RegistrationEvaluation $evaluation){
                    return $evaluation->registration->number;
                }
            ],
        ];


        /*
         * @TODO: adicionar as colunas abaixo:
         * - tempo de permanência na avaliacao
         */
        $committee_columns = [
            'evaluator' => (object) [
                'label' => i::__('Nome'),
                'getValue' => function(Entities\RegistrationEvaluation $evaluation) {
                    return $evaluation->user->profile->name;
                }
            ]
        ];


        $evaluation_columns = [
            'result' => (object) [
                'label' => i::__('Resultado'),
                'getValue' => function(Entities\RegistrationEvaluation $evaluation) {
                    return $evaluation->getResultString();
                }
            ],
            'status' => (object) [
                'label' => i::__('Status'),
                'getValue' => function(Entities\RegistrationEvaluation $evaluation) {
                    return $evaluation->getStatusString();
                }
            ],
        ];

        $sections = [
            'registration' => (object) [
                'label' => i::__('Informações sobre as inscrições e proponentes'),
                'color' => '#CCCCFF',
                'columns' => $registration_columns
            ],

            'committee' => (object) [
                'label' => i::__('Informações sobre o avaliador'),
                'color' => '#CCFFCC',
                'columns' => $committee_columns
            ],

            'evaluation' => (object) [
                'label' => i::__('Avaliação'),
                'color' => '#00AA00',
                'columns' => $evaluation_columns
            ]
        ];

        if($call_hooks){
            $app->applyHookBoundTo($this, "evaluationsReport({$this->slug}).sections", [$opportunity, &$sections]);

            foreach($sections as $section_slug => &$section){
                $app->applyHookBoundTo($this, "evaluationsReport({$this->slug}).section({$section_slug})", [$opportunity, &$section]);
            }
        }

        return $sections;
    }


    /**
     * Converte o resultado de uma avaliação para string
     * 
     * @param Entities\RegistrationEvaluation $evaluation
     * @return string
     */
    function evaluationToString(Entities\RegistrationEvaluation $evaluation){
        return $this->resultToString($evaluation->registration->opportunity, $evaluation->result);
    }

    /**
     * Converte o resultado de uma avaliação para string, usando o rótulo configurado na fase
     *
     * @param Entities\Opportunity $opportunity
     * @param mixed $value
     * @return mixed o rótulo configurado para o status, ou o que valueToString devolver
     */
    public function resultToString(Entities\Opportunity $opportunity, $value) {
        $evaluation_method_configuration = $opportunity->evaluationMethodConfiguration;

        if ($evaluation_method_configuration && is_scalar($value)) {
            foreach ($this->getResultStatuses($evaluation_method_configuration) as $status => $label) {
                if ((string) $status === (string) $value) {
                    return $label;
                }
            }
        }

        return $this->valueToString($value);
    }

    /**
     * Retorna o texto de cada resultado consolidado, indexado pelo valor
     *
     * @param Entities\Opportunity $opportunity
     * @param array $consolidated_results linhas devolvidas por findConsolidatedResult
     * @return array [valor => texto]
     */
    public function getConsolidatedResultLabels(Entities\Opportunity $opportunity, array $consolidated_results): array {
        $labels = [];

        foreach ($consolidated_results as $consolidated_result) {
            $value = $consolidated_result['evaluation'];

            $labels[$value] = (string) $value === (string) Registration::STATUS_DRAFT
                ? i::__('Rascunho em análise')
                : $this->resultToString($opportunity, $value);
        }

        return $labels;
    }

    /**
     * Converte um valor de resultado para string
     * 
     * @param mixed $value
     * @return string
     */
    function valueToString($value) {
        if($value == '@tiebreaker'){
            return i::__('Aguardando desempate');
        }
        return $this->_valueToString($value);
    }

    /** 
     * Retorna a avaliação de desempate de uma inscrição
     * 
     * @param Entities\Registration $registration
     * @return Entities\RegistrationEvaluation|null
     */
    function getTiebreakerEvaluation(Entities\Registration $registration) {
        $app = App::i();

        $tiebreaker_evaluations = $app->repo('RegistrationEvaluation')->findOneBy([
            'registration' => $registration,
            'isTiebreaker' => true,
            'status' => RegistrationEvaluation::STATUS_SENT
        ]);

        if(empty($tiebreaker_evaluations)){
            return null;
        }

        return $tiebreaker_evaluations;
    }


    /**
     * Retorna o resultado consolidado de uma inscrição
     * 
     * @param Entities\Registration $registration
     * @return mixed
     */
    function getConsolidatedResult(Entities\Registration $registration){
        $app = App::i();
        
        $registration->checkPermission('viewConsolidatedResult');
        $evaluations = $app->repo('RegistrationEvaluation')->findBy(['registration' => $registration, 'status' => RegistrationEvaluation::STATUS_SENT]);

        $committees = $registration->getCommittees();

        $result = '';

        if($registration->needsTiebreaker()){
            
            $tiebreaker_evaluation = $this->getTiebreakerEvaluation($registration);

            if (empty($tiebreaker_evaluation)) {
                $result =  '@tiebreaker';
            } else {
                $result =  $this->_getConsolidatedResult($registration, [$tiebreaker_evaluation]);
            }
        } else {
            $number_of_valuers = 0;
            $all_evaluations_sent = true;

            foreach($committees as $committee_name => $users) {
                $number_of_valuers += count($users);

                foreach($users as $user) {
                    $evaluation = $app->repo('RegistrationEvaluation')->findOneBy(['registration' => $registration, 'user' => $user, 'status' => RegistrationEvaluation::STATUS_SENT]);
                    if(empty($evaluation)){
                        $all_evaluations_sent = false;
                        break;
                    }
                }
            }

            if($all_evaluations_sent || $registration->status > 1) {
                $result = $this->_getConsolidatedResult($registration, $evaluations);
            }
        }

        return $result;
    }

    /**
     * Retorna se o método de avaliação deve auto-aplicar os resultados
     *
     * @return boolean
     */
    function useAutoApplication(): bool
    {
        return true;
    }
    
    /**
     * Aplica o resultado consolidado de uma avaliação na inscrição, alterando seu status
     *
     * @param Entities\Registration $registration
     * @param int|null $status_force
     * @return boolean
     */
    function applyConsolidatedResult(Entities\Registration $registration, $status_force = null): bool
    {
        $app = App::i();

        if(!$this->useAutoApplication() || !$registration) {
            return false;
        }

        $opportunity = $registration->opportunity;

        // $evaluation_type = $registration->evaluationMethod->slug;

        if ($registration->needsTiebreaker() && !$registration->evaluationMethod->getTiebreakerEvaluation($registration)) {
            return false;
        }

        $conn = $app->em->getConnection();
        $evaluations = $conn->fetchAll(
            "
                SELECT
                   *
                FROM
                    evaluations
                WHERE
                    registration_id = {$registration->id}"
        );

        $all_status_sent = true;
        $wait_for_appeal_opinions = $this->slug === 'continuous' && $status_force === null
            && $opportunity->isAppealPhase && $opportunity->allowAppealScoreCorrection;
        foreach ($evaluations as $evaluation) {
            if ($evaluation['valuer_committee'] === '@tiebreaker') {
                continue;
            }

            if ($this->slug == 'continuous' && !$wait_for_appeal_opinions) {
                if (!$evaluation['evaluation_id']) {
                    $all_status_sent = false;
                    break;
                }
            } else {
                if ($evaluation['evaluation_status'] != RegistrationEvaluation::STATUS_SENT) {
                    $all_status_sent = false;
                    break;
                }
            }
        }

        if ($all_status_sent) {
            $value = $this->getConsolidatedAutoApplicationResult($registration, $status_force);
            if ($wait_for_appeal_opinions && !is_numeric($value)) {
                return false;
            }

            $app->disableAccessControl();
            $registration->setStatus($value);
            $registration->save();
            $app->enableAccessControl();
        }
        
        return true;
    }

    /**
     * Retorna o resultado da auto-aplicação consolidada
     * 
     * @param Registration $registration
     * @param int|null $status_force
     * @return mixed
     */
    public function getConsolidatedAutoApplicationResult(Registration $registration, $status_force = null)
    {
        $app = App::i();
        $result = $this->_getConsolidatedAutoApplicationResult($registration, $status_force);
        $app->applyHookBoundTo($this, "evaluationMethod({$this->slug}).consolidatedAutoApplicationResult", [&$result]);
        return $result;
    }
    
    

    /**
     * Retorna os detalhes de uma avaliação
     * 
     * @param Entities\RegistrationEvaluation $evaluation
     * @return array
     */
    function getEvaluationDetails(Entities\RegistrationEvaluation $evaluation): array {
        $app = App::i();
        $result = $this->_getEvaluationDetails($evaluation);
        $app->applyHookBoundTo($evaluation, "{$evaluation->hookPrefix}.details", [&$result]);
        return $result;
    }

    /**
     * Retorna se os detalhes de uma avaliação pode ou não serem exibidos
     *
     * @param Registration $registration
     * @return boolean
     */
    function shouldDisplayEvaluationResults(Registration $registration): bool
    {
        return $registration->opportunity->areRegistrationResultsPublished() && $registration->opportunity->evaluationMethodConfiguration->publishEvaluationDetails;
    }

    /**
     * Retorna os detalhes consolidados de uma inscrição
     * 
     * @param Entities\Registration $registration
     * @return array
     */
    function getConsolidatedDetails(Entities\Registration $registration): array {
        $app = App::i();
        $result = $this->_getConsolidatedDetails($registration);
        $result['sentEvaluationCount'] = count($registration->sentEvaluations);

        $app->applyHookBoundTo($registration, "{$registration->hookPrefix}.details", [&$result]);
        return $result;
    }

    /**
     * Retorna os usuários avaliadores agrupados pelos comitês de avaliação
     * 
     * @param Opportunity $opportunity 
     * @return Entities\User[][]
     */
    function getCommitteeGroups(Entities\EvaluationMethodConfiguration $evaluation_config): array {
        $cache_key = __METHOD__ . ':' . $evaluation_config->id;
        $app = App::i();

        if($app->rcache->contains($cache_key)){
            return $app->rcache->fetch($cache_key);
        }

        $committee = []; 
        foreach($evaluation_config->getAgentRelations(null, false) as $relation) {
            if($relation->status == EvaluationMethodConfigurationAgentRelation::STATUS_ENABLED) {
                $committee[$relation->group] = $committee[$relation->group] ?? [];
                $committee[$relation->group][] = $relation->agent->user;
            }
        }

        $app->rcache->save($cache_key, $committee);

        return $committee;
    }

    /**
     * Verifica se a fase de avaliação usa um comitê de desempate
     * 
     * @param Entities\EvaluationMethodConfiguration|null $evaluation_method_configuration
     * @return bool
     */ 
    function evaluationPhaseUsesTiebreaker(Entities\EvaluationMethodConfiguration|null $evaluation_method_configuration) {
        $app = App::i();

        if(is_null($evaluation_method_configuration)) {
            return false;
        }

        $cache_key = __METHOD__ . ':' . $evaluation_method_configuration->id;
        if($app->rcache->contains($cache_key)){
            return $app->rcache->fetch($cache_key);
        }

        /** @var Connection */
        $conn = $app->em->getConnection();

        $object_type = Entities\EvaluationMethodConfiguration::class;

        $uses = $conn->fetchScalar("
            SELECT count(*) 
            FROM agent_relation 
            WHERE 
                type = '@tiebreaker' AND 
                object_type = :object_type AND
                object_id = :id", 
                [
                    'object_type' => $object_type,
                    'id' => $evaluation_method_configuration->id
                ]);
        
        $app->rcache->save($cache_key, (bool) $uses);

        return (bool) $uses;
    }

    /** 
     * Verifica se a inscrição precisa de um desempate
     * 
     * @param Entities\Registration $registration
     * @return bool
     */
    function registrationNeedsTiebreaker(Registration $registration): bool {
        $app = App::i();

        if(!$this->evaluationPhaseUsesTiebreaker($registration->evaluationMethodConfiguration)) {
            return false;
        }

        $cache_key = __METHOD__ . ':' . $registration->id;
        if($app->rcache->contains($cache_key)){
            return $app->rcache->fetch($cache_key);
        }

        /** @conn \MapasCulturais\Connection */
        $conn = $app->em->getConnection();

        $evaluations = $conn->fetchAllAssociative("SELECT * FROM evaluations WHERE registration_id = :registration_id AND valuer_committee <> '@tiebreaker'", [
            'registration_id' => $registration->id
        ]);

        // verifica se todas as avaliações que não são da comissão de desempate estão enviadas, se não, não precisa de desempate
        $not_sent_evaluations = array_filter($evaluations, function($evaluation) {
            return $evaluation['evaluation_status'] != RegistrationEvaluation::STATUS_SENT;
        });

        if($not_sent_evaluations) {
            $app->rcache->save($cache_key, false);

            return false;
        }

        // obtem as avaliações e agrupa elas por comissão
        $evaluation_ids = array_map(fn($evaluation) => $evaluation['evaluation_id'], $evaluations);
        $evaluations = $app->repo('RegistrationEvaluation')->findBy(['id' => $evaluation_ids]);
        $committee_evaluations = [];
        foreach($evaluations as $evaluation) {
            $committee_evaluations[$evaluation->committee][] = $evaluation;
        }

        // obtem os resultados consolidados de cada comissão
        $results = [];

        foreach($committee_evaluations as $committe => $evaluations) {
            $user_ids = array_map(fn($evaluation) => $evaluation->user->id, $evaluations);

            $group_evaluations = array_filter($evaluations, fn($e) => in_array($e->user->id, $user_ids));

            $results[$committe] = $this->_getConsolidatedResult($registration, $group_evaluations);
        }
        
        // se há mais que um valor no array, então há divergência
        if(count(array_unique($results)) > 1) {
            $result = true;
        } else {
            $result = false;
        }
        

        $app->rcache->save($cache_key, $result);
        return $result;
    }

    public function saveDistributionLog(Entities\Opportunity $opportunity, string $log)
    {
        $evaluation_config = $opportunity->evaluationMethodConfiguration;

        $log_path = PUBLIC_PATH . "files/distributionslog/";
        if(!is_dir($log_path)){
            mkdir($log_path, 0755, true);
        }
        $log_filename = "$log_path/{$evaluation_config->id}.log";

        file_put_contents($log_filename, $log);
    }

    /**
     * Calcula a distribuição de quotas de avaliações por avaliador para uma comissão
     * 
     * Regras:
     * 1. Avaliadores com limite (maxRegistrations) recebem até o limite
     * 2. Avaliadores sem limite dividem o restante igualmente
     * 3. Se houver resto na divisão, distribui 1 a mais para os primeiros
     * 
     * @param array $users Lista de usuários avaliadores
     * @param int $total_registrations Total de inscrições na comissão
     * @param int $max_valuers Máximo de avaliadores por inscrição
     * @param array $registrations_per_valuer Limites por avaliador [user_id => max]
     * @return array [user_id => quota_de_avaliações]
     */
    private function calculateDistributionQuotas(array $users, int $total_registrations, ?int $max_valuers, array $registrations_per_valuer): array {
        $total_evaluations_needed = $total_registrations * $max_valuers;
        $quotas = [];
        $remaining = $total_evaluations_needed;
        
        // Passo 1: Aloca o máximo para quem tem limite configurado
        foreach ($users as $user) {
            $max = $registrations_per_valuer[$user->id] ?? null;
            if ($max !== null && $max > 0) {
                // O limite não pode ser maior que o total de inscrições
                $allocation = min($max, $total_registrations);
                $quotas[$user->id] = $allocation;
                $remaining -= $allocation;
            } else {
                $quotas[$user->id] = 0;
            }
        }
        
        // Passo 2: Distribui o restante entre quem não tem limite
        $users_without_limit = array_filter($users, function($user) use ($registrations_per_valuer) {
            $max = $registrations_per_valuer[$user->id] ?? null;
            return $max === null || $max === 0;
        });
        
        if (count($users_without_limit) > 0 && $remaining > 0) {
            $base = intdiv($remaining, count($users_without_limit));
            $extra = $remaining % count($users_without_limit);
            
            // Embaralha para aleatoriedade no desempate
            shuffle($users_without_limit);
            
            $i = 0;
            foreach ($users_without_limit as $user) {
                $quotas[$user->id] = $base + ($i < $extra ? 1 : 0);
                $i++;
            }
        }
        
        return $quotas;
    }

    public function redistributeRegistrations(Entities\Opportunity $opportunity) {        
        ini_set('max_execution_time', 0);
        $start_time = microtime(true);

        $app = App::i();

        $is_log_active = $app->config['app.log.evaluations'];

        $evaluation_config = $opportunity->evaluationMethodConfiguration;

        // Permite que temas e plugins especializem somente a ordem dos avaliadores.
        // Sem um callable, ou quando ele retorna null, o balanceamento por quotas permanece inalterado.
        $distribution_comparator = null;
        $app->applyHookBoundTo($this, 'evaluationMethod.distributionComparator', [&$distribution_comparator, $opportunity]);

        /** @var Connection */
        $conn = $app->em->getConnection();

        /** @var Repositories\Registration */
        $repo = $app->repo('Registration');
        

        $committees = $this->getCommitteeGroups($opportunity->evaluationMethodConfiguration);

        $ignore_started_evaluations = $evaluation_config->ignoreStartedEvaluations;

        /** 
         * Limimte de inscrições por avaliador nas comissões 
         * @var int[][]
         **/
        $registrations_per_valuer = [];

        /** 
         * Lista de inscrições por avaliador nas comissões 
         * @var array[][]
         **/
        $registration_lists_per_valuer = [];

        /** 
         * Flag exclusivo da lista de inscrições por avaliador nas comissões 
         * @var bool[][]
         **/
        $registration_list_exclusive_per_valuer = [];

        // Conta somente as atribuições criadas nesta redistribuição. Avaliações já existentes
        // continuam preservadas pelo fluxo abaixo, mas não entram neste contador separado.
        $pending_assignments_count = [];

        foreach($evaluation_config->getAgentRelationsGrouped() as $committee => $agent_relations) {
            $registrations_per_valuer[$committee] = $registrations_per_valuer[$committee] ?? [];
            $registration_lists_per_valuer[$committee] = $registration_lists_per_valuer[$committee] ?? [];
            $registration_list_exclusive_per_valuer[$committee] = $registration_list_exclusive_per_valuer[$committee] ?? [];
            
            foreach($agent_relations as $agent_relation) {
                $user_id = $agent_relation->agent->user->id;
                $registrations_per_valuer[$committee][$user_id] = $agent_relation->maxRegistrations;
                $registration_lists_per_valuer[$committee][$user_id] = $agent_relation->registrationList;
                $registration_list_exclusive_per_valuer[$committee][$user_id] = $agent_relation->registrationListExclusive;
            }
        }


        /** Limite de avaliadores por inscrição
         * @var array */
        $valuers_per_registration = $evaluation_config->valuersPerRegistration;

        // coloca o comitê de desempate no final do array
        if(isset($committees['@tiebreaker'])) {
            $tiebreaker_committee = $committees['@tiebreaker'];
            unset($committees['@tiebreaker']);
            $committees['@tiebreaker'] = $tiebreaker_committee;
        }

        /** Número de avaliadores da fase
         * @var int */
        $number_of_valuers = 0;
        foreach($committees as $users){
            $number_of_valuers += count($users);
        }

        /** 
         * Número de inscrições que cada avaliador tem por comissão
         * @var array */
        $valuers_committee_registrations_count = [];

        /**
         * Número total de avaliações que cada avaliador tem
         * @var integer[]
         */
        $valuers_total_registrations_count = [];


        /**
         * Número total de avaliações de cada comitê
         * @var integer[]
         */
        $committee_evaluations_count = [];

        foreach($committees as $committee_name => $valuers) {
            $committee_evaluations_count[$committee_name] = 0;
            $valuers_committee_registrations_count[$committee_name] = [];
            foreach($valuers as $user) {
                $valuers_committee_registrations_count[$committee_name][$user->id] = 0;
                $valuers_total_registrations_count[$user->id] = 0;
            }
        }


        /**
         * Número de avaliações que cada inscrição tem por comissão
         * 
         * @var array
         */
        $registration_valuers_count = [];

        /** 
         * Resultado final da distribuição das comissões
         * 
         * ```JSON
         * [ 
         *  registrationId: {
         *     // id do usuario avaliador: nome da comissão
         *     33: "Nome da Comissão 1",
         *     66: "Nome da Comissão 1",
         *     88: "Nome da Comissão 2",
         *     109: "@tiebreaker"
         * }
         * ]
         * ```
         * @var array */
        $result = [];

        // registra os metadados dos campos das inscrições
        $opportunity->registerRegistrationMetadata();

        // obtém a lista de inscrições e das avaliações já feitas
        // Query corrigida: usa apenas um LEFT JOIN para evitar duplicatas
        // Inscrições isentas por selos (seal_exemption_status = 'granted') são excluídas
        // da distribuição — não devem receber avaliadores nem aparecer na workload.
        $sql = "
                SELECT 
                    r.id, 
                    r.number,
                    r.status, 
                    r.valuers,
                    r.valuers_exceptions_list,
                    v.user_id,
                    v.is_tiebreaker,
                    v.committee,
                    v.status AS evaluation_status,
                    count(v.id) AS num 
                FROM 
                    registration r 
                LEFT JOIN 
                    registration_evaluation v ON v.registration_id = r.id
                WHERE 
                    opportunity_id = {$opportunity->id} AND
                    r.status > 0 AND
                    r.seal_exemption_status IS DISTINCT FROM 'granted'
                GROUP BY r.id, v.id
                ORDER BY num ASC, r.id ASC
            ";

        /**
         * Lista de inscrições que devem ser distribuidas 
         * @var array */
        $registration_evaluations_raw = $conn->fetchAllAssociative($sql);

        /**
         * Avaliações já existentes por inscrição (uma linha por avaliador na query acima)
         * @var array<int, array<int, array{user_id: int, committee: string, status: int}>>
         */
        $existing_evaluations_by_registration = [];
        foreach ($registration_evaluations_raw as $row) {
            if (empty($row['user_id'])) {
                continue;
            }

            $registration_id = (int) $row['id'];
            $user_id = (int) $row['user_id'];

            if (isset($existing_evaluations_by_registration[$registration_id][$user_id])) {
                continue;
            }

            $existing_evaluations_by_registration[$registration_id][$user_id] = [
                'user_id' => $user_id,
                'committee' => $row['committee'],
                'status' => (int) ($row['evaluation_status'] ?? 0),
            ];
        }
        
        // Remove duplicatas da query (que retorna uma linha por avaliação existente)
        // Mantém apenas a primeira ocorrência de cada inscrição
        $registration_evaluations = [];
        $seen_ids = [];
        foreach($registration_evaluations_raw as $reg) {
            if(!isset($seen_ids[$reg['id']])) {
                $seen_ids[$reg['id']] = true;
                $registration_evaluations[] = $reg;
            }
        }
        
        /**
         * Quotas de avaliações por comissão e avaliador
         * [committee_name => [user_id => quota]]
         * @var array */
        $committee_quotas = [];
        
        // Calcula as quotas de distribuição para cada comissão
        foreach($committees as $committee_name => $users) {
            $max_valuers = $valuers_per_registration->$committee_name ?? null;
            if(!$max_valuers) {
                continue;
            }
            
            // Conta quantas inscrições esta comissão deve avaliar
            $committee_registrations_count = 0;
            foreach($registration_evaluations as $reg) {
                if($reg['status'] != 1) {
                    continue;
                }
                $registration = $repo->find($reg['id']);
                if($registration && $this->mustBeEvaluatedByCommittee($evaluation_config, $registration, $committee_name)) {
                    $committee_registrations_count++;
                }
            }
            
            if($committee_registrations_count > 0) {
                $committee_quotas[$committee_name] = $this->calculateDistributionQuotas(
                    $users,
                    $committee_registrations_count,
                    $max_valuers,
                    $registrations_per_valuer[$committee_name] ?? []
                );
                
                if($is_log_active) {
                    $app->log->debug("Comitê {$committee_name}: {$committee_registrations_count} inscrições × {$max_valuers} = " . ($committee_registrations_count * $max_valuers) . " avaliações, quotas: " . json_encode($committee_quotas[$committee_name]));
                }
            }
        }
        
        /** Número de verificações
         * @var int */
        $total_checks = count($registration_evaluations) * $number_of_valuers;
        $checks_count = 0;

        // processa a lista de inscrições fazendo as definições iniciais das variáveis
        foreach($registration_evaluations as &$registration) {
            $registration = (object) $registration;
            $registration->valuers = json_decode($registration->valuers);
            $registration->valuers_exceptions_list = json_decode($registration->valuers_exceptions_list);

            // cria as entradas do $result
            $result[$registration->id] = $result[$registration->id] ?? [];

            // inicializa a contagem de avaliadores das inscrições
            $registration_valuers_count[$registration->id] = $registration_valuers_count[$registration->id] ?? [];
            foreach(array_keys($committees) as $committee_name) {
                $num = $registration_valuers_count[$registration->id][$committee_name] ?? 0;
                $registration_valuers_count[$registration->id][$committee_name] = $num;
            }
            
            // preserva todas as avaliações já existentes na distribuição
            foreach ($existing_evaluations_by_registration[$registration->id] ?? [] as $existing_evaluation) {
                $committee_name = $existing_evaluation['committee'];
                $user_id = $existing_evaluation['user_id'];
                $evaluation_status = $existing_evaluation['status'];

                if (!$committee_name) {
                    continue;
                }

                $result[$registration->id][$user_id] = $committee_name;

                $counts_toward_distribution = !($ignore_started_evaluations->$committee_name ?? false)
                    || $evaluation_status >= RegistrationEvaluation::STATUS_EVALUATED;

                if ($counts_toward_distribution) {
                    $valuers_committee_registrations_count[$committee_name][$user_id] = ($valuers_committee_registrations_count[$committee_name][$user_id] ?? 0) + 1;
                    $valuers_total_registrations_count[$user_id] = ($valuers_total_registrations_count[$user_id] ?? 0) + 1;
                }

                $registration_valuers_count[$registration->id][$committee_name] = ($registration_valuers_count[$registration->id][$committee_name] ?? 0) + 1;
            }

            // define o total de avaliações já feitas para cada inscrição
            $registration_valuers_count[$registration->id]['@TOTAL'] = 0;
            foreach($registration_valuers_count[$registration->id] as $committee_name => $num) {
                $registration_valuers_count[$registration->id]['@TOTAL'] += $num;
            }
        }

        // 1ª passagem: aplica todas as inclusões manuais antes de preencher o restante.
        // Assim a carga entra em $pending_assignments_count e o comparador customizado
        // enxerga o desequilíbrio mesmo se a ordem das inscrições variar (empate em num).
        foreach($registration_evaluations as &$registration) {
            $include_list = $registration->valuers_exceptions_list->include ?? [];
            if(!count($include_list)) {
                continue;
            }

            foreach($include_list as $user_id) {
                // se o usuário já é avaliador da inscrição, não precisa adicionar
                if(isset($result[$registration->id][$user_id])) {
                    continue;
                }

                /**
                 * Lista de comissões que o usuário está
                 * @var array
                 **/
                $user_committees = [];

                // encontra em quais comissões o usuário está
                foreach($committees as $committee_name => $users) {
                    if(in_array($user_id, array_map(fn($user) => $user->id, $users))) {
                        $user_committees[] = $committee_name;
                    }
                }

                if(count($user_committees) > 0) {
                    // escolhe uma das comissões randomicamente para adicionar o usuário
                    $committee_name = $user_committees[array_rand($user_committees)];

                    // adiciona o usuário na comissão
                    $result[$registration->id][$user_id] = $committee_name;

                    // atualiza o número de avaliadores da inscrição
                    $valuers_committee_registrations_count[$committee_name][$user_id]++;

                    // Inclusões manuais também compõem a carga pendente da rodada.
                    $pending_assignments_count[$committee_name][$user_id] =
                        ($pending_assignments_count[$committee_name][$user_id] ?? 0) + 1;

                    // incrementa o número de avaliações que a inscrição tem por comissão
                    $registration_valuers_count[$registration->id][$committee_name]++;

                    // incrementa o número total de avaliações que o avaliador tem
                    $valuers_total_registrations_count[$user_id]++;
                }
            }
        }
        unset($registration);

        // 2ª passagem: completa as vagas restantes com o balanceamento / comparador
        foreach($registration_evaluations as &$registration) {
            $registration_entity = null;

            $include_list = $registration->valuers_exceptions_list->include ?? [];

            if($registration->status > 1 && !count($include_list)) {
                continue;
            }

            // passa por cada comissão adicionando os avaliadores até o limite de avaliadores por inscrição configurado na comissão
            foreach($committees as $committee_name => $users) {
                // Garante que $app está disponível no escopo
                $app = App::i();
                $max_valuers = $valuers_per_registration->$committee_name ?? null;
                // se a comissão tem limite de avaliadores por inscrição e esse limite já foi atingido, não adiociona
                    
                $percent = round(($checks_count / $total_checks) * 100, 1);
                if($is_log_active) {
                    // imprime a porcentagem de verificações
                    $app->log->debug("[$percent%] $registration->number - $checks_count de $total_checks");
                }

                $this->saveDistributionLog($opportunity, "$percent%");

                if($committee_name == '@tiebreaker') {
                    $registration_entity = $registration_entity ?: $repo->find($registration->id);

                    if(!$this->registrationNeedsTiebreaker($registration_entity)) {
                        continue;
                    }

                    if($is_log_active) {
                        $app->log->debug("Registration:: {$registration->id} precisando de DESEMPATE");
                    }
                }

                // usort do PHP é instável: empates (incl. comparator customizado retornando 0)
                // precisam preservar a ordem original da comissão via índice.
                $users_with_index = [];
                foreach ($users as $index => $user) {
                    $users_with_index[] = (object) ['user' => $user, 'index' => $index];
                }

                usort($users_with_index, function($item1, $item2) use ($registration, $registration_lists_per_valuer, $registration_list_exclusive_per_valuer, $committee_name, $valuers_committee_registrations_count, $committee_quotas, $distribution_comparator, $pending_assignments_count) {
                    $u1 = $item1->user;
                    $u2 = $item2->user;
                    $registration_number = $registration->number;

                    $list1 = $registration_lists_per_valuer[$committee_name][$u1->id] ?? [];
                    $list2 = $registration_lists_per_valuer[$committee_name][$u2->id] ?? [];

                    $exclusive1 = $registration_list_exclusive_per_valuer[$committee_name][$u1->id] ?? false;
                    $exclusive2 = $registration_list_exclusive_per_valuer[$committee_name][$u2->id] ?? false;

                    $priority1 = 0;
                    $priority2 = 0;

                    // Se o avaliador 1 tem a inscrição na lista, ele ganha prioridade (ainda maior se marcado como exclusivo).
                    if($list1 && in_array($registration_number, $list1)) {
                        $priority1 = 1 + ($exclusive1 ? 2 : 0);
                    }

                    // Se o avaliador 2 tem a inscrição na lista, ele ganha prioridade (ainda maior se marcado como exclusivo).
                    if($list2 && in_array($registration_number, $list2)) {
                        $priority2 = 1 + ($exclusive2 ? 2 : 0);
                    }

                    // Quem tiver prioridade maior vem antes; em empate, segue as quotas.
                    if($priority1 !== $priority2) {
                        return $priority2 <=> $priority1;
                    }

                    // O comparador personalizado atua depois das prioridades de lista. Ao retornar
                    // null, delega a decisão para a ordenação por quotas já existente no core.
                    // Ao retornar 0 (empate definitivo), preserva a ordem original e NÃO cai no fallback.
                    if(is_callable($distribution_comparator)) {
                        $custom_result = $distribution_comparator(
                            $u1,
                            $u2,
                            $committee_name,
                            $pending_assignments_count[$committee_name] ?? []
                        );

                        if($custom_result !== null) {
                            $custom_result = (int) $custom_result;
                            if ($custom_result !== 0) {
                                return $custom_result;
                            }

                            return $item1->index <=> $item2->index;
                        }
                    }

                    // Ordena por contagem na comissão
                    $count1 = $valuers_committee_registrations_count[$committee_name][$u1->id] ?? 0;
                    $count2 = $valuers_committee_registrations_count[$committee_name][$u2->id] ?? 0;
                    $result = $count1 <=> $count2;

                    // Se há quotas calculadas para esta comissão, ordena por espaço restante na quota
                    if(isset($committee_quotas[$committee_name])) {
                        $current1 = $valuers_committee_registrations_count[$committee_name][$u1->id] ?? 0;
                        $current2 = $valuers_committee_registrations_count[$committee_name][$u2->id] ?? 0;
                        $quota1 = $committee_quotas[$committee_name][$u1->id] ?? 0;
                        $quota2 = $committee_quotas[$committee_name][$u2->id] ?? 0;
                        
                        // Quem ainda tem mais espaço na quota vem primeiro
                        $remaining1 = $quota1 - $current1;
                        $remaining2 = $quota2 - $current2;
                        
                        if($remaining1 !== $remaining2) {
                            $result = $remaining2 <=> $remaining1;
                        }
                    }

                    if ($result !== 0) {
                        return $result;
                    }

                    return $item1->index <=> $item2->index;
                });

                $users = array_map(fn($item) => $item->user, $users_with_index);
                
                // adiciona os avaliadores da comissão na inscrição
                foreach($users as $user) {
                    $checks_count++;

                    // se o usuário já alcançou o limite de inscrições configurado para ele na comissão, pula
                    $max_user_registrations = $registrations_per_valuer[$committee_name][$user->id] ?? null;
                    if($max_user_registrations && ($valuers_committee_registrations_count[$committee_name][$user->id] ?? 0) >= $max_user_registrations) {
                        continue;
                    }

                    // verifica se a inscrição está na lista de inscrições do avaliador
                    $user_registration_list = $registration_lists_per_valuer[$committee_name][$user->id] ?? null;
                    $is_list_exclusive = $registration_list_exclusive_per_valuer[$committee_name][$user->id] ?? false;
                    
                    if($user_registration_list && is_array($user_registration_list) && count($user_registration_list) > 0) {
                        $registration_number = $registration->number;
                        $is_in_list = in_array($registration_number, $user_registration_list);
                        
                        // na lista exclusiva, só pode receber as inscrições da lista
                        if($is_list_exclusive && !$is_in_list) {
                            continue;
                        }
                    }

                    if($max_valuers && $registration_valuers_count[$registration->id][$committee_name] >= $max_valuers) {
                        continue;
                    }

                    // se o usuário já é avaliador da inscrição, não precisa adicionar
                    if(isset($result[$registration->id][$user->id])) {
                        continue;
                    }

                    // se o usuário está na lista de exclusão, não adiciona
                    if(in_array($user->id, $registration->valuers_exceptions_list->exclude)) {
                        continue;
                    }

                    $registration_entity = $registration_entity ?: $repo->find($registration->id);

                    if(!$this->canUserBeValuer($registration_entity, $user, $committee_name)) {
                        continue;
                    }

                    // adiciona o usuário na comissão
                    $result[$registration->id][$user->id] = $committee_name;

                    // atualiza o número de avaliações do usuário
                    $valuers_committee_registrations_count[$committee_name][$user->id]++;

                    // Atualiza a carga usada pelo comparador nas próximas inscrições da comissão.
                    $pending_assignments_count[$committee_name][$user->id] =
                        ($pending_assignments_count[$committee_name][$user->id] ?? 0) + 1;

                    // incrementa o número de avaliações que a inscrição tem por comissão
                    $registration_valuers_count[$registration->id][$committee_name]++;

                    // incrementa o número total de avaliações que o avaliador tem
                    $valuers_total_registrations_count[$user->id]++;

                    if($is_log_active) {
                        $app->log->debug("Registration: {$registration->number} - Comitê: $committee_name | User: {$user->id} | Count: {$valuers_committee_registrations_count[$committee_name][$user->id]}");
                    }
                }
            }

            $app->em->clear();
            $registration_entity = null;
        }
        unset($registration);

        $this->saveDistributionLog($opportunity, i::__('Salvando distribuição'));

        foreach($result as $registraion_id => $valuers) {
            $conn->update('registration', ['valuers' => json_encode($valuers)], ['id' => $registraion_id]);
        } 

        // atualiza os resumos das avaliações
        $evaluationMethodConfiguration = $opportunity->evaluationMethodConfiguration;
        $app->mscache->delete($evaluationMethodConfiguration->summaryCacheKey);

        $this->saveDistributionLog($opportunity, i::__('Atualizando o resumo de avaliações da fase'));

        if($is_log_active) {
            $app->log->debug("Atualizando o resumo de avaliações da fase {$evaluationMethodConfiguration->name} ({$evaluationMethodConfiguration->id})");
        }

        $evaluationMethodConfiguration->getSummary(true);

        /** @var EvaluationMethodConfigurationAgentRelation[] */
        $relations = $evaluationMethodConfiguration->getAgentRelations();
        foreach($relations as $relation) {
            $this->saveDistributionLog($opportunity, sprintf(i::__('Atualizando o resumo do avaliador %s da comissão %s'), $relation->agent->name, $relation->group));
            
            $relation->updateSummary();
        }

        if($is_log_active) {
            $app->log->debug("Redistribuição de inscrições finalizada em " . round(microtime(true) - $start_time, 2) . " segundos");
        }

        $this->saveDistributionLog($opportunity, '');
    }

    /**
     * Verifica se a inscrição deve ser avaliada por um determinado comitê
     * @param mixed $registration 
     * @param string $committee_name 
     * @return bool 
     */
    public function mustBeEvaluatedByCommittee(EvaluationMethodConfiguration $evaluation_config, Registration $registration, string $committee_name): bool {
        $can = true;

        $global_filter_configs = $evaluation_config->fetchFields;
        $global_filter_configs = (array) ($global_filter_configs->$committee_name ?? []);

        if ( $categories = $global_filter_configs['category'] ?? null) {
            unset($global_filter_configs['category']);
            if(!$this->canEvaluateRegistrationCategory($registration, $categories)) {
                $can = false;
            }
        }

        if ( $ranges = $global_filter_configs['range'] ?? null) {
            unset($global_filter_configs['range']);
            if(!$this->canEvaluateRegistrationRange($registration, $ranges)) {
                $can = false;
            }
        }

        if ( $proponent_types = $global_filter_configs['proponentType'] ?? null) {
            unset($global_filter_configs['proponentType']);
            if(!$this->canEvaluateRegistrationProponentType($registration, $proponent_types)) {
                $can = false;
            }
        }

        if($global_filter_configs) {
            if(!$this->canEvaluateRegistrationFields($registration, $global_filter_configs)) {
                $can = false;
            }
        }

        return $can;
    }

    /**
     * Verifica se a categoria da inscrição deve ser avaliada pelo filtro
     * @param Registration $registration 
     * @param array $filter_configuration 
     * @return bool 
     */
    public function canEvaluateRegistrationCategory(Entities\Registration $registration, array $filter_configuration): bool {
        foreach($filter_configuration as $cat){
            $cat = trim($cat);
            if(strtolower((string)$registration->category) === strtolower($cat)){
                return true;
            }
        }

        return false;
    }

    /**
     * Verifica se a faixa da inscrição deve ser avaliada pelo filtro
     * @param Registration $registration 
     * @param array $filter_configuration 
     * @return bool 
     */
    public function canEvaluateRegistrationRange(Entities\Registration $registration, array $filter_configuration): bool {
        foreach($filter_configuration as $cat){
            $cat = trim($cat);
            if(strtolower((string)$registration->range) === strtolower($cat)){
                return true;
            }
        }

        return false;
    }

    /**
     * Verifica se o tipo de proponente da inscrição deve ser avaliada pelo filtro
     * @param Registration $registration 
     * @param array $filter_configuration 
     * @return bool 
     */
    public function canEvaluateRegistrationProponentType(Entities\Registration $registration, array $filter_configuration): bool {
        foreach($filter_configuration as $cat){
            $cat = trim($cat);
            if(strtolower((string)$registration->proponentType) === strtolower($cat)){
                return true;
            }
        }

        return false;
    }

    /**
     * Verifica se o número da inscrição deve ser avaliada pelo filtro por número
     * @param Registration $registration 
     * @param string $filter_configuration 
     * @return bool 
     */
    public function canEvaluateRegistrationNumber(Entities\Registration $registration, string $filter_configuration) {
        if (!preg_match("#([0-9]+) *[-] *([0-9]+)*#", $filter_configuration, $matches)) {
            return false;
        }
        
        $s1 = (int) $matches[1];
        $s2 = (int) $matches[2];
        $len = max(strlen($matches[1]), strlen($matches[2]));
        $fin = (int) substr($registration->number, -$len);
        
        if ($s2 == 0) {
            $s2 = 100;
        }
        
        return $fin >= $s1 && $fin <= $s2;
    }

    public function canEvaluateRegistrationFields(Entities\Registration $registration, array $filter_configuration): bool {
        $can = true;
        /** @var Opportunity $opportunity */
        $opportunity = $registration->opportunity;
        $opportunity->registerRegistrationMetadata();
        
        foreach($filter_configuration as $field_name => $values){
            $found_field = false;

            $field_value = $registration->$field_name ?? null;

            if (!is_array($field_value) && is_string($field_value)) {
                $trimmed = ltrim($field_value);
                if ($trimmed != '' && ($trimmed[0] == '[' || $trimmed[0] == '{')) {
                    $decoded = json_decode($field_value, true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        $field_value = $decoded;
                    }
                }
            }

            foreach($values as $val) {
                $val = trim($val);

                if (is_array($field_value) || is_object($field_value)) {
                    foreach ((array) $field_value as $single_value) {
                        if (strtolower((string) $single_value) === strtolower($val)) {
                            $found_field = true;
                            break 2;
                        }
                    }
                } else {
                    if (strtolower((string) $field_value) === strtolower($val)) {
                        $found_field = true;
                        break;
                    }
                }
            }

            if($values && !$found_field){
                $can = false;
            }
        }

        return $can;
    }

    public function canEvaluateRegistrationSentTimestamp(Entities\Registration $registration, array $filter_configuration): bool {
        $sent_timestamp = $registration->sentTimestamp->format('Y-m-d H:i:s');
        if (isset($filter_configuration['from']) && isset($filter_configuration['to'])) {
            if($sent_timestamp >= $filter_configuration['from'] && $sent_timestamp <= $filter_configuration['to']) {
                return true;
            } 
            return false;
        }

        if (isset($filter_configuration['from'])) {
            if($sent_timestamp >= $filter_configuration['from']) {
                return true;
            } 
            return false;
        }

        if (isset($filter_configuration['to'])) {
            if($sent_timestamp <= $filter_configuration['to']) {
                return true;
            } 
            return false;
        }

        return true;
    }

    public function canUserEvaluateRegistration(Entities\Registration $registration, User|GuestUser $user){
        if($user->is('guest')){
            return false;
        }

        // Inscrições isentas por selos não podem ser avaliadas — já receberam
        // status 10 automaticamente e não devem aparecer na workload do avaliador.
        if($registration->sealExemptionStatus === 'granted'){
            return false;
        }

        $valuers = $registration->valuers;

        return isset($valuers[$user->id]);
    }
    
    public function canUserBeValuer(Entities\Registration $registration, User|GuestUser $user, string $committe_name): bool {
        $app = App::i();
        $can = false;
        $has_filter = false;
        $has_limit_per_committee = false;

        if($user->is('guest')){
            return false;
        }

        $cache_key = __METHOD__ . " : $registration -> $user -> $committe_name";
        if($app->rcache->contains($cache_key)){
            return $app->rcache->fetch($cache_key);
        }

        $evaluation_config = $registration->evaluationMethodConfiguration;

        $agent_relation = $app->repo(EvaluationMethodConfigurationAgentRelation::class)->findOneBy([
            'group' => $committe_name,
            'status' => EvaluationMethodConfigurationAgentRelation::STATUS_ACTIVE,
            'agent' => $user->profile,
            'owner' => $evaluation_config
        ]);

        // se o usuário não é avaliador da comissão em questão, ele não pode avaliar
        if(!$agent_relation) {
            $app->rcache->save($cache_key, false);
            return false;
        }

        // se a inscrição é do próprio avaliador, ele não pode avaliar
        if($registration->owner->user->equals($user)) {
            $app->rcache->save($cache_key, false);
            return false;
        }

        $config = $evaluation_config->fetchFields->{$committe_name} ?? (object) [];
        foreach($config as $values) {
            if(!empty($values)) {
                $has_filter = true;
            }
        }

        $config = $evaluation_config->valuersPerRegistration->{$committe_name} ?? null;
        if(!empty((array) $config)) {
            $has_limit_per_committee = true;
        }

        // se não tem filtros globais da comissão E não há nenhum filtro 
        // configurado para o avaliador, ele não pode avaliar
        $agent_categories = $agent_relation->getCategories();
        $agent_ranges = $agent_relation->getRanges();
        $agent_proponent_types = $agent_relation->getProponentTypes();
        $agent_distribution = $agent_relation->getDistribution();
        $agent_selection_fields = $agent_relation->getSelectionFields();

        if (empty($agent_distribution) && 
            empty($agent_categories) && 
            empty($agent_ranges) && 
            empty($agent_proponent_types) && 
            empty($agent_selection_fields) && 
            (!$has_filter && !$has_limit_per_committee)
        ) {
            return false;
        }

        if(!$evaluation_config->canUser('@control', $user)) {
            $app->rcache->save($cache_key, false);
            return false;
        }

        $fetch = [];
        $config_fetch = [$user->id => $agent_distribution];
        $config_fetchCategories = [$user->id => $agent_categories ?? []];
        $config_ranges = [$user->id => $agent_ranges ?? []];
        $config_proponent_types = [$user->id => $agent_proponent_types ?? []];
        $config_selection_fields = [$user->id => $agent_selection_fields ?? []];
        $config_sent_timestamp = [];
        $global_filter_configs = (array) $evaluation_config->fetchFields;
        
        if(is_array($global_filter_configs)) {
            $committee_config = $global_filter_configs[$committe_name] ?? (object) [];

            $global_config_categories = (array) ($committee_config->category ?? []);
            $global_config_ranges = (array) ($committee_config->range ?? []);
            $global_config_proponent_types = (array) ($committee_config->proponentType ?? []);
            $global_config_sent_timestamp = (array) ($committee_config->sentTimestamp ?? []);

            $global_config_selection_fields = [];
            foreach ($committee_config as $key => $value) {
                if (!in_array($key, ['category', 'range', 'proponentType', 'sentTimestamp'])) {
                    $global_config_selection_fields[$key] = array_merge($global_config_selection_fields[$key] ?? [], (array) $value);
                }
            }
            
            if(!empty($global_config_categories)) {
                $user_individual_categories = $config_fetchCategories[$user->id] ?? [];
                
                if(!empty($user_individual_categories)) {
                    $config_fetchCategories[$user->id] = array_intersect(
                        $global_config_categories, 
                        $user_individual_categories
                    );
                } else {
                    $config_fetchCategories[$user->id] = $global_config_categories;
                }
            }

            if(!empty($global_config_ranges)) {
                $user_individual_ranges = $config_ranges[$user->id] ?? [];
                
                if(!empty($user_individual_ranges)) {
                    $config_ranges[$user->id] = array_intersect(
                        $global_config_ranges, 
                        $user_individual_ranges
                    );
                } else {
                    $config_ranges[$user->id] = $global_config_ranges;
                }
            }

            if(!empty($global_config_proponent_types)) {
                $user_individual_proponent_types = $config_proponent_types[$user->id] ?? [];
                
                if(!empty($user_individual_proponent_types)) {
                    $config_proponent_types[$user->id] = array_intersect(
                        $global_config_proponent_types, 
                        $user_individual_proponent_types
                    );
                } else {
                    $config_proponent_types[$user->id] = $global_config_proponent_types;
                }
            }

            if(!empty($global_config_selection_fields)) {
                $user_individual_selection_fields = $config_selection_fields[$user->id] ?? [];
                
                if(!empty($user_individual_selection_fields)) {
                    $intersected_fields = [];   
                    foreach($global_config_selection_fields as $field_name => $global_values) {
                        
                        $user_values = $user_individual_selection_fields->$field_name ?? [];
                        if(!empty($user_values)) {
                            $intersected_fields[$field_name] = array_intersect(
                                (array) $global_values,
                                (array) $user_values
                            );
                        } else {
                            $intersected_fields[$field_name] = $global_values;
                        }
                    }
                    $config_selection_fields[$user->id] = $intersected_fields;
                } else {
                    $config_selection_fields[$user->id] = $global_config_selection_fields;
                }
            }

            if(!empty($global_config_sent_timestamp)) {
                $config_sent_timestamp = [$user->id => $global_config_sent_timestamp]; 
            }
        }
        
        $configured_filters = [];

        if(is_array($config_fetch)){
            foreach($config_fetch as $id => $val){
                $fetch [(int)$id] = $val;
            }
        }
        $fetch_categories = [];
        if(is_array($config_fetchCategories)){
            foreach($config_fetchCategories as $id => $val){
                $fetch_categories [(int)$id] = $val;
            }
        }

        $fetch_selection_fields = [];
        if(is_array($config_selection_fields)) {
            foreach($config_selection_fields as $id => $fields) {
                foreach($fields as $field => $val) {
                    $fetch_selection_fields [(int)$id][$field] = $val;
                }
            }
        }

        $fetch_ranges = [];
        if(is_array($config_ranges)){
            foreach($config_ranges as $id => $val){
                $fetch_ranges [(int)$id] = $val;
            }
        }

        $fetch_proponent_types = [];
        if(is_array($config_proponent_types)){
            foreach($config_proponent_types as $id => $val){
                $fetch_proponent_types [(int)$id] = $val;
            }
        }

        // verifica permissão de avaliação por número da inscrição
        if ($ufetch = !empty($fetch[$user->id]) ? $fetch[$user->id] : false){
            $has_filter = true;
            $configured_filters['number'] = $ufetch;
        }

        // verifica permissão de avaliação por categoria
        if ($ucategories = $fetch_categories[$user->id] ?? false){
            $has_filter = true;
            $configured_filters['category'] = $ucategories;
        }

        // verifica permissão de avaliação por faixa
        if ($uranges = $fetch_ranges[$user->id] ?? false){
            $has_filter = true;
            $configured_filters['range'] = $uranges;
        }

        // verifica permissão de avaliação por tipo de proponente
        if ($uproponent_types = $fetch_proponent_types[$user->id] ?? false){
            $has_filter = true;
            $configured_filters['proponentType'] = $uproponent_types;
        }

        // verifica permissão de avaliação por campos de seleção
        if ($uselection_fields = $fetch_selection_fields[$user->id] ?? false){
            $has_filter = true;
            $configured_filters['selectionFields'] = $uselection_fields;
        }

        if ($usent_timestamp = $config_sent_timestamp[$user->id] ?? false) {
            $has_filter = true;
            $configured_filters['sentTimestamp'] = $usent_timestamp;
        }
        
        if (!empty($configured_filters)) {
            $can = true;
            
            foreach ($configured_filters as $filter_type => $filter_value) {
                $filter_passed = false;
                
                switch ($filter_type) {
                    case 'number':
                        $filter_passed = $this->canEvaluateRegistrationNumber($registration, $filter_value);
                        break;
                    case 'category':
                        $filter_passed = $this->canEvaluateRegistrationCategory($registration, $filter_value);
                        break;
                    case 'range':
                        $filter_passed = $this->canEvaluateRegistrationRange($registration, $filter_value);
                        break;
                    case 'proponentType':
                        $filter_passed = $this->canEvaluateRegistrationProponentType($registration, $filter_value);
                        break;
                    case 'selectionFields':
                        $filter_passed = $this->canEvaluateRegistrationFields($registration, $filter_value);
                        break;
                    case 'sentTimestamp':
                        $filter_passed = $this->canEvaluateRegistrationSentTimestamp($registration, $filter_value);
                        break;
                }
                
                if (!$filter_passed) {
                    $can = false;
                    break;
                }
            }
        } elseif (!$has_filter) {
            $can = (bool) $evaluation_config->valuersPerRegistration->$committe_name;
        }

        $app->rcache->save($cache_key, $can);
        return $can;
    }

    function canUserViewConsolidatedResult(Entities\Registration $registration){
        $opp = $registration->opportunity;

        if($opp->areRegistrationResultsPublished() || $opp->canUser('@control')){
            return true;
        } else {
            return false;
        }
    }

    /**
     * Retorna o nome da partial do formulário de avaliação
     * 
     * @return string
     */
    function getEvaluationFormPartName(){
        $slug = $this->getSlug();

        return "$slug--evaluation-form";
    }

    /**
     * Retorna o sumário de avaliações de uma inscrição
     * 
     * @param Registration $registration
     * @return array
     */
    public function getEvaluationSummary($registration) {
        $app = App::i();

        $result = [];
        if($evaluations = $app->repo('RegistrationEvaluation')->findBy(['registration' => $registration])){
            $consolidated_result =  $this->_getConsolidatedResult($registration);
            $result['consolidated_result'] = $consolidated_result;
            $result['type'] = $this->getName();
            $result['value_to_string'] = $this->valueToString($consolidated_result);

            foreach($evaluations as $evaluation){
                $data = [
                    'id' => $evaluation->id,
                    'evaluation_data' => $evaluation->evaluationData,
                    'avaluator_id' => $evaluation->user->profile->id,
                    'avaluator_name' => $evaluation->user->profile->name,
                    'status' => $evaluation->getResultString(),
                ];

                $result[] = (object)$data;
            }
        }

        return $result;
    }

    /**
     * Retorna o nome da partial de visualização da avaliação
     * 
     * @return string
     */
    function getEvaluationViewPartName(){
        $slug = $this->getSlug();

        return "$slug--evaluation-view";
    }

    /**
     * Retorna o nome da partial de informações do formulário de avaliação
     * 
     * @return string
     */
    function getEvaluationFormInfoPartName(){
        $slug = $this->getSlug();

        return "$slug--evaluation-info";
    }
    
    /**
     * Retorna o nome da partial do formulário de configuração do método
     * 
     * @return string
     */
    function getConfigurationFormPartName(){
        $slug = $this->getSlug();

        return "$slug--configuration-form";
    }

    /**
     * Registra o método de avaliação na aplicação
     * 
     * @return void
     */
    function register(){
        $app = App::i();

        $def = new Definitions\EvaluationMethod($this);

        $app->registerEvaluationMethod($def);

        $type = new Definitions\EntityType('MapasCulturais\Entities\EvaluationMethodConfiguration', $this->getSlug(), $this->getName());

        $app->registerEntityType($type);

        $this->_register();

        $self = $this;

        $app->hook('view.includeAngularEntityAssets:after', function() use($self){
            $self->enqueueScriptsAndStyles();
        });
        
        $this->registerEvaluationMethodConfigurationMetadata('infos', [
            'label' => i::__('Textos informativos para os avaliadores'),
            'type' => 'json',
            'default' => '{}'
        ]);
    }
    
    /**
     * Registra um metadado específico para a configuração deste método
     * 
     * @param string $key
     * @param array $config
     * @return void
     */
    function registerEvaluationMethodConfigurationMetadata($key, array $config){
        $app = App::i();

        $metadata = new Definitions\Metadata($key, $config);

        $app->registerMetadata($metadata, 'MapasCulturais\Entities\EvaluationMethodConfiguration', $this->getSlug());
    }

    /**
     * Indica se o método utiliza comitê de avaliação
     * 
     * @return bool
     */
    function usesEvaluationCommittee(){
        return true;
    }
    
    /**
     * Indica se o método utiliza grupos de comitê
     * 
     * @return bool
     */
    public function useCommitteeGroups(): bool {
        return true;
    }

    /**
     * Indica se o método avalia a própria inscrição (auto-avaliação)
     * 
     * @return bool
     */
    public function evaluateSelfApplication(): bool {
        return true;
    }

    /**
     * Serializa o objeto para JSON
     * 
     * @return array
     */
    public function jsonSerialize(): array {
        return [];
    }
}
