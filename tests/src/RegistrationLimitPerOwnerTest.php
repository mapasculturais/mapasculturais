<?php

namespace Tests;

use Closure;
use MapasCulturais\App;
use MapasCulturais\Entities\Agent;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\User;
use MapasCulturais\Request as MapasRequest;
use Tests\Abstract\TestCase;
use Tests\Builders\PhasePeriods\Open;
use Tests\Traits\AgentDirector;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RegistrationBuilder;
use Tests\Traits\RequestFactory;
use Tests\Traits\UserDirector;

/**
 * Regressão: "Limite de inscritos por agente" bloqueava todos os perfis
 * administrados pela mesma pessoa.
 *
 * Cenário: João administra os perfis da Carla, Pedro e Sandra. Com limite 1,
 * depois que João se inscrevia, a tela escondia o formulário porque somava as
 * inscrições de TODOS os agentes que ele controla, e comparava com o limite
 * de UM agente. Agora a contagem é por agente (como já fazia o backend em
 * Registration::validateOwnerLimit) e a tela compara só com o agente escolhido.
 */
class RegistrationLimitPerOwnerTest extends TestCase
{
    use AgentDirector;
    use OpportunityBuilder;
    use RegistrationBuilder;
    use RequestFactory;
    use UserDirector;

    private function componentPath(string $file): string
    {
        $relative = 'modules/Opportunities/components/opportunity-subscription/' . $file;
        foreach ([dirname(__DIR__, 2) . '/src/', dirname(__DIR__) . '/src/', '/var/www/src/'] as $base) {
            if (is_file($base . $relative)) {
                return $base . $relative;
            }
        }
        $this->fail("Arquivo não encontrado: {$relative}");
    }

    /** @return array{0: User, 1: Agent, 2: Agent, 3: Agent, 4: Agent} João, agente do João, Carla, Pedro, Sandra */
    private function createJoaoWithManagedProfiles(): array
    {
        $app = App::i();

        $joao = $this->userDirector->createUser();
        $managed = [];
        for ($i = 0; $i < 3; $i++) {
            $managed[] = $this->userDirector->createUser()->profile;
        }

        $app->disableAccessControl();
        foreach ($managed as $agent) {
            $agent->createAgentRelation($joao->profile, Agent::AGENT_RELATION_ADMIN_GROUP, has_control: true);
        }
        $app->enableAccessControl();
        $this->processPCache();

        return [$joao, $joao->profile, ...$managed];
    }

    private function createOpportunity(?int $limit_per_owner): Opportunity
    {
        $owner = $this->userDirector->createUser();
        $this->login($owner);

        $opportunity = $this->opportunityBuilder
            ->reset(owner: $owner->profile, owner_entity: $owner->profile)
            ->fillRequiredProperties()
            ->setRegistrationLimitPerOwner($limit_per_owner)
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->getInstance();

        return $opportunity->refreshed();
    }

    private function register(Opportunity $opportunity, Agent $owner, bool $send = false): Registration
    {
        $app = App::i();
        $app->disableAccessControl();

        $this->registrationBuilder->reset($opportunity, $owner)->fillRequiredProperties()->save();
        $registration = $this->registrationBuilder->getInstance();

        $app->enableAccessControl();

        return $registration;
    }

    private function newRegistrationFor(Opportunity $opportunity, Agent $owner): Registration
    {
        $registration = new Registration;
        $registration->opportunity = $opportunity;
        $registration->owner = $owner;

        return $registration;
    }

    /**
     * Executa o init.php do componente como usuário logado e devolve o que ele
     * entrega ao JS (config.opportunitySubscription).
     */
    private function runSubscriptionInit(Opportunity $opportunity, User $user): array
    {
        $app = App::i();
        $this->login($user);

        $psr = $this->requestFactory->GET('opportunity', 'single', [$opportunity->id]);
        $app->request = new MapasRequest($psr, 'opportunity', 'single', ['id' => $opportunity->id]);

        $controller = $app->controller('opportunity');
        $controller->setRequestData(['id' => $opportunity->id]);
        $controller->requestedEntity = $opportunity;

        $view = $app->view;
        $view->controller = $controller;
        $view->jsObject['config']['opportunitySubscription'] = [];

        $path = $this->componentPath('init.php');
        $run = Closure::bind(function () use ($path, $app) {
            include $path;
        }, $view, get_class($view));
        $run();

        return $view->jsObject['config']['opportunitySubscription'];
    }

    // ================= Backend (já era por agente: trava a regra) =================

    function testInscricaoDoJoaoNaoConsomeLimiteDaCarlaNoBackend()
    {
        [$joao, $joao_agent, $carla, $pedro, $sandra] = $this->createJoaoWithManagedProfiles();
        $opportunity = $this->createOpportunity(1);

        $this->assertTrue($this->newRegistrationFor($opportunity, $joao_agent)->validateOwnerLimit(), 'João ainda não se inscreveu');

        $this->register($opportunity, $joao_agent);

        $this->assertFalse($this->newRegistrationFor($opportunity, $joao_agent)->validateOwnerLimit(), 'João já atingiu o limite dele');
        foreach ([$carla, $pedro, $sandra] as $agent) {
            $this->assertTrue($this->newRegistrationFor($opportunity, $agent)->validateOwnerLimit(), "{$agent->name} não atingiu o limite");
        }
    }

    // ================= Contagem por agente (repositório) =================

    function testContagemAgrupadaPorAgente()
    {
        [$joao, $joao_agent, $carla, $pedro] = $this->createJoaoWithManagedProfiles();
        $opportunity = $this->createOpportunity(2);

        $this->register($opportunity, $joao_agent);
        $this->register($opportunity, $carla);
        $this->register($opportunity, $carla);

        $repo = App::i()->repo('Registration');
        $counts = $repo->countByOpportunityGroupedByOwner($opportunity, [$joao_agent->id, $carla->id, $pedro->id]);

        ksort($counts);
        $this->assertSame([$joao_agent->id => 1, $carla->id => 2], $counts, 'Agente sem inscrição (Pedro) fica fora do mapa');
    }

    function testContagemIgnoraAgentesForaDaListaEOutrasOportunidades()
    {
        [$joao, $joao_agent, $carla] = $this->createJoaoWithManagedProfiles();
        $opportunity = $this->createOpportunity(5);
        $other_opportunity = $this->createOpportunity(5);

        $this->register($opportunity, $joao_agent);
        $this->register($opportunity, $carla);
        $this->register($other_opportunity, $carla);

        $repo = App::i()->repo('Registration');

        $this->assertSame([$joao_agent->id => 1], $repo->countByOpportunityGroupedByOwner($opportunity, [$joao_agent->id]), 'Carla não está na lista');
        $this->assertSame([$carla->id => 1], $repo->countByOpportunityGroupedByOwner($opportunity, [$carla->id, $carla->id]), 'Ids repetidos não duplicam e a outra oportunidade não conta');
    }

    function testContagemVaziaParaListaVaziaEOportunidadeSemId()
    {
        [, $joao_agent] = $this->createJoaoWithManagedProfiles();
        $opportunity = $this->createOpportunity(1);
        $repo = App::i()->repo('Registration');

        $this->assertSame([], $repo->countByOpportunityGroupedByOwner($opportunity, []));
        $this->assertSame([], $repo->countByOpportunityGroupedByOwner(new \MapasCulturais\Entities\AgentOpportunity, [$joao_agent->id]));
    }

    function testRascunhoContaNoLimite()
    {
        [, $joao_agent] = $this->createJoaoWithManagedProfiles();
        $opportunity = $this->createOpportunity(1);

        $registration = $this->register($opportunity, $joao_agent);
        $this->assertSame(Registration::STATUS_DRAFT, $registration->status);

        $counts = App::i()->repo('Registration')->countByOpportunityGroupedByOwner($opportunity, [$joao_agent->id]);
        $this->assertSame(1, $counts[$joao_agent->id]);
    }

    // ================= O que a tela recebe (init.php) =================

    function testTelaRecebeContagemPorAgenteDoJoaoEDosAgentesQueEleAdministra()
    {
        [$joao, $joao_agent, $carla, $pedro] = $this->createJoaoWithManagedProfiles();
        $opportunity = $this->createOpportunity(1);

        $this->register($opportunity, $joao_agent);

        $config = $this->runSubscriptionInit($opportunity, $joao);
        $per_agent = (array) $config['registrationsPerAgent'];

        $this->assertSame(1, $per_agent[$joao_agent->id] ?? 0, 'João atingiu o limite');
        $this->assertSame(0, $per_agent[$carla->id] ?? 0, 'Carla não tem inscrição: deve poder se inscrever');
        $this->assertSame(0, $per_agent[$pedro->id] ?? 0, 'Pedro não tem inscrição: deve poder se inscrever');
        $this->assertArrayNotHasKey('totalRegistrationsPerUser', $config, 'Total agregado por usuário não existe mais');
    }

    function testInscricaoDaCarlaNaoBloqueiaPedroNaTela()
    {
        [$joao, $joao_agent, $carla, $pedro] = $this->createJoaoWithManagedProfiles();
        $opportunity = $this->createOpportunity(1);

        $this->register($opportunity, $carla);

        $per_agent = (array) $this->runSubscriptionInit($opportunity, $joao)['registrationsPerAgent'];

        $this->assertSame(1, $per_agent[$carla->id] ?? 0);
        $this->assertSame(0, $per_agent[$pedro->id] ?? 0);
        $this->assertSame(0, $per_agent[$joao_agent->id] ?? 0);
    }

    function testIsolamentoUsuarioSemControleNaoVeContagemDeAgenteAlheio()
    {
        [, , $carla] = $this->createJoaoWithManagedProfiles();
        $stranger = $this->userDirector->createUser();
        $opportunity = $this->createOpportunity(1);

        $this->register($opportunity, $carla);

        $per_agent = (array) $this->runSubscriptionInit($opportunity, $stranger)['registrationsPerAgent'];

        $this->assertArrayNotHasKey($carla->id, $per_agent, 'Quem não controla a Carla não recebe a contagem dela');
    }

    function testSemLimiteConfiguradoTelaAindaRecebeMapa()
    {
        [$joao, $joao_agent] = $this->createJoaoWithManagedProfiles();
        $opportunity = $this->createOpportunity(null);

        $this->register($opportunity, $joao_agent);
        $this->register($opportunity, $joao_agent);

        $per_agent = (array) $this->runSubscriptionInit($opportunity, $joao)['registrationsPerAgent'];
        $this->assertSame(2, $per_agent[$joao_agent->id]);
        $this->assertTrue($this->newRegistrationFor($opportunity, $joao_agent)->validateOwnerLimit(), 'Sem limite, sempre válido');
    }

    function testMapaVazioQuandoNaoHaInscricoes()
    {
        [$joao] = $this->createJoaoWithManagedProfiles();
        $opportunity = $this->createOpportunity(1);

        $config = $this->runSubscriptionInit($opportunity, $joao);

        $this->assertSame([], (array) $config['registrationsPerAgent']);
    }

    // ================= Front (sem infraestrutura de teste JS: checagem estática) =================

    function testScriptCompararLimiteSomenteComAgenteSelecionado()
    {
        $script = file_get_contents($this->componentPath('script.js'));

        $this->assertStringContainsString('registrationsPerAgent', $script);
        $this->assertStringContainsString('this.registrationsPerAgent[this.agent.id]', $script);
        $this->assertStringNotContainsString('totalRegistrationsPerUser', $script, 'Total agregado por usuário foi removido');
        $this->assertStringContainsString('registrationLimitPerOwner', $script);
    }

    function testTemplateNaoEscondeFormularioInteiroPeloLimitePorAgente()
    {
        $template = file_get_contents($this->componentPath('template.php'));

        $this->assertStringNotContainsString('&& !registrationLimitPerOwner"', $template, 'O seletor de agente precisa continuar visível');
        $this->assertStringContainsString(':disabled="registrationLimitPerOwner"', $template, 'Só o botão fica desativado');
        $this->assertStringContainsString("text('limite de inscrições por agente')", $template);
    }

    function testTextoDoLimitePorAgenteExiste()
    {
        $texts = file_get_contents($this->componentPath('texts.php'));

        $this->assertStringContainsString("'limite de inscrições por agente'", $texts);
    }
}
