<?php
/* Get agents from logged user */
$queryAgents = new MapasCulturais\ApiQuery(MapasCulturais\Entities\Agent::class, [
    '@select' => 'id,name,files.avatar', 
    '@permissions' => '@control', 
    '@limit' => '2',
    'type' => 'EQ(1)',
]);
$this->jsObject['config']['opportunitySubscription']['agents'] = $queryAgents->getFindResult();

/* Get all registrations */
$totalRegistrations = $this->controller->requestedEntity->totalRegistrations;
$this->jsObject['config']['opportunitySubscription']['totalRegistrations'] = $totalRegistrations;

/* Get registrations per agent (limit "por agente" is checked against the selected agent) */
$queryUser_params = [
    '@select' => 'id',
    'type' => 'EQ(1)',
];
if ($app->user->is('admin')) {
    $queryUser_params['user'] = 'EQ(@me)';
} else {
    $queryUser_params['@permissions'] = '@control';
}
$queryUser = new MapasCulturais\ApiQuery(MapasCulturais\Entities\Agent::class, $queryUser_params);
$controlledAgentIds = array_map(fn($agent) => (int) $agent['id'], $queryUser->getFindResult());
$registrationsPerAgent = $app->repo('Registration')->countByOpportunityGroupedByOwner($this->controller->requestedEntity, $controlledAgentIds);
$this->jsObject['config']['opportunitySubscription']['registrationsPerAgent'] = (object) $registrationsPerAgent;
