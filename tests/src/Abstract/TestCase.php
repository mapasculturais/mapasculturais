<?php

namespace Tests\Abstract;

use MapasCulturais\App;
use MapasCulturais\Connection;
use MapasCulturais\Entities\User;
use PHPUnit\Framework\Constraint\TraversableContainsEqual;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;
use Psr\Http\Message\ServerRequestInterface;

require_once __DIR__ . '/../bootstrap.php';

class TestCase extends PHPUnitTestCase
{
    const HTTP_METHOD_GET = 'GET';
    const HTTP_METHOD_POST = 'POST';
    const HTTP_METHOD_PATCH = 'PATCH';
    const HTTP_METHOD_DELETE = 'DELETE';

    protected App $app;

    function __construct(string $name)
    {
        // chama os inicializadores das classes ou traits
        $methods = get_class_methods($this);
        foreach ($methods as $method) {
            if (str_starts_with($method, '__init')) {
                $this->$method();
            }
        }

        parent::__construct($name);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $app = App::i();
        $this->app = $app;
        $app->reset();

        // Um teste que desliga o controle de acesso e não religa contaminaria os seguintes
        while (!$app->isAccessControlEnabled()) {
            $app->enableAccessControl();
        }

        $app->em->clear();
        $app->em->beginTransaction();

        $this->snapshotExistingFiles();

        $app->cache->deleteAll();
        $app->mscache->deleteAll();
        $app->rcache->deleteAll();

        $app->components->templates = [];

        $this->logout();
    }

    protected function tearDown(): void
    {
        $app = App::i();
        $this->removeFilesCreatedByTheTest();
        $app->em->rollback();
        $app->em->clear();
        $this->logout();
        parent::tearDown();
    }

    // =================== ARQUIVOS NO DISCO ===================

    /**
     * Ids dos arquivos que já existiam no banco quando o teste começou
     * @var int[]
     */
    private array $filesBeforeTest = [];
    private bool $filesSnapshotTaken = false;

    private function snapshotExistingFiles(): void
    {
        try {
            $this->filesBeforeTest = App::i()->em->getConnection()->fetchFirstColumn('SELECT id FROM file');
            $this->filesSnapshotTaken = true;
        } catch (\Throwable $e) {
            $this->filesBeforeTest = [];
            $this->filesSnapshotTaken = false;
        }
    }

    /**
     * O banco volta atrás ao fim de cada teste, mas os arquivos gravados no disco não: o caminho é
     * <pasta>/<entidade>/<id do dono>/<nome>, e como os ids recomeçam do zero a cada teste, um arquivo
     * deixado por um teste faz o seguinte receber o nome com sufixo "-2" (FileSystem::_add).
     * Apaga do disco só os arquivos criados pelo próprio teste.
     */
    private function removeFilesCreatedByTheTest(): void
    {
        // sem o retrato inicial não dá para saber o que é do teste: não apaga nada
        if (!$this->filesSnapshotTaken) {
            return;
        }

        $this->filesSnapshotTaken = false;

        $app = App::i();

        try {
            $previous = array_flip($this->filesBeforeTest);
            $ids = $app->em->getConnection()->fetchFirstColumn('SELECT id FROM file');
        } catch (\Throwable $e) {
            return;
        }

        foreach ($ids as $id) {
            if (isset($previous[$id])) {
                continue;
            }

            try {
                // a coluna "path" pode estar vazia (o caminho é calculado em memória ao gravar):
                // pergunta o caminho real ao armazenamento, que usa o nome final (inclusive "-2")
                $file = $app->em->find(\MapasCulturais\Entities\File::class, $id);
                $full = $file ? $file->getPath() : null;

                if ($full && is_file($full)) {
                    @unlink($full);
                }
            } catch (\Throwable $e) {
                // a limpeza nunca pode derrubar um teste
            }
        }
    }

    // =================== AUTENTICAÇÃO ===================

    protected function login(User $user)
    {
        $app = App::i();
        $app->reset();
        $app->auth->authenticatedUser = $user;
    }

    protected function logout(): void
    {
        $app = App::i();
        $app->auth->authenticatedUser = null;
    }

    // =================== PCACHE E JOBS ===================

    protected function processJobs(string $as_date = '2100-01-01 00:00', ?int $number_of_jobs = null): void
    {
        $app = App::i();
        $current_loggedin_user = $app->user;

        $processed_jobs_count = 0;
        while ($app->executeJob($as_date)) {
            $processed_jobs_count++;
            if ($number_of_jobs && $processed_jobs_count >= $number_of_jobs) {
                break;
            }
        }

        $this->login($current_loggedin_user);
    }

    protected function processPCache(): void
    {
        $app = App::i();
        $app->clearRecreatedPermissionCacheList();
        $app->persistPCachePendingQueue();

        /** @var Connection */
        $conn = $app->em->getConnection();

        while ($conn->fetchScalar("SELECT count(*) FROM permission_cache_pending")) {
            $app->recreatePermissionsCache();
        }
    }

    // =================== ASSERTIONS ===================

    protected function assertException($exception_class, callable $callable, string $message = "Certificando que a exception %s é disparada")
    {
        $exception = null;
        try {
            $callable = \Closure::bind($callable, $this);
            $callable();
        } catch (\Exception $ex) {
            $exception = $ex;
        }

        $this->assertInstanceOf('MapasCulturais\Exceptions\PermissionDenied', $exception, sprintf($message, $exception_class));
    }

    protected function assertHttpStatusCode(ServerRequestInterface $request, int $code, string $message = ''): void
    {
        $app = App::i();
        $app->reset();

        $app->run($request, false);

        $this->assertEquals($code, $app->response->getStatusCode(), $message);
    }

    protected function assertStatus200(ServerRequestInterface $request, string $message = '')
    {
        $this->assertHttpStatusCode($request, 200, $message);
    }

    protected function assertStatus400(ServerRequestInterface $request, string $message = '')
    {
        $this->assertHttpStatusCode($request, 400, $message);
    }

    protected function assertStatus401(ServerRequestInterface $request, string $message = '')
    {
        $this->assertHttpStatusCode($request, 401, $message);
    }

    protected function assertStatus403(ServerRequestInterface $request, string $message = '')
    {
        $this->assertHttpStatusCode($request, 403, $message);
    }

    protected function assertStatus404(ServerRequestInterface $request, string $message = '')
    {
        $this->assertHttpStatusCode($request, 404, $message);
    }

    public function assertContainsOneOf(array $expected, iterable $actual, $message = '')
    {
        $constraints = [];
        foreach ($expected as $expected_value) {
            $constraints[] = new TraversableContainsEqual($expected_value);
        }
        $constraint = $this->logicalOr(...$constraints);
        $this->assertThat($actual, $constraint, $message);
    }
}
