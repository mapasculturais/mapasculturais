<?php

namespace Tests;

use Doctrine\DBAL\Logging\SQLLogger;
use MapasCulturais\Definitions\JobType;
use MapasCulturais\Entities\Job;
use MapasCulturais\Entities\Subsite;
use Tests\Abstract\TestCase;
use Tests\Traits\UserDirector;

/** Agendamento de job em um subsite. */
class EnqueueJobSubsiteTest extends TestCase
{
    use UserDirector;

    private const JOB_SLUG = 'enqueue-job-subsite-test';
    private const SUBSITE_METADATA_COUNT = 3;

    private ?Subsite $previousSubsite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousSubsite = $this->app->subsite;

        if (!$this->app->getRegisteredJobType(self::JOB_SLUG)) {
            $this->app->registerJobType($this->createJobType());
        }
    }

    protected function tearDown(): void
    {
        $this->app->subsite = $this->previousSubsite;
        parent::tearDown();
    }

    public function testQueryCountDoesNotGrowWithSubsiteRoles(): void
    {
        $fewRoles = $this->countEnqueueQueries($this->createSubsite(5));
        $manyRoles = $this->countEnqueueQueries($this->createSubsite(30));

        $this->assertGreaterThan(0, $fewRoles, 'Garantindo que as consultas foram contadas');
        $this->assertSame($fewRoles, $manyRoles, 'Garantindo que o agendamento não consulta o banco por papel do subsite');
    }

    public function testJobKeepsCurrentSubsiteAfterEntityManagerClear(): void
    {
        $subsiteId = $this->createSubsite(1);
        $this->app->setCurrentSubsiteId($subsiteId);
        $this->app->em->clear();

        $job = $this->enqueue($subsiteId);

        $this->assertSame(
            [$subsiteId],
            $this->app->em->getConnection()->fetchFirstColumn('SELECT subsite_id FROM job WHERE id = :id', ['id' => $job->id]),
            'Garantindo que o job é gravado no subsite atual'
        );
    }

    private function countEnqueueQueries(int $subsiteId): int
    {
        $this->app->em->clear();
        $this->app->setCurrentSubsiteId($subsiteId);

        $counter = new class implements SQLLogger {
            public int $total = 0;

            public function startQuery($sql, ?array $params = null, ?array $types = null): void
            {
                $this->total++;
            }

            public function stopQuery(): void
            {
            }
        };

        $configuration = $this->app->em->getConnection()->getConfiguration();
        $previousLogger = $configuration->getSQLLogger();
        $configuration->setSQLLogger($counter);

        try {
            $this->enqueue($subsiteId);
        } finally {
            $configuration->setSQLLogger($previousLogger);
        }

        return $counter->total;
    }

    private function enqueue(int $subsiteId): Job
    {
        return $this->app->enqueueJob(self::JOB_SLUG, ['subsiteId' => $subsiteId], '+1 day');
    }

    private function createSubsite(int $rolesCount): int
    {
        $owner = $this->userDirector->createUser();
        $conn = $this->app->em->getConnection();
        $id = (int) $conn->fetchOne("SELECT nextval('subsite_id_seq')");

        $conn->insert('subsite', [
            'id' => $id,
            'name' => "Subsite {$id}",
            'create_timestamp' => date('Y-m-d H:i:s'),
            'status' => Subsite::STATUS_ENABLED,
            'agent_id' => $owner->profile->id,
            'url' => "subsite{$id}.localhost",
            'namespace' => 'Subsite',
        ]);

        for ($i = 0; $i < self::SUBSITE_METADATA_COUNT; $i++) {
            $conn->insert('subsite_meta', [
                'id' => $conn->fetchOne("SELECT nextval('subsite_meta_id_seq')"),
                'object_id' => $id,
                'key' => "meta{$i}",
                'value' => 'valor',
            ]);
        }

        for ($i = 0; $i < $rolesCount; $i++) {
            $conn->insert('role', [
                'id' => $conn->fetchOne("SELECT nextval('role_id_seq')"),
                'usr_id' => $owner->id,
                'name' => "role{$i}",
                'subsite_id' => $id,
            ]);
        }

        return $id;
    }

    private function createJobType(): JobType
    {
        return new class(self::JOB_SLUG) extends JobType {
            protected function _generateId(array $data, string $start_string, string $interval_string, int $iterations): string
            {
                return (string) $data['subsiteId'];
            }

            protected function _execute(Job $job): bool
            {
                return true;
            }
        };
    }
}
