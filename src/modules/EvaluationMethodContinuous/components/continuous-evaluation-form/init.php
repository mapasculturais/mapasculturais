<?php

use MapasCulturais\API;
use MapasCulturais\ApiQuery;
use MapasCulturais\Entities;
use MapasCulturais\i;
use OpportunityAppealPhase\AppealReview\AppealEvaluationCorrection;

$entity = $this->controller->requestedEntity;

$opportunity = $entity->opportunity;
$evaluation_configuration = $opportunity->evaluationMethodConfiguration;

$related_agents = $evaluation_configuration->relatedAgents;
$is_minerva_group = false;

foreach($related_agents as $group => $agents) {
    if($group == '@tiebreaker') {
        foreach($agents as $agent) {
            if($agent->id == $app->user->profile->id) {
                $is_minerva_group = true;
            }
        }
    }
}

if (isset($this->controller->data['user']) && $entity->opportunity->canUser("@control")) {
    $user = $app->repo("User")->find($this->controller->data['user']);
}else{
    $user = $app->user;
}

$statusList = [];
foreach($opportunity->evaluationMethod->getEvaluatorStatuses($evaluation_configuration) as $status => $label) {
    $statusList[] = ['value' => $status, 'label' => $label];
}

$needs_tiebreaker = $entity->needsTiebreaker();

$this->jsObject['config']['continuousEvaluationForm'] = [
    'statusList' => $statusList,
    'userId' => $user->id,
    'currentEvaluation' => $entity->getUserEvaluation($user),
    'needsTieBreaker' => $needs_tiebreaker,
    'isMinervaGroup' => $is_minerva_group,
    'showExternalReviews' => $evaluation_configuration->showExternalReviews,
    'evaluationMethodName' => $evaluation_configuration->name
];

if ($opportunity->isAppealPhase && $user->equals($app->user)) {
    $this->jsObject['config']['continuousEvaluationForm']['scoreCorrection'] = (new AppealEvaluationCorrection())->form($entity);
}

$thread_query = new ApiQuery(Entities\ChatThread::class, [
    '@select'    => '*',
    'objectType' => API::EQ(Entities\Registration::class),
    'type'       => API::EQ(EvaluationMethodContinuous\Module::CHAT_THREAD_TYPE),
    'objectId'   => API::EQ($entity->id),
]);

$chat_thread = $thread_query->findOne();

if (empty($chat_thread)) {
    $this->jsObject['config']['continuousEvaluationForm']['hasChatThread'] = false;
} else {
    $messages_query = new ApiQuery(Entities\ChatMessage::class, [
        '@select' => 'user',
        'thread'  => API::EQ($chat_thread['id']),
        '@order'  => 'createTimestamp DESC',
        '@limit'  => 1,
    ]);

    $last_message = $messages_query->findOne();

    $this->jsObject['config']['continuousEvaluationForm']['hasChatThread'] = true;
    $this->jsObject['config']['continuousEvaluationForm']['threadId'] = $chat_thread['id'];
    $this->jsObject['config']['continuousEvaluationForm']['lastChatMessage'] = $last_message;
}
