<?php

namespace Tests;

use MapasCulturais\Definitions\JobType;
use MapasCulturais\Entities\Job;
use MapasCulturais\Entities\Subsite;
use Tests\Abstract\TestCase;
use Tests\Traits\UserDirector;

/** Subsite gravado no job e recarregado somente quando um job novo é criado. */
class EnqueueJobSubsiteTest extends TestCase
{
    use UserDirector;

    private const JOB_SLUG = 'EnqueueJobSubsiteTest';

    protected function setUp(): void
    {
        parent::setUp();

        if (!$this->app->getRegisteredJobType(self::JOB_SLUG)) {
            $this->app->registerJobType(new class(self::JOB_SLUG) extends JobType {
                protected function _generateId(array $data, string $start_string, string $interval_string, int $iterations)
                {
                    return $data['key'];
                }

                protected function _execute(Job $job)
                {
                    return true;
                }
            });
        }
    }

    protected function tearDown(): void
    {
        $this->app->setCurrentSubsiteId(null);
        parent::tearDown();
    }

    public function testExistingJobIsReusedWithoutReloadingSubsite(): void
    {
        $subsite = $this->useSubsite($this->createSubsite());
        $job = $this->enqueue('daily');

        // O valor só em memória se perde se o subsite for recarregado do banco.
        $subsite->name = 'Nome em memória';
        $reused = $this->enqueue('daily');

        $this->assertSame($job->pk, $reused->pk, 'Garantindo que o job existente é reaproveitado');
        $this->assertSame('Nome em memória', $subsite->name, 'Garantindo que o subsite não é recarregado quando o job já existe');
    }

    public function testNewJobIsSavedWithCurrentSubsite(): void
    {
        $subsite_id = $this->createSubsite();
        $this->useSubsite($subsite_id);

        $this->enqueue('new');

        $this->assertSame($subsite_id, $this->savedSubsiteId('new'), 'Garantindo que o job novo é gravado com o subsite atual');
    }

    public function testNewJobIsSavedWhenSubsiteIsDetached(): void
    {
        $subsite_id = $this->createSubsite();
        $this->useSubsite($subsite_id);
        $this->app->em->clear();

        $this->enqueue('detached');

        $this->assertSame($subsite_id, $this->savedSubsiteId('detached'), 'Garantindo que o job é gravado com o subsite fora do entity manager');
    }

    public function testExplicitSubsiteTakesPrecedenceOverCurrentOne(): void
    {
        $this->useSubsite($this->createSubsite());
        $explicit_id = $this->createSubsite();

        $this->enqueue('explicit', $explicit_id);

        $this->assertSame($explicit_id, $this->savedSubsiteId('explicit'), 'Garantindo que o subsite informado prevalece sobre o atual');
    }

    public function testNewJobWithoutSubsiteIsSavedWithoutSubsite(): void
    {
        $this->app->setCurrentSubsiteId(null);

        $this->enqueue('main-site');

        $this->assertNull($this->savedSubsiteId('main-site'), 'Garantindo que o job do site principal é gravado sem subsite');
    }

    private function enqueue(string $key, ?int $subsite_id = null): Job
    {
        return $this->app->enqueueJob(self::JOB_SLUG, ['key' => $key], '2099-01-01 00:00:00', subsite: $subsite_id);
    }

    private function savedSubsiteId(string $key): ?int
    {
        $id = $this->app->getRegisteredJobType(self::JOB_SLUG)->generateId(['key' => $key], '', '', 1);
        $row = $this->app->em->getConnection()->fetchAssociative('SELECT subsite_id FROM job WHERE id = :id', ['id' => $id]);

        $this->assertNotFalse($row, 'Garantindo que o job foi gravado');

        return $row['subsite_id'];
    }

    private function useSubsite(int $subsite_id): Subsite
    {
        $this->app->setCurrentSubsiteId($subsite_id);

        return $this->app->subsite;
    }

    private function createSubsite(): int
    {
        $owner = $this->userDirector->createUser();
        $conn = $this->app->em->getConnection();
        $id = (int) $conn->fetchOne("SELECT nextval('subsite_id_seq')");
        $conn->insert('subsite', [
            'id' => $id,
            'name' => "Subsite {$id}",
            'create_timestamp' => date('Y-m-d H:i:s'),
            'status' => 1,
            'agent_id' => $owner->profile->id,
            'url' => "subsite{$id}.localhost",
            'namespace' => 'Subsite',
        ]);

        return $id;
    }
}
