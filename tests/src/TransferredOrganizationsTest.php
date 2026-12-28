<?php

namespace Tests;

use Closure;
use MapasCulturais\Entities\Agent;
use Tests\Abstract\TestCase;
use Tests\Traits\AgentDirector;
use Tests\Traits\UserDirector;

/** Organizações transferidas exibidas na edição do agente individual. */
class TransferredOrganizationsTest extends TestCase
{
    use AgentDirector,
        UserDirector;

    private const COMPONENT = 'modules/Entities/components/entity-organizations-edit/init.php';

    public function testTransferredOrganizationIsListedForPreviousOwnerOnly(): void
    {
        [$previous, $current, $other] = $this->createOwners(3);
        $organization = $this->createOrganization($previous, '2026-01-10 10:00:00');
        $this->transfer($organization, $current, '2026-03-20 10:00:00');

        $this->assertSame(
            [['orgId' => $organization->id, 'transferredAt' => '2026-03-20']],
            $this->transferredOf($previous),
            'Garantindo que o dono anterior vê a organização com a data da transferência'
        );
        $this->assertSame([], $this->transferredOf($current), 'Garantindo que o dono atual não vê a organização como transferida');
        $this->assertSame([], $this->transferredOf($other), 'Garantindo que quem nunca foi dono não vê a organização');
    }

    public function testOrganizationTransferredTwiceIsListedOnceWithLastTransfer(): void
    {
        [$previous, $current] = $this->createOwners(2);
        $organization = $this->createOrganization($previous, '2026-01-10 10:00:00');
        $this->transfer($organization, $current, '2026-02-10 10:00:00');
        $this->transfer($organization, $previous, '2026-03-10 10:00:00');

        $this->assertSame([], $this->transferredOf($previous), 'Garantindo que a organização devolvida não aparece como transferida');

        $this->transfer($organization, $current, '2026-04-10 10:00:00');

        $this->assertSame(
            [['orgId' => $organization->id, 'transferredAt' => '2026-04-10']],
            $this->transferredOf($previous),
            'Garantindo que a organização aparece uma vez, com a data da última transferência'
        );
    }

    public function testTransferredIndividualAgentIsNotListed(): void
    {
        [$previous, $current] = $this->createOwners(2);
        $agent = $this->createOrganization($previous, '2026-01-10 10:00:00');
        $this->transfer($agent, $current, '2026-03-20 10:00:00');
        $this->app->em->getConnection()->update('agent', ['type' => 1], ['id' => $agent->id]);

        $this->assertSame([], $this->transferredOf($previous), 'Garantindo que somente organizações são listadas');
    }

    public function testParentRevisionIndexExists(): void
    {
        $definition = $this->app->em->getConnection()->fetchOne(
            "SELECT indexdef FROM pg_indexes WHERE indexname = 'entity_revision_data_parent_id'"
        );

        $this->assertNotFalse($definition, 'Garantindo que o índice da busca pelo agente responsável foi criado');
        $this->assertStringContainsString("->> 'id'", $definition, 'Garantindo que o índice usa o id do agente responsável');
    }

    /** @return Agent[] */
    private function createOwners(int $count): array
    {
        return array_map(fn () => $this->userDirector->createUser()->profile, range(1, $count));
    }

    /** Cria uma organização do agente, com a revisão na data informada. */
    private function createOrganization(Agent $owner, string $date): Agent
    {
        $this->login($owner->user);
        $agent = $this->agentDirector->createAgent($owner, 2, disable_access_control: true);
        $this->dateLastRevision($agent, $date);

        return $agent;
    }

    private function transfer(Agent $agent, Agent $new_owner, string $date): void
    {
        $this->app->disableAccessControl();
        $agent->parent = $new_owner;
        $agent->save(true);
        $this->app->enableAccessControl();
        $this->dateLastRevision($agent, $date);
    }

    /** Define a data da última revisão do agente. */
    private function dateLastRevision(Agent $agent, string $date): void
    {
        $this->app->em->getConnection()->executeStatement(
            'UPDATE entity_revision SET create_timestamp = :date WHERE id = (
                SELECT MAX(id) FROM entity_revision WHERE object_type = :type AND object_id = :id
            )',
            ['date' => $date, 'type' => Agent::class, 'id' => $agent->id]
        );
    }

    /** Roda o init.php do componente e devolve a lista de transferidas. */
    private function transferredOf(Agent $agent): array
    {
        $view = new class {
            public object $controller;
            public array $jsObject = [];
        };
        $view->controller = (object) ['requestedEntity' => $agent];

        $app = $this->app;
        $path = APPLICATION_PATH . self::COMPONENT;
        Closure::bind(function () use ($app, $path) {
            include $path;
        }, $view)();

        return $view->jsObject['agentOrganizations']['transferred'];
    }
}
