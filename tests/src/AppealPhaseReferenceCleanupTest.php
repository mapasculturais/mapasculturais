<?php

namespace Tests;

use Closure;
use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\User;
use Psr\Http\Message\ServerRequestInterface;
use Tests\Abstract\TestCase;
use Tests\Builders\PhasePeriods\ConcurrentEndingAfter;
use Tests\Builders\PhasePeriods\Open;
use Tests\Enums\EvaluationMethods;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RequestFactory;
use Tests\Traits\UserDirector;

/**
 * #193: an appealPhase reference must not outlive the appeal phase it points to.
 *
 * Destroying the phase removes the appealPhase metadata of the opportunity that
 * references it (server side), and the data update repairs the orphan references
 * left behind by phases destroyed before the hook existed.
 */
class AppealPhaseReferenceCleanupTest extends TestCase
{
    use OpportunityBuilder,
        RequestFactory,
        UserDirector;

    private const UPDATE_NAME = 'remove orphan appealPhase references';

    /** @var array<string, Closure>|null Closures of src/mc-updates.php, included once per process. */
    private static ?array $data_updates = null;

    /** @var int[] object_id of the owners created by the test: the lookups never depend on rows of other fixtures. */
    private array $created_owner_ids = [];

    /**
     * Opportunity with a data collection phase and an evaluation phase, owned by an admin.
     *
     * @return array{owner: Opportunity, owner_id: int, admin: User}
     */
    private function createOpportunity(): array
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        $owner = $this->opportunityBuilder
            ->reset(owner: $admin->profile, owner_entity: $admin->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->addEvaluationPhase(EvaluationMethods::simple)
                ->fillRequiredProperties()
                ->setEvaluationPeriod(new ConcurrentEndingAfter)
                ->save()
                ->done()
            ->refresh()
            ->getInstance();

        $this->created_owner_ids[] = (int) $owner->id;

        return ['owner' => $owner, 'owner_id' => (int) $owner->id, 'admin' => $admin];
    }

    /**
     * The previous scenario plus an appeal phase created the way the phases screen
     * does (POST opportunity/createAppealPhase/<id>).
     *
     * @return array{owner: Opportunity, owner_id: int, admin: User, appeal_phase_id: int}
     */
    private function createOpportunityWithAppealPhase(): array
    {
        $scenario = $this->createOpportunity();
        $scenario['appeal_phase_id'] = $this->createAppealPhase($scenario['owner_id']);

        return $scenario;
    }

    /**
     * Creates the appeal phase through the endpoint the phases screen calls and
     * returns its id: Doctrine nulls the identifier of a removed entity, so the
     * tests keep the id instead of the instance.
     */
    private function createAppealPhase(int $owner_id): int
    {
        $response = $this->dispatch(
            $this->requestFactory->POST('opportunity', 'createAppealPhase', [$owner_id], ['id' => $owner_id])
        );

        $this->assertEquals(200, $response['status'], 'A criação da fase de recurso deve funcionar: ' . json_encode($response['json']));

        /** @var Opportunity $appeal_phase */
        $appeal_phase = $this->app->repo('Opportunity')->find($response['json']['id']);
        $this->assertNotNull($appeal_phase, 'A fase de recurso criada deve estar persistida.');
        $this->assertSame($owner_id, (int) $appeal_phase->parent->id, 'A fase de recurso é filha da fase que a criou.');

        return (int) $appeal_phase->id;
    }

    /**
     * The request Entity.destroy() sends from the phases screen (API.destroyEntity):
     * DELETE opportunity/destroy/<id> -> ControllerSoftDelete::ALL_destroy().
     *
     * @return array{status: int, json: mixed}
     */
    private function destroyAppealPhase(int $appeal_phase_id): array
    {
        return $this->dispatch(
            $this->requestFactory->DELETE('opportunity', 'destroy', [$appeal_phase_id])
        );
    }

    /**
     * @return array{status: int, json: mixed}
     */
    private function dispatch(ServerRequestInterface $request): array
    {
        $app = App::i();
        $app->reset();
        $app->run($request, false);

        return [
            'status' => $app->response->getStatusCode(),
            'json' => json_decode((string) $app->response->getBody(), true),
        ];
    }

    /**
     * appealPhase metadata rows straight from the table createAppealPhase consults:
     * of one given owner, or of every owner created by the test.
     *
     * @return array<int, array{id: string, object_id: string, value: string|null}>
     */
    private function appealPhaseReferences(?int $owner_id = null): array
    {
        $owner_ids = $owner_id !== null ? [$owner_id] : $this->created_owner_ids;
        if (!$owner_ids) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($owner_ids), '?'));

        return $this->app->em->getConnection()->fetchAllAssociative(
            "SELECT id, object_id, value
             FROM opportunity_meta
             WHERE key = 'appealPhase' AND object_id IN ({$placeholders})
             ORDER BY id",
            $owner_ids
        );
    }

    private function opportunityExists(int $opportunity_id): bool
    {
        return (bool) $this->app->em->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM opportunity WHERE id = ?',
            [$opportunity_id]
        );
    }

    private function insertReference(int $owner_id, ?string $value): void
    {
        $this->app->em->getConnection()->executeStatement(
            "INSERT INTO opportunity_meta (id, object_id, key, value) VALUES (nextval('opportunity_meta_id_seq'), ?, 'appealPhase', ?)",
            [$owner_id, $value]
        );
    }

    /**
     * What destroy() left behind before the hook existed: the phase gone (its own
     * rows follow by the database cascade) and the reference of the owner in place.
     */
    private function simulateLegacyDestroy(int $appeal_phase_id): void
    {
        $this->app->em->getConnection()->executeStatement(
            'DELETE FROM opportunity WHERE id = ?',
            [$appeal_phase_id]
        );
    }

    /**
     * Runs the update closure the way the updater does (DB_UPDATE::load() in
     * src/tools/apply-multicore-db-update.php: a direct call), inside the test
     * transaction; the db_update ledger entry that the first worker writes
     * afterwards is not created.
     */
    private function runDataUpdate(): void
    {
        // The closures of the file that capture $app through `use ($app)` must see
        // the same instance as the updater.
        $app = $this->app;

        self::$data_updates ??= require APPLICATION_PATH . 'mc-updates.php';

        $this->assertArrayHasKey(self::UPDATE_NAME, self::$data_updates, 'O mc-update deve estar registrado em src/mc-updates.php');

        // The update echoes its progress in the first worker of the updater; keep the
        // PHPUnit output clean regardless.
        ob_start();
        try {
            (self::$data_updates[self::UPDATE_NAME])();
        } finally {
            ob_end_clean();
        }
    }

    // ============================================================ //
    // Destroying the appeal phase (hook entity(Opportunity).remove:before)
    // ============================================================ //

    public function testDestroyingTheAppealPhaseClearsTheReferenceOnTheServer(): void
    {
        $scenario = $this->createOpportunityWithAppealPhase();
        $untouched = $this->createOpportunityWithAppealPhase();
        $owner_id = $scenario['owner_id'];
        $appeal_phase_id = $scenario['appeal_phase_id'];

        $reference = $this->appealPhaseReferences($owner_id);
        $this->assertCount(1, $reference, 'Pré-condição: a fase criada é referenciada pelo metadado appealPhase do dono.');
        $this->assertSame(Opportunity::class . ':' . $appeal_phase_id, $reference[0]['value']);

        $this->login($scenario['admin']);
        $response = $this->destroyAppealPhase($appeal_phase_id);

        $this->assertEquals(200, $response['status'], 'A exclusão definitiva pelo fluxo da tela deve funcionar: ' . json_encode($response['json']));
        $this->assertFalse($this->opportunityExists($appeal_phase_id), 'A fase de recurso deve ser removida definitivamente.');
        $this->assertSame([], $this->appealPhaseReferences($owner_id), 'O metadado appealPhase do dono deve ser removido junto com a fase de recurso.');
        $this->assertCount(1, $this->appealPhaseReferences($untouched['owner_id']), 'A referência de outra oportunidade não pode ser afetada.');

        // What the next page reload sees: a fresh load no longer resolves the removed phase.
        $this->app->em->clear();
        $this->assertNull($this->app->repo('Opportunity')->find($owner_id)->appealPhase);

        // Without the ghost reference the appeal phase can be created again.
        $this->login($this->app->repo('User')->find($scenario['admin']->id));
        $new_appeal_phase_id = $this->createAppealPhase($owner_id);

        $this->assertNotSame($appeal_phase_id, $new_appeal_phase_id);
        $this->assertSame(
            Opportunity::class . ':' . $new_appeal_phase_id,
            $this->appealPhaseReferences($owner_id)[0]['value'] ?? null,
            'A nova fase de recurso volta a ser referenciada pelo dono.'
        );
    }

    public function testDestroyingATrashedAppealPhaseClearsTheReference(): void
    {
        $scenario = $this->createOpportunityWithAppealPhase();
        $owner_id = $scenario['owner_id'];
        $appeal_phase_id = $scenario['appeal_phase_id'];

        $this->login($scenario['admin']);
        $appeal_phase = $this->app->repo('Opportunity')->find($appeal_phase_id);

        // The trash: delete() is the soft delete, destroy() the permanent removal.
        // By then the status is STATUS_TRASH and only the isAppealPhase metadata
        // still identifies the phase.
        $appeal_phase->delete(true);
        $appeal_phase->destroy(true);

        $this->assertFalse($this->opportunityExists($appeal_phase_id), 'A fase de recurso na lixeira deve ser removida definitivamente.');
        $this->assertSame([], $this->appealPhaseReferences($owner_id), 'O metadado appealPhase do dono deve ser removido junto com a fase de recurso da lixeira.');
    }

    public function testDestroyingTheWholeOpportunityTreeKeepsTheRemovalWorking(): void
    {
        $scenario = $this->createOpportunityWithAppealPhase();
        $owner_id = $scenario['owner_id'];
        $appeal_phase_id = $scenario['appeal_phase_id'];

        $this->login($scenario['admin']);

        // Doctrine cascades the removal over the child phases, the appeal phase
        // included: its remove:before hook runs inside the parent's cascade.
        $scenario['owner']->destroy(true);

        $this->assertFalse($this->opportunityExists($owner_id), 'A oportunidade deve ser removida definitivamente.');
        $this->assertFalse($this->opportunityExists($appeal_phase_id), 'A fase de recurso deve ser removida em cascata.');
        $this->assertSame([], $this->appealPhaseReferences($owner_id), 'Nenhuma referência da oportunidade removida deve sobrar.');
    }

    // ============================================================ //
    // Data update (src/mc-updates.php)
    // ============================================================ //

    public function testDataUpdateRemovesOrphanReferencesAndKeepsTheValidOnes(): void
    {
        $valid = $this->createOpportunityWithAppealPhase();
        $ghost = $this->createOpportunityWithAppealPhase();
        $this->simulateLegacyDestroy($ghost['appeal_phase_id']);

        $never_existed = $this->createOpportunity();
        $this->insertReference($never_existed['owner_id'], Opportunity::class . ':2147483647');

        // A row without a reference (written by flows that clear the metadata) points to no phase.
        $empty = $this->createOpportunity();
        $this->insertReference($empty['owner_id'], null);

        $this->assertCount(1, $this->appealPhaseReferences($ghost['owner_id']), 'Pré-condição: a referência órfã está no banco.');

        $this->runDataUpdate();

        $this->assertSame([], $this->appealPhaseReferences($ghost['owner_id']), 'A referência à fase destruída deve ser removida.');
        $this->assertSame([], $this->appealPhaseReferences($never_existed['owner_id']), 'A referência a uma fase que nunca existiu deve ser removida.');
        $this->assertCount(1, $this->appealPhaseReferences($valid['owner_id']), 'A referência à fase de recurso existente deve ser mantida.');
        $this->assertSame(Opportunity::class . ':' . $valid['appeal_phase_id'], $this->appealPhaseReferences($valid['owner_id'])[0]['value']);
        $this->assertCount(1, $this->appealPhaseReferences($empty['owner_id']), 'Uma linha sem referência não aponta para fase alguma e deve ser mantida.');
    }

    public function testDataUpdateIsANoOpWhenAppliedAgain(): void
    {
        $valid = $this->createOpportunityWithAppealPhase();
        $ghost = $this->createOpportunityWithAppealPhase();
        $this->simulateLegacyDestroy($ghost['appeal_phase_id']);

        $this->runDataUpdate();
        $after_first_run = $this->appealPhaseReferences();
        $this->assertCount(1, $after_first_run, 'Sanidade: após o primeiro run só resta a referência válida.');

        $this->runDataUpdate();

        $this->assertSame($after_first_run, $this->appealPhaseReferences(), 'A segunda execução não deve alterar nenhum dado.');
        $this->assertSame($valid['owner_id'], (int) $after_first_run[0]['object_id']);
    }
}
