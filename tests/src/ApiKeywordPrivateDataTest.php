<?php

namespace Tests;

use MapasCulturais\ApiQuery;
use MapasCulturais\App;
use MapasCulturais\Entities\Agent;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\User;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\Factory\UriFactory;
use Slim\Psr7\Headers;
use Slim\Psr7\Request;
use Tests\Abstract\TestCase;
use Tests\Builders\PhasePeriods\ConcurrentEndingAfter;
use Tests\Builders\PhasePeriods\Open;
use Tests\Enums\EvaluationMethods;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RegistrationDirector;
use Tests\Traits\UserDirector;

/**
 * A busca por palavra-chave das inscrições só compara dados privados do proponente (e-mail, nome completo
 * e documento) para quem pode ver esses dados. Para os demais ela não pode confirmar o que está oculto.
 */
class ApiKeywordPrivateDataTest extends TestCase
{
    use OpportunityBuilder,
        RegistrationDirector,
        UserDirector;

    private const PRIVATE_KEYWORDS = [
        'maria.secreta@vitima.test',
        'maria.s%@',
        'Maria Proponente da S',
        '529.982.247-25',
        '52998224725',
    ];

    private User $manager;
    private User $valuer;
    private Opportunity $opportunity;
    private Registration $registration;

    private function createScenario(): void
    {
        $app = App::i();
        $this->manager = $this->userDirector->createUser();
        $this->login($this->manager);

        $app->disableAccessControl();
        $this->opportunity = $this->opportunityBuilder
            ->reset(owner: $this->manager->profile, owner_entity: $this->manager->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->addEvaluationPhase(EvaluationMethods::simple)
                ->setEvaluationPeriod(new ConcurrentEndingAfter)
                ->setCommitteeValuersPerRegistration('committee 1', 1)
                ->save()
                ->addValuers(1, 'committee 1')
                ->done()
            ->getInstance();

        $this->registration = $this->registrationDirector->createSentRegistration($this->opportunity, data: []);
        $owner = $this->registration->owner;
        $owner->name = 'Nome Publico';
        $owner->emailPrivado = 'maria.secreta@vitima.test';
        $owner->nomeCompleto = 'Maria Proponente da Silva';
        $owner->cpf = '529.982.247-25';
        $owner->save(true);

        $this->opportunity->evaluationMethodConfiguration->redistributeCommitteeRegistrations();
        $app->enableAccessControl();
        $this->processPCache();

        $this->registration = $this->registration->refreshed();
        $this->opportunity = $this->opportunity->refreshed();
        $valuer_id = array_keys($this->registration->valuers)[0];
        $this->valuer = $app->repo('User')->find($valuer_id);
    }

    private function showAgentsSummaryToValuers(bool $visible): void
    {
        $app = App::i();
        $app->disableAccessControl();
        $this->opportunity->avaliableEvaluationFields = ['agentsSummary' => $visible ? 'true' : 'false'];
        $this->opportunity->save(true);
        $app->enableAccessControl();
    }

    private function find(string $keyword, array $params = []): array
    {
        return array_column((new ApiQuery(Registration::class, ['@select' => 'id', '@keyword' => $keyword] + $params))->find(), 'id');
    }

    private function getFromApi(string $path, array $params): array
    {
        $app = App::i();
        $app->reset();
        $uri = (new UriFactory)->createUri("http://localhost/api/{$path}?" . http_build_query($params));

        // a API registra hooks durante a requisição, que não podem valer para as próximas do mesmo teste
        $hooks = $app->hooks;
        $app->hooks = clone $hooks;
        try {
            $app->run(new Request('GET', $uri, new Headers, [], [], (new StreamFactory)->createStream('')), false);
        } finally {
            $app->hooks = $hooks;
        }

        $this->assertEquals(200, $app->response->getStatusCode(), $path);

        return json_decode((string) $app->response->getBody(), true);
    }

    private function findEvaluations(string $keyword, array $params = []): array
    {
        return array_column(array_column($this->getFromApi('opportunity/findEvaluations', [
            '@opportunity' => $this->opportunity->id,
            'registration:@select' => 'id',
            'registration:@keyword' => $keyword,
        ] + $params), 'registration'), 'id');
    }

    private function findRegistrations(string $keyword): array
    {
        return array_column($this->getFromApi('opportunity/findRegistrations', [
            '@opportunity' => $this->opportunity->id,
            '@select' => 'id',
            '@keyword' => $keyword,
        ]), 'id');
    }

    private function assertFindsByPrivateData(string $who): void
    {
        foreach (self::PRIVATE_KEYWORDS as $keyword) {
            $this->assertContains($this->registration->id, $this->find($keyword), "{$who}: {$keyword}");
        }
        $this->assertSame([], $this->find('Maria Proponente da X'), $who);
    }

    private function assertDoesNotFindByPrivateData(string $who): void
    {
        foreach (self::PRIVATE_KEYWORDS as $keyword) {
            $this->assertSame([], $this->find($keyword), "{$who}: {$keyword}");
        }
    }

    function testValuerCannotConfirmHiddenPrivateData()
    {
        $this->createScenario();
        $this->showAgentsSummaryToValuers(false);
        $this->login($this->valuer);

        $this->assertDoesNotFindByPrivateData('avaliador');
        foreach (self::PRIVATE_KEYWORDS as $keyword) {
            $this->assertSame([], $this->findEvaluations($keyword), "findEvaluations: {$keyword}");
            $this->assertSame([], $this->findRegistrations($keyword), "findRegistrations: {$keyword}");
        }
    }

    function testValuerKeepsSearchingByVisibleData()
    {
        $this->createScenario();
        $this->showAgentsSummaryToValuers(false);
        $this->login($this->valuer);

        foreach ([$this->registration->number, 'Nome Publico', 'nome%publico'] as $keyword) {
            $this->assertSame([$this->registration->id], $this->find($keyword), $keyword);
            $this->assertSame([$this->registration->id], $this->findEvaluations($keyword), "findEvaluations: {$keyword}");
        }
    }

    function testValuerWithAccessToAgentsSummaryKeepsSearchingByPrivateData()
    {
        $this->createScenario();
        $this->showAgentsSummaryToValuers(true);
        $this->login($this->valuer);

        $this->assertFindsByPrivateData('avaliador com resumo dos agentes');
        foreach (self::PRIVATE_KEYWORDS as $keyword) {
            $this->assertSame([$this->registration->id], $this->findEvaluations($keyword), "findEvaluations: {$keyword}");
        }
    }

    function testManagerAdminsAndProponentKeepSearchingByPrivateData()
    {
        $this->createScenario();
        $this->showAgentsSummaryToValuers(false);

        $users = [
            'gestor' => $this->manager,
            'proponente' => $this->registration->owner->user,
            'admin' => $this->userDirector->createUser('admin'),
            'saasAdmin' => $this->userDirector->createUser('saasSuperAdmin'),
        ];

        foreach ($users as $who => $user) {
            $this->login($user);
            $this->assertFindsByPrivateData($who);
        }

        $this->login($this->manager);
        foreach (self::PRIVATE_KEYWORDS as $keyword) {
            $this->assertSame([$this->registration->id], $this->findEvaluations($keyword), "findEvaluations: {$keyword}");
            $this->assertSame([$this->registration->id], $this->findRegistrations($keyword), "findRegistrations: {$keyword}");
        }
    }

    /**
     * Quem acaba de receber o controle da oportunidade trabalha antes de a fila de permissões ser processada
     */
    function testNewManagerSearchesByPrivateDataBeforePermissionQueue()
    {
        $this->createScenario();
        $app = App::i();
        $new_manager = $this->userDirector->createUser();

        $app->disableAccessControl();
        $this->opportunity->createAgentRelation($new_manager->profile, Agent::AGENT_RELATION_ADMIN_GROUP, has_control: true, save: true, flush: true);
        $app->enableAccessControl();
        $this->opportunity->refreshed()->enqueueToPCacheRecreation([$new_manager]);
        $this->registration->refreshed()->enqueueToPCacheRecreation([$new_manager]);
        $this->processPCache();

        $this->login($new_manager);
        foreach (self::PRIVATE_KEYWORDS as $keyword) {
            $this->assertSame([$this->registration->id], $this->findRegistrations($keyword), $keyword);
        }
    }

    function testSupportUserKeepsSearchingByPrivateData()
    {
        $this->createScenario();
        $app = App::i();
        $support = $this->userDirector->createUser();

        $app->disableAccessControl();
        $this->opportunity->createAgentRelation($support->profile, \Support\Module::SUPPORT_GROUP, has_control: false, save: true, flush: true);
        $app->enableAccessControl();
        $this->registration->refreshed()->enqueueToPCacheRecreation([$support]);
        $this->processPCache();

        $this->login($support);
        $this->assertFindsByPrivateData('suporte');
    }

    function testCollectiveAdministratorKeepsSearchingByPrivateData()
    {
        $this->createScenario();
        $app = App::i();
        $collective_admin = $this->userDirector->createUser();

        $app->disableAccessControl();
        $this->registration->createAgentRelation($collective_admin->profile, 'coletivo', has_control: false, save: true, flush: true);
        $app->enableAccessControl();
        $this->registration->refreshed()->enqueueToPCacheRecreation([$collective_admin]);
        $this->processPCache();

        $this->login($collective_admin);
        $this->assertFindsByPrivateData('responsável pelo agente coletivo');
    }

    /**
     * Com o resultado publicado a lista da última fase é pública, mas os dados privados não são
     */
    function testPublishedResultsDoNotConfirmPrivateData()
    {
        $this->createScenario();
        $app = App::i();

        $last_phase_id = $this->opportunity->lastPhase->id;

        // a inscrição aprovada na última fase, com o resultado publicado
        $app->conn->executeStatement(
            'UPDATE registration SET opportunity_id = :phase, status = :status WHERE id = :id',
            ['phase' => $last_phase_id, 'status' => Registration::STATUS_APPROVED, 'id' => $this->registration->id]
        );
        $app->conn->executeStatement('UPDATE opportunity SET published_registrations = true WHERE id = :id', ['id' => $last_phase_id]);
        $common_user = $this->userDirector->createUser();
        $app->em->clear();
        $this->opportunity = $app->repo('Opportunity')->find($last_phase_id);

        foreach (['visitante' => null, 'usuário comum' => $common_user] as $who => $user) {
            $user ? $this->login($app->repo('User')->find($user->id)) : $this->logout();
            $this->assertCount(1, $this->findRegistrations('Nome Publico'), "{$who}: a lista publicada precisa ser consultável");
            foreach (self::PRIVATE_KEYWORDS as $keyword) {
                $this->assertSame([], $this->findRegistrations($keyword), "{$who}: {$keyword}");
            }
        }
    }

    function testVisitorCannotSearchUsers()
    {
        $this->createScenario();
        $app = App::i();

        foreach ([null, $this->valuer] as $user) {
            $user ? $this->login($user) : $this->logout();
            $app->reset();
            $uri = (new UriFactory)->createUri('http://localhost/api/user/find?' . http_build_query(['@select' => 'id', '@keyword' => '529.982.247-25']));
            $app->run(new Request('GET', $uri, new Headers, [], [], (new StreamFactory)->createStream('')), false);
            $body = json_decode((string) $app->response->getBody(), true);
            $this->assertTrue($body['error'] ?? false);
        }
    }
}
