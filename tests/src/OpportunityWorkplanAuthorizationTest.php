<?php

namespace Tests;

use MapasCulturais\App;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\User;
use OpportunityWorkplan\Entities\Delivery;
use OpportunityWorkplan\Entities\Goal;
use OpportunityWorkplan\Entities\Workplan;
use Psr\Http\Message\ServerRequestInterface;
use Tests\Abstract\TestCase;
use Tests\Builders\PhasePeriods\ConcurrentEndingAfter;
use Tests\Builders\PhasePeriods\Open;
use Tests\Enums\EvaluationMethods;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RegistrationDirector;
use Tests\Traits\RequestFactory;
use Tests\Traits\UserDirector;

/**
 * Regressão de segurança: as rotas /workplan só exigiam login. Qualquer usuário
 * autenticado lia, alterava e apagava o plano de trabalho da inscrição de outra pessoa,
 * inclusive depois do envio. Agora a permissão é verificada na inscrição dona do plano.
 *
 * Execução:
 * docker compose -f tests/docker-compose.yml run mapas phpunit /var/www/tests/OpportunityWorkplanAuthorizationTest.php
 */
class OpportunityWorkplanAuthorizationTest extends TestCase
{
    use OpportunityBuilder,
        RegistrationDirector,
        RequestFactory,
        UserDirector;

    private User $manager;
    private User $applicant;
    private User $outsider;

    private int $registrationId;
    private int $goalId;
    private int $deliveryId;

    protected function tearDown(): void
    {
        $this->resetModuleFlags('Support', ['inTransaction', 'grantedCoarse', 'supportHasControl']);
        $this->resetModuleFlags('RegistrationFieldTypes', ['inEditableTransaction', 'grantedCoarse']);

        parent::tearDown();
    }

    // =================== CENÁRIO ===================

    /**
     * Edital com plano de trabalho habilitado, aberto a inscrições, e uma inscrição
     * rascunho do proponente com um plano de 1 meta e 1 entrega.
     */
    private function createScenario(): void
    {
        $this->manager = $this->userDirector->createUser();
        $this->applicant = $this->userDirector->createUser();
        $this->outsider = $this->userDirector->createUser();

        $this->login($this->manager);

        $project = new \MapasCulturais\Entities\Project;
        $project->name = 'Projeto Teste Plano de Trabalho';
        $project->shortDescription = 'Teste';
        $project->type = 1;
        $project->owner = $this->manager->profile;
        $project->save(true);

        $this->opportunityBuilder
            ->reset(owner: $this->manager->profile, owner_entity: $project)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done();

        $opportunity = $this->opportunityBuilder->getInstance();
        $opportunity->enableWorkplan = true;
        $opportunity->workplan_deliveryReportTheDeliveriesLinkedToTheGoals = true;
        $opportunity->save(true);

        $registration = $this->newRegistration($opportunity, $this->applicant);

        $this->registrationId = $registration->id;

        $this->app->disableAccessControl();
        $workplan = new Workplan;
        $workplan->registration = $registration;
        $workplan->owner = $this->applicant->profile;
        $workplan->projectDuration = 12;
        $workplan->save(true);

        $goal = new Goal;
        $goal->workplan = $workplan;
        $goal->owner = $this->applicant->profile;
        $goal->monthInitial = 1;
        $goal->monthEnd = 6;
        $goal->title = 'Meta original';
        $goal->description = 'Texto reservado';
        $goal->save(true);

        $delivery = new Delivery;
        $delivery->goal = $goal;
        $delivery->owner = $this->applicant->profile;
        $delivery->name = 'Entrega original';
        $delivery->description = 'Descrição';
        $delivery->typeDelivery = 'Outro';
        $delivery->save(true);
        $this->app->enableAccessControl();

        $this->goalId = $goal->id;
        $this->deliveryId = $delivery->id;

        $this->processPCache();
    }

    /**
     * Cria uma inscrição rascunho para o usuário (criar exige estar logado como o dono).
     */
    private function newRegistration(\MapasCulturais\Entities\Opportunity $opportunity, User $owner, array $properties = []): Registration
    {
        $this->app->disableAccessControl();

        $registration = new Registration;
        $registration->opportunity = $opportunity;
        $registration->owner = $owner->profile;
        foreach ($properties as $name => $value) {
            $registration->$name = $value;
        }
        $registration->save(true);

        $this->app->enableAccessControl();

        return $registration;
    }

    /**
     * Marca a inscrição como enviada, direto no banco, para simular o pós-envio.
     */
    private function markRegistrationAsSent(): void
    {
        $this->app->em->getConnection()->executeStatement(
            'UPDATE registration SET status = :status, sent_timestamp = now() WHERE id = :id',
            ['status' => Registration::STATUS_SENT, 'id' => $this->registrationId]
        );
        $this->app->em->clear();
        $this->processPCache();
    }

    /**
     * Cria uma fase de monitoramento (prestação de informações) e a inscrição de
     * monitoramento de outra pessoa, com o mesmo número da inscrição original.
     */
    private function createMonitoringRegistration(User $monitoring_owner): Registration
    {
        $this->login($this->manager);

        $first_registration = $this->app->repo(Registration::class)->find($this->registrationId);
        $first_phase = $first_registration->opportunity;

        $class = $first_phase->specializedClassName;
        $phase = new $class;
        $phase->name = 'Fase de Monitoramento';
        $phase->shortDescription = 'Teste';
        $phase->owner = $first_phase->owner;
        $phase->ownerEntity = $first_phase->ownerEntity;
        $phase->parent = $first_phase;
        $phase->registrationFrom = new \DateTime('now');
        $phase->registrationTo = new \DateTime('+30 days');
        $phase->isReportingPhase = true;
        $phase->includesWorkPlan = true;
        $phase->save(true);

        $monitoring = $this->newRegistration($phase, $monitoring_owner, [
            'number' => $first_registration->number,
            'firstPhase' => $first_registration,
        ]);

        $this->processPCache();

        return $monitoring;
    }

    // =================== REQUISIÇÕES ===================

    /**
     * Roda a requisição como o usuário e devolve [status HTTP, corpo decodificado].
     * Os módulos guardam estado por requisição; aqui as flags são zeradas ao final.
     */
    private function runRequest(?User $user, ServerRequestInterface $request): array
    {
        $app = App::i();
        $app->reset();
        $app->em->clear();
        $app->auth->authenticatedUser = $user ? $app->repo('User')->find($user->id) : null;

        $conn = $app->em->getConnection();
        $transaction_level = $conn->getTransactionNestingLevel();

        $body = null;
        try {
            $app->run($request, false);
            $status = $app->response->getStatusCode();
            $body = json_decode((string) $app->response->getBody(), true);
        } catch (\Throwable $e) {
            $status = 500;
        }

        while ($conn->getTransactionNestingLevel() > $transaction_level) {
            $conn->rollBack();
        }
        while ($conn->getTransactionNestingLevel() < $transaction_level) {
            $conn->beginTransaction();
        }

        if (!$app->em->isOpen()) {
            $closed = new \ReflectionProperty(\Doctrine\ORM\EntityManager::class, 'closed');
            $closed->setAccessible(true);
            $closed->setValue($app->em, false);
        }
        $app->em->clear();

        while (!$app->isAccessControlEnabled()) {
            $app->enableAccessControl();
        }

        $this->resetModuleFlags('Support', ['inTransaction', 'grantedCoarse', 'supportHasControl']);
        $this->resetModuleFlags('RegistrationFieldTypes', ['inEditableTransaction', 'grantedCoarse']);

        return [$status, $body];
    }

    private function resetModuleFlags(string $module_name, array $properties): void
    {
        $module = App::i()->modules[$module_name] ?? null;
        if (!$module) {
            return;
        }

        \Closure::bind(function () use ($properties) {
            foreach ($properties as $property) {
                $this->$property = false;
            }
        }, $module, get_class($module))();
    }

    private function getWorkplan(?User $user, ?int $registration_id = null): array
    {
        return $this->runRequest($user, $this->requestFactory->GET('workplan', 'index', [$registration_id ?? $this->registrationId]));
    }

    private function saveWorkplan(?User $user, array $workplan, ?int $registration_id = null): array
    {
        return $this->runRequest($user, $this->requestFactory->POST('workplan', 'save', payload: [
            'registrationId' => $registration_id ?? $this->registrationId,
            'workplan' => $workplan,
        ]));
    }

    private function deleteGoal(?User $user, int $id): array
    {
        return $this->runRequest($user, $this->requestFactory->DELETE('workplan', 'goal', query_params: ['id' => $id]));
    }

    private function deleteDelivery(?User $user, int $id): array
    {
        return $this->runRequest($user, $this->requestFactory->DELETE('workplan', 'delivery', query_params: ['id' => $id]));
    }

    /** Payload que altera a meta e a entrega do cenário. */
    private function tamperingPayload(string $title = 'ALTERADA'): array
    {
        return [
            'projectDuration' => 1,
            'goals' => [[
                'id' => $this->goalId,
                'title' => $title,
                'description' => $title,
                'deliveries' => [[
                    'id' => $this->deliveryId,
                    'name' => $title,
                    'totalBudget' => '1.00',
                ]],
            ]],
        ];
    }

    private function assertPermissionDenied(int $status, string $message = ''): void
    {
        $this->assertContains($status, [401, 403], $message ?: "Esperava 401/403, veio {$status}");
    }

    private function assertWorkplanUntouched(): void
    {
        $app = App::i();
        $app->em->clear();

        $goal = $app->repo(Goal::class)->find($this->goalId);
        $delivery = $app->repo(Delivery::class)->find($this->deliveryId);

        $this->assertNotNull($goal, 'A meta não pode ter sido apagada');
        $this->assertNotNull($delivery, 'A entrega não pode ter sido apagada');
        $this->assertSame('Meta original', $goal->title);
        $this->assertSame('Entrega original', $delivery->name);
        $this->assertSame(12, (int) $goal->workplan->projectDuration);
    }

    // =================== LEITURA (GET /workplan/<id>) ===================

    public function testOutsiderCannotReadWorkplan(): void
    {
        $this->createScenario();

        [$status, $body] = $this->getWorkplan($this->outsider);

        $this->assertPermissionDenied($status);
        $this->assertArrayNotHasKey('workplan', (array) $body, 'Não pode vazar o plano a quem não tem acesso');
    }

    public function testGuestCannotReadWorkplan(): void
    {
        $this->createScenario();

        [$status] = $this->getWorkplan(null);

        $this->assertNotSame(200, $status);
    }

    public function testRegistrationOwnerCanReadWorkplan(): void
    {
        $this->createScenario();

        [$status, $body] = $this->getWorkplan($this->applicant);

        $this->assertSame(200, $status);
        $this->assertSame('Meta original', $body['workplan']['goals'][0]['title']);
    }

    public function testOpportunityManagerCanReadWorkplan(): void
    {
        $this->createScenario();

        [$status, $body] = $this->getWorkplan($this->manager);

        $this->assertSame(200, $status);
        $this->assertNotNull($body['workplan']);
    }

    public function testOutsiderCannotReadWorkplanAfterSending(): void
    {
        $this->createScenario();
        $this->markRegistrationAsSent();

        [$status] = $this->getWorkplan($this->outsider);

        $this->assertPermissionDenied($status);
    }

    public function testReadingWorkplanOfMissingRegistrationReturnsNotFound(): void
    {
        $this->createScenario();

        [$status] = $this->getWorkplan($this->applicant, 2147483000);

        $this->assertSame(404, $status);
    }

    // =================== GRAVAÇÃO (POST /workplan/save) ===================

    public function testOutsiderCannotChangeWorkplan(): void
    {
        $this->createScenario();

        [$status] = $this->saveWorkplan($this->outsider, $this->tamperingPayload());

        $this->assertPermissionDenied($status);
        $this->assertWorkplanUntouched();
    }

    public function testOutsiderCannotChangeWorkplanAfterSending(): void
    {
        $this->createScenario();
        $this->markRegistrationAsSent();

        [$status] = $this->saveWorkplan($this->outsider, $this->tamperingPayload());

        $this->assertPermissionDenied($status);
        $this->assertWorkplanUntouched();
    }

    public function testGuestCannotChangeWorkplan(): void
    {
        $this->createScenario();

        [$status] = $this->saveWorkplan(null, $this->tamperingPayload());

        $this->assertNotSame(200, $status);
        $this->assertWorkplanUntouched();
    }

    public function testRegistrationOwnerCanChangeWorkplanWhileDraft(): void
    {
        $this->createScenario();

        [$status, $body] = $this->saveWorkplan($this->applicant, $this->tamperingPayload('NOVA META'));

        $this->assertSame(200, $status, json_encode($body));
        $this->assertSame('NOVA META', $body['workplan']['goals'][0]['title']);

        App::i()->em->clear();
        $this->assertSame('NOVA META', App::i()->repo(Goal::class)->find($this->goalId)->title);
    }

    public function testRegistrationOwnerCanCreateGoalWhileDraft(): void
    {
        $this->createScenario();

        [$status, $body] = $this->saveWorkplan($this->applicant, [
            'projectDuration' => 12,
            'goals' => [[
                'title' => 'Meta nova',
                'description' => 'x',
                'deliveries' => [['name' => 'Entrega nova', 'description' => 'y', 'typeDelivery' => 'Outro']],
            ]],
        ]);

        $this->assertSame(200, $status, json_encode($body));
        $titles = array_column($body['workplan']['goals'], 'title');
        $this->assertContains('Meta nova', $titles);
    }

    public function testRegistrationOwnerCannotChangeWorkplanAfterSending(): void
    {
        $this->createScenario();
        $this->markRegistrationAsSent();

        [$status] = $this->saveWorkplan($this->applicant, $this->tamperingPayload());

        $this->assertPermissionDenied($status);
        $this->assertWorkplanUntouched();
    }

    public function testSavingWithoutRegistrationIdReturnsNotFound(): void
    {
        $this->createScenario();

        [$status] = $this->runRequest($this->applicant, $this->requestFactory->POST('workplan', 'save', payload: [
            'workplan' => $this->tamperingPayload(),
        ]));

        $this->assertSame(404, $status);
        $this->assertWorkplanUntouched();
    }

    public function testSavingForMissingRegistrationReturnsNotFound(): void
    {
        $this->createScenario();

        [$status] = $this->saveWorkplan($this->applicant, $this->tamperingPayload(), 2147483000);

        $this->assertSame(404, $status);
        $this->assertWorkplanUntouched();
    }

    // =================== EXCLUSÃO (DELETE goal / delivery) ===================

    public function testOutsiderCannotDeleteGoal(): void
    {
        $this->createScenario();

        [$status] = $this->deleteGoal($this->outsider, $this->goalId);

        $this->assertPermissionDenied($status);
        $this->assertWorkplanUntouched();
    }

    public function testOutsiderCannotDeleteDelivery(): void
    {
        $this->createScenario();

        [$status] = $this->deleteDelivery($this->outsider, $this->deliveryId);

        $this->assertPermissionDenied($status);
        $this->assertWorkplanUntouched();
    }

    public function testRegistrationOwnerCannotDeleteGoalAfterSending(): void
    {
        $this->createScenario();
        $this->markRegistrationAsSent();

        [$status] = $this->deleteGoal($this->applicant, $this->goalId);

        $this->assertPermissionDenied($status);
        $this->assertWorkplanUntouched();
    }

    public function testRegistrationOwnerCannotDeleteDeliveryAfterSending(): void
    {
        $this->createScenario();
        $this->markRegistrationAsSent();

        [$status] = $this->deleteDelivery($this->applicant, $this->deliveryId);

        $this->assertPermissionDenied($status);
        $this->assertWorkplanUntouched();
    }

    public function testRegistrationOwnerCanDeleteDeliveryWhileDraft(): void
    {
        $this->createScenario();

        [$status] = $this->deleteDelivery($this->applicant, $this->deliveryId);

        $this->assertSame(200, $status);
        App::i()->em->clear();
        $this->assertNull(App::i()->repo(Delivery::class)->find($this->deliveryId));
        $this->assertNotNull(App::i()->repo(Goal::class)->find($this->goalId));
    }

    public function testRegistrationOwnerCanDeleteGoalWhileDraft(): void
    {
        $this->createScenario();

        [$status] = $this->deleteGoal($this->applicant, $this->goalId);

        $this->assertSame(200, $status);
        App::i()->em->clear();
        $this->assertNull(App::i()->repo(Goal::class)->find($this->goalId));
    }

    public function testDeletingMissingGoalChangesNothing(): void
    {
        $this->createScenario();

        [$status, $body] = $this->deleteGoal($this->applicant, 2147483000);

        // Comportamento antigo mantido: id inexistente responde vazio, sem apagar nada
        $this->assertNotTrue($body);
        $this->assertWorkplanUntouched();
    }

    // =================== ISOLAMENTO ENTRE INSCRIÇÕES ===================

    /**
     * O dono de outra inscrição não pode puxar a meta (e a entrega) de uma inscrição
     * alheia para o próprio plano mandando só o id.
     */
    public function testCannotMoveGoalFromAnotherRegistrationIntoOwnWorkplan(): void
    {
        $this->createScenario();

        $attacker = $this->userDirector->createUser();
        $attacker_registration = $this->newRegistration($this->app->repo(Registration::class)->find($this->registrationId)->opportunity, $attacker);
        $this->processPCache();

        [$status] = $this->saveWorkplan($attacker, [
            'projectDuration' => 6,
            'goals' => [['id' => $this->goalId, 'title' => 'ROUBADA', 'deliveries' => []]],
        ], $attacker_registration->id);

        $this->assertSame(400, $status);
        $this->assertWorkplanUntouched();

        App::i()->em->clear();
        $this->assertSame($this->registrationId, App::i()->repo(Goal::class)->find($this->goalId)->workplan->registration->id);
    }

    public function testCannotMoveDeliveryFromAnotherRegistrationIntoOwnWorkplan(): void
    {
        $this->createScenario();

        $attacker = $this->userDirector->createUser();
        $attacker_registration = $this->newRegistration($this->app->repo(Registration::class)->find($this->registrationId)->opportunity, $attacker);
        $this->processPCache();

        [$status] = $this->saveWorkplan($attacker, [
            'projectDuration' => 6,
            'goals' => [['title' => 'Meta do atacante', 'deliveries' => [['id' => $this->deliveryId, 'name' => 'ROUBADA']]]],
        ], $attacker_registration->id);

        $this->assertSame(400, $status);
        $this->assertWorkplanUntouched();
    }

    public function testUnknownGoalIdIsRejected(): void
    {
        $this->createScenario();

        [$status] = $this->saveWorkplan($this->applicant, [
            'projectDuration' => 12,
            'goals' => [['id' => 2147483000, 'title' => 'Fantasma', 'deliveries' => []]],
        ]);

        $this->assertSame(400, $status);
        $this->assertWorkplanUntouched();
    }

    // =================== FASE DE MONITORAMENTO ===================

    /**
     * Na prestação de informações, quem preenche a inscrição de monitoramento grava os
     * campos executados usando o id da inscrição da primeira fase, já enviada.
     */
    public function testMonitoringRegistrationOwnerCanReadAndChangeWorkplanAfterSending(): void
    {
        $this->createScenario();
        $this->markRegistrationAsSent();

        $monitoring_owner = $this->userDirector->createUser();
        $this->createMonitoringRegistration($monitoring_owner);

        [$read_status, $body] = $this->getWorkplan($monitoring_owner);
        $this->assertSame(200, $read_status);
        $this->assertSame('Meta original', $body['workplan']['goals'][0]['title']);

        [$save_status, $save_body] = $this->saveWorkplan($monitoring_owner, [
            'projectDuration' => 12,
            'goals' => [[
                'id' => $this->goalId,
                'title' => 'Meta original',
                'description' => 'Texto reservado',
                'deliveries' => [['id' => $this->deliveryId, 'name' => 'Entrega original', 'executedTotalBudget' => '5.00']],
            ]],
        ]);
        $this->assertSame(200, $save_status, json_encode($save_body));
    }

    public function testOutsiderStillCannotAccessWorkplanWhenThereIsAMonitoringPhase(): void
    {
        $this->createScenario();
        $this->markRegistrationAsSent();
        $this->createMonitoringRegistration($this->userDirector->createUser());

        [$read_status] = $this->getWorkplan($this->outsider);
        $this->assertPermissionDenied($read_status);

        [$save_status] = $this->saveWorkplan($this->outsider, $this->tamperingPayload());
        $this->assertPermissionDenied($save_status);

        [$delete_status] = $this->deleteGoal($this->outsider, $this->goalId);
        $this->assertPermissionDenied($delete_status);

        $this->assertWorkplanUntouched();
    }

    public function testMonitoringRegistrationOwnerOfAnotherApplicantCannotTouchThisWorkplan(): void
    {
        $this->createScenario();
        $this->markRegistrationAsSent();

        // Monitoramento da inscrição de OUTRA pessoa, de outro número
        $other_owner = $this->userDirector->createUser();
        $this->newRegistration($this->app->repo(Registration::class)->find($this->registrationId)->opportunity, $other_owner);
        $this->processPCache();

        [$status] = $this->saveWorkplan($other_owner, $this->tamperingPayload());

        $this->assertPermissionDenied($status);
        $this->assertWorkplanUntouched();
    }

    // =================== AVALIADOR ===================

    /**
     * Quem avalia a inscrição lê o plano (a tela de avaliação carrega o plano por esta
     * rota). O avaliador da comissão que NÃO recebeu a inscrição continua sem acesso.
     */
    public function testAssignedValuerCanReadWorkplanButUnassignedValuerCannot(): void
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $opportunity = $this->opportunityBuilder
            ->reset(owner: $admin->profile, owner_entity: $admin->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->addEvaluationPhase(EvaluationMethods::simple)
                ->setEvaluationPeriod(new ConcurrentEndingAfter)
                ->setCommitteeValuersPerRegistration('committee 1', 1)
                ->save()
                ->addValuers(2, 'committee 1')
                ->done()
            ->getInstance();

        $opportunity->enableWorkplan = true;
        $opportunity->save(true);

        $registration = $this->registrationDirector->createSentRegistration($opportunity, data: []);

        $this->app->disableAccessControl();
        $workplan = new Workplan;
        $workplan->registration = $registration;
        $workplan->owner = $registration->owner;
        $workplan->projectDuration = 12;
        $workplan->save(true);
        $goal = new Goal;
        $goal->workplan = $workplan;
        $goal->owner = $registration->owner;
        $goal->title = 'Meta do avaliador';
        $goal->save(true);
        $this->app->enableAccessControl();

        $opportunity->evaluationMethodConfiguration->redistributeCommitteeRegistrations();
        $registration = $registration->refreshed();
        $registration_id = $registration->id;
        $this->processPCache();

        $assigned_user_id = array_keys($registration->valuers)[0];
        $assigned = null;
        $unassigned = null;
        foreach ($opportunity->evaluationMethodConfiguration->relatedAgents['committee 1'] as $relation) {
            if ($relation->user->id == $assigned_user_id) {
                $assigned = $relation->user->refreshed();
            } else {
                $unassigned = $relation->user->refreshed();
            }
        }
        $this->assertNotNull($assigned, 'Cenário: avaliador atribuído');
        $this->assertNotNull($unassigned, 'Cenário: avaliador não atribuído');

        [$status, $body] = $this->getWorkplan($assigned, $registration_id);
        $this->assertSame(200, $status);
        $this->assertSame('Meta do avaliador', $body['workplan']['goals'][0]['title']);

        [$status] = $this->getWorkplan($unassigned, $registration_id);
        $this->assertPermissionDenied($status);

        // O avaliador lê, mas não altera o plano
        [$status] = $this->saveWorkplan($assigned, ['projectDuration' => 1], $registration_id);
        $this->assertPermissionDenied($status);
    }

    // =================== CONTROLLER delivery (/delivery/single/<id>) ===================
    // Segundo caminho para as mesmas entregas. A leitura seguia a regra padrão
    // (status > 0 libera para todos, até sem login) e o dono alterava e apagava
    // a entrega mesmo depois de enviar a inscrição.

    private function setDeliveryStatus(int $status): void
    {
        $this->app->em->getConnection()->executeStatement(
            'UPDATE registration_workplan_goal_delivery SET status = :status WHERE id = :id',
            ['status' => $status, 'id' => $this->deliveryId]
        );
        $this->app->em->clear();
    }

    private function deliveryRequest(?User $user, string $method, array $payload = []): array
    {
        $request = new \Laminas\Diactoros\ServerRequest(
            method: $method,
            uri: "/delivery/single/{$this->deliveryId}",
            headers: ['X-Requested-With' => 'XMLHttpRequest'],
            parsedBody: $payload ?: null,
        );

        return $this->runRequest($user, $request);
    }

    private function assertDeliveryNotLeaked(array $response, string $who): void
    {
        [$status, $body] = $response;
        $this->assertNotSame(200, $status, "{$who} não pode ler a entrega");
        $this->assertStringNotContainsString('Entrega original', (string) json_encode($body));
    }

    public function testGuestCannotReadDeliveryInAnyStatus(): void
    {
        $this->createScenario();
        $this->markRegistrationAsSent();

        foreach ([Delivery::STATUS_SCHEDULED, Delivery::STATUS_IN_PROGRESS, Delivery::STATUS_OVERDUE, Delivery::STATUS_CANCELED, Delivery::STATUS_COMPLETED] as $delivery_status) {
            $this->setDeliveryStatus($delivery_status);
            $this->assertDeliveryNotLeaked($this->deliveryRequest(null, 'GET'), "Visitante (status {$delivery_status})");
        }
    }

    public function testOutsiderCannotReadDeliveryInAnyStatus(): void
    {
        $this->createScenario();
        $this->markRegistrationAsSent();

        foreach ([Delivery::STATUS_SCHEDULED, Delivery::STATUS_IN_PROGRESS, Delivery::STATUS_COMPLETED] as $delivery_status) {
            $this->setDeliveryStatus($delivery_status);
            $this->assertDeliveryNotLeaked($this->deliveryRequest($this->outsider, 'GET'), "Usuário sem relação (status {$delivery_status})");
        }
    }

    public function testOwnerAndManagerCanReadDelivery(): void
    {
        $this->createScenario();
        $this->markRegistrationAsSent();
        $this->setDeliveryStatus(Delivery::STATUS_IN_PROGRESS);

        foreach (['dono' => $this->applicant, 'gestor' => $this->manager] as $who => $user) {
            [$status, $body] = $this->deliveryRequest($user, 'GET');
            $this->assertSame(200, $status, "O {$who} deve ler a entrega");
            $this->assertSame('Entrega original', $body['name']);
        }
    }

    public function testOutsiderCannotChangeOrDeleteDeliveryThroughDeliveryController(): void
    {
        $this->createScenario();

        [$patch_status] = $this->deliveryRequest($this->outsider, 'PATCH', ['name' => 'ALTERADA']);
        $this->assertPermissionDenied($patch_status);

        [$delete_status] = $this->deliveryRequest($this->outsider, 'DELETE');
        $this->assertPermissionDenied($delete_status);

        $this->assertWorkplanUntouched();
    }

    public function testOwnerCannotChangeDeliveryThroughDeliveryControllerAfterSending(): void
    {
        $this->createScenario();
        $this->markRegistrationAsSent();

        [$status] = $this->deliveryRequest($this->applicant, 'PATCH', ['name' => 'ALTERADA APOS ENVIO']);

        $this->assertPermissionDenied($status);
        $this->assertWorkplanUntouched();
    }

    public function testOwnerCannotDeleteDeliveryThroughDeliveryControllerAfterSending(): void
    {
        $this->createScenario();
        $this->markRegistrationAsSent();

        [$status] = $this->deliveryRequest($this->applicant, 'DELETE');

        $this->assertPermissionDenied($status);
        $this->assertWorkplanUntouched();
    }

    public function testOwnerCanChangeDeliveryThroughDeliveryControllerWhileDraft(): void
    {
        $this->createScenario();

        [$status, $body] = $this->deliveryRequest($this->applicant, 'PATCH', ['name' => 'NOVO NOME']);

        $this->assertSame(200, $status, json_encode($body));
        App::i()->em->clear();
        $this->assertSame('NOVO NOME', App::i()->repo(Delivery::class)->find($this->deliveryId)->name);
    }

    /**
     * Quem preenche o monitoramento envia arquivos de evidência pelo controller
     * delivery, que exige "modify" na entrega. Isso precisa continuar funcionando.
     */
    public function testMonitoringRegistrationOwnerCanModifyDeliveryAfterSending(): void
    {
        $this->createScenario();
        $this->markRegistrationAsSent();
        $monitoring_owner = $this->userDirector->createUser();
        $this->createMonitoringRegistration($monitoring_owner);

        [$status, $body] = $this->deliveryRequest($monitoring_owner, 'PATCH', ['name' => 'Entrega original']);
        $this->assertSame(200, $status, json_encode($body));

        [$read_status] = $this->deliveryRequest($monitoring_owner, 'GET');
        $this->assertSame(200, $read_status);
    }

    public function testCreatingDeliveryRequiresModifyOnRegistration(): void
    {
        $this->createScenario();
        $app = App::i();

        $build = function (User $user): Delivery {
            $app = App::i();
            $app->em->clear();
            $this->login($app->repo('User')->find($user->id));
            $delivery = new Delivery;
            $delivery->goal = $app->repo(Goal::class)->find($this->goalId);
            $delivery->owner = $app->user->profile;
            return $delivery;
        };

        $this->assertFalse($build($this->outsider)->canUser('create'), 'Usuário sem relação não cria entrega no plano alheio');
        $this->assertTrue($build($this->applicant)->canUser('create'), 'Dono cria entrega enquanto rascunho');

        $this->markRegistrationAsSent();
        $this->assertFalse($build($this->applicant)->canUser('create'), 'Dono não cria entrega depois do envio');

        $orphan = $build($this->applicant);
        $orphan->goal = null;
        $this->assertFalse($orphan->canUser('create'), 'Entrega sem meta não tem inscrição de onde herdar permissão');
    }
}
