<?php

namespace Tests;

use MapasCulturais\ApiQuery;
use MapasCulturais\App;
use MapasCulturais\Entities\Notification;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\RegistrationEvaluation;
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
 * Chaves de aplicativos, notificações e pareceres só podem sair pela API para quem tem direito,
 * e os filtros do findEvaluations não podem alterar a consulta SQL.
 */
class ApiPrivateEntitiesSecurityTest extends TestCase
{
    use OpportunityBuilder,
        RegistrationDirector,
        UserDirector;

    private const OPINION = 'PARECER-SIGILOSO';

    private User $admin;
    private Opportunity $opportunity;
    private Registration $registration;
    /** @var User[] */
    private array $valuers;
    /** @var RegistrationEvaluation[] */
    private array $evaluations;

    private function http(?User $user, string $path, array $query = []): string
    {
        $app = App::i();
        // o findEvaluations termina a requisição com o controle de acesso desligado
        while (!$app->isAccessControlEnabled()) {
            $app->enableAccessControl();
        }
        $user ? $this->login($user) : $this->logout();
        $app->reset();

        $uri = (new UriFactory)->createUri("http://localhost/{$path}?" . http_build_query($query));
        $headers = new Headers(['X-Requested-With' => 'XMLHttpRequest']);
        $request = new Request('GET', $uri, $headers, [], [], (new StreamFactory)->createStream(''));

        ob_start();
        try {
            $app->run($request, false);
        } finally {
            $output = ob_get_clean();
        }

        return $app->response->getBody() . $output;
    }

    private function api(?User $user, string $path, array $query = []): mixed
    {
        return json_decode($this->http($user, "api/{$path}", $query), true);
    }

    // ---------------------------------------------------------------- aplicativos

    private function createApp(User $user, string $key, int $status = 1): void
    {
        App::i()->conn->executeStatement(
            'INSERT INTO user_app (public_key, private_key, user_id, name, status, create_timestamp) VALUES (:pub, :priv, :user, :name, :status, now())',
            ['pub' => "PUB-{$key}", 'priv' => "PRIV-{$key}", 'user' => $user->id, 'name' => "app {$key}", 'status' => $status]
        );
    }

    public function testAppKeysAreOnlyReturnedToTheirOwner(): void
    {
        $owner = $this->userDirector->createUser();
        $other = $this->userDirector->createUser();
        $admin = $this->userDirector->createUser('saasSuperAdmin');
        $this->createApp($owner, 'DONO');
        $this->createApp($other, 'OUTRO');

        $select = ['@select' => 'name,publicKey,privateKey', '@order' => 'name ASC'];
        $attacks = [
            'sem truque' => [],
            '@or' => ['@or' => 1, 'name' => 'LIKE(*)'],
            '@or com user' => ['@or' => 1, 'user' => "EQ({$owner->id})", 'name' => 'LIKE(*)'],
            '@or com status' => ['@or' => 1, 'status' => 'GTE(-10)'],
            'user de terceiro' => ['user' => "EQ({$owner->id})"],
        ];

        foreach ($attacks as $label => $params) {
            $this->assertSame([], $this->api(null, 'app/find', $select + $params), "visitante: {$label}");

            foreach (['comum' => $other, 'administrador' => $admin] as $who => $user) {
                $body = $this->http($user, 'api/app/find', $select + $params);
                $this->assertIsArray(json_decode($body, true), "{$who}: {$label}");
                $this->assertStringNotContainsString('PRIV-DONO', $body, "{$who}: {$label}");
            }
        }

        $this->assertStringNotContainsString('PRIV-', $this->http(null, 'api/app/findOne', $select + $attacks['@or']));
        $this->assertSame(0, $this->api(null, 'app/find', ['@count' => 1, '@or' => 1, 'name' => 'LIKE(*)']));
    }

    public function testAppOwnerKeepsListingTheirApps(): void
    {
        $owner = $this->userDirector->createUser();
        $this->createApp($owner, 'ATIVO');
        $this->createApp($owner, 'LIXEIRA', -10);
        $select = ['@select' => 'name,privateKey,publicKey,status', '@order' => 'name ASC'];

        $published = $this->api($owner, 'app/find', $select + ['status' => 'EQ(1)', 'user' => 'EQ(@me)', '@permissions' => 'view']);
        $trash = $this->api($owner, 'app/find', $select + ['status' => 'EQ(-10)', 'user' => 'EQ(@me)', '@permissions' => 'view']);

        $this->assertSame(['PRIV-ATIVO'], array_column($published, 'privateKey'));
        $this->assertSame(['PRIV-LIXEIRA'], array_column($trash, 'privateKey'));
    }

    // --------------------------------------------------------------- notificações

    private function createNotification(User $user, string $message): void
    {
        $app = App::i();
        $app->disableAccessControl();
        $notification = new Notification;
        $notification->user = $user;
        $notification->message = $message;
        $notification->save(true);
        $app->enableAccessControl();
    }

    public function testNotificationsAreOnlyReturnedToTheirRecipient(): void
    {
        $recipient = $this->userDirector->createUser();
        $other = $this->userDirector->createUser();
        $admin = $this->userDirector->createUser('saasSuperAdmin');
        $this->createNotification($recipient, 'NOTIF-PRIVADA');
        $this->createNotification($other, 'NOTIF-DO-OUTRO');
        $this->processPCache();

        $attacks = [
            [],
            ['@permissions' => 'view'],
            ['user' => "EQ({$recipient->id})"],
            ['@or' => 1, 'user' => 'EQ(@me)', 'id' => 'GT(0)'],
            ['@or' => 1, 'status' => 'GTE(0)', 'message' => 'LIKE(*)'],
        ];

        foreach ($attacks as $params) {
            $label = json_encode($params);
            foreach (['visitante' => null, 'comum' => $other, 'administrador' => $admin] as $who => $user) {
                $body = $this->http($user, 'api/notification/find', ['@select' => 'id,message,user'] + $params);
                $this->assertIsArray(json_decode($body, true), "{$who}: {$label}");
                $this->assertStringNotContainsString('NOTIF-PRIVADA', $body, "{$who}: {$label}");
            }
        }

        $this->assertStringNotContainsString('NOTIF-', $this->http(null, 'api/notification/findOne', ['@select' => 'id,message', 'user' => "EQ({$recipient->id})"]));
        $this->assertSame(0, $this->api(null, 'notification/find', ['@count' => 1]));
    }

    public function testRecipientKeepsSeeingNotificationsOnTheScreens(): void
    {
        $recipient = $this->userDirector->createUser();
        $this->createNotification($recipient, 'NOTIF-A');
        $this->processPCache();

        $screens = [
            'BaseV2' => ['@select' => '*,request.{requesterUser.profile.files.avatar}', 'user' => 'eq(@me)', '@order' => 'createTimestamp DESC'],
            'BaseV1' => ['@select' => 'id,status,isRequest,createTimestamp,message,approveUrl,request.{permissionTo.{approve,reject},requesterUser}', 'user' => 'eq(@me)', '@ORDER' => 'createTimestamp DESC'],
        ];

        foreach ($screens as $label => $query) {
            $this->assertSame(['NOTIF-A'], array_column($this->api($recipient, 'notification/find', $query), 'message'), $label);
        }
    }

    public function testInternalRoutinesWithoutAccessControlKeepReadingNotifications(): void
    {
        $app = App::i();
        $recipient = $this->userDirector->createUser();
        $this->createNotification($recipient, 'NOTIF-INTERNA');
        $this->logout();

        $app->disableAccessControl();
        $result = (new ApiQuery(Notification::class, ['@select' => 'id,message', 'user' => "EQ({$recipient->id})"]))->find();
        $app->enableAccessControl();

        $this->assertSame(['NOTIF-INTERNA'], array_column($result, 'message'));
    }

    // ------------------------------------------------------------------ pareceres

    private function createEvaluations(): void
    {
        $app = App::i();
        $this->admin = $this->userDirector->createUser('admin');
        $this->login($this->admin);

        $this->opportunity = $this->opportunityBuilder
            ->reset(owner: $this->admin->profile, owner_entity: $this->admin->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->addEvaluationPhase(EvaluationMethods::simple)
                ->setEvaluationPeriod(new ConcurrentEndingAfter)
                ->setCommitteeValuersPerRegistration('committee 1', 2)
                ->save()
                ->addValuers(2, 'committee 1')
                ->done()
            ->getInstance();

        $registration = $this->registrationDirector->createSentRegistration($this->opportunity, data: []);
        $this->opportunity->evaluationMethodConfiguration->redistributeCommitteeRegistrations();
        $this->registration = $registration->refreshed();

        $this->valuers = array_map(
            fn ($id) => $app->repo('User')->find($id),
            array_keys($this->registration->valuers)
        );
        $this->assertCount(2, $this->valuers);

        $app->disableAccessControl();
        $this->evaluations = [];
        // um parecer concluído (1) e um enviado (2)
        foreach ($this->valuers as $i => $valuer) {
            $evaluation = new RegistrationEvaluation;
            $evaluation->user = $valuer;
            $evaluation->registration = $this->registration;
            $evaluation->evaluationData = ['status' => '2', 'obs' => self::OPINION . $i];
            $evaluation->status = $i + 1;
            $evaluation->save(true);
            $this->evaluations[] = $evaluation;
        }
        $app->enableAccessControl();
        $this->processPCache();
    }

    private function evaluationIds(?User $user, array $query = []): array
    {
        $result = $this->api($user, 'registrationEvaluation/find', $query + [
            '@select' => 'id,user,status,result,evaluationData',
            'registration' => "EQ({$this->registration->id})",
            '@order' => 'id ASC',
        ]);
        $this->assertIsArray($result);
        return array_column($result, 'id');
    }

    public function testEvaluationsAreNotReturnedToUnrelatedUsers(): void
    {
        $this->createEvaluations();
        $common = $this->userDirector->createUser();
        $proponent = $this->registration->owner->user;
        $id = $this->evaluations[0]->id;

        $attacks = [
            [],
            ['@permissions' => 'view'],
            ['@or' => 1, 'id' => 'GT(0)'],
            ['@or' => 1, 'user' => 'EQ(@me)', 'status' => 'GTE(0)'],
            ['user' => "EQ({$this->valuers[0]->id})"],
        ];

        $users = ['visitante' => null, 'comum' => $common];
        if (!$proponent->equals($this->admin)) {
            $users['proponente'] = $proponent;
        }

        foreach ($users as $who => $user) {
            foreach ($attacks as $params) {
                $this->assertSame([], $this->evaluationIds($user, $params), "{$who}: " . json_encode($params));
            }
            $this->assertStringNotContainsString(self::OPINION, $this->http($user, 'api/registrationEvaluation/findOne', ['@select' => 'id,evaluationData', 'id' => "EQ({$id})"]), $who);
            $this->assertStringNotContainsString(self::OPINION, $this->http($user, "registrationevaluation/single/{$id}"), "{$who}: página do parecer");
        }

        $this->assertSame(0, $this->api(null, 'registrationEvaluation/find', ['@count' => 1]));
    }

    public function testManagerKeepsSeeingEveryEvaluationOfTheirOpportunityOnly(): void
    {
        $this->createEvaluations();
        $ids = array_map(fn ($evaluation) => $evaluation->id, $this->evaluations);
        $screen = ['@select' => 'id,user,status,result,resultString,originalScore,correctedScore,registration.{id,number}'];

        // gestor sem papel de administrador, só com controle do edital
        $manager = $this->userDirector->createUser();
        $this->assertSame([], $this->evaluationIds($manager), 'ainda sem controle do edital');

        $this->login($this->admin);
        $this->opportunity->refreshed()->createAgentRelation($manager->profile, 'group-admin', true);
        $this->opportunity->refreshed()->enqueueToPCacheRecreation();
        $this->processPCache();

        $this->assertSame($ids, $this->evaluationIds($manager, $screen), 'gestor do edital');
        $this->assertSame($ids, $this->evaluationIds($this->admin, $screen), 'dono do edital');

        // administrador de outro subsite não controla este edital
        $other_admin = $this->userDirector->createUser('admin');
        App::i()->conn->executeStatement("INSERT INTO subsite (id, name, create_timestamp, status, agent_id, url, namespace) VALUES (99, 'Outro', now(), 1, {$other_admin->profile->id}, 'outro.test', 'Subsite')");
        App::i()->conn->executeStatement("UPDATE role SET subsite_id = 99 WHERE usr_id = {$other_admin->id}");
        App::i()->em->refresh($other_admin);
        foreach ($other_admin->roles as $role) {
            App::i()->em->refresh($role);
        }
        $this->assertSame([], $this->evaluationIds($other_admin, ['@or' => 1, 'id' => 'GT(0)']), 'administrador de outro subsite');

        $this->assertSame($ids, $this->evaluationIds($this->userDirector->createUser('saasSuperAdmin'), $screen), 'administrador geral');
    }

    public function testValuerKeepsSeeingOnlyTheirOwnEvaluationInTheApi(): void
    {
        $this->createEvaluations();

        foreach ($this->valuers as $i => $valuer) {
            $this->assertSame([$this->evaluations[$i]->id], $this->evaluationIds($valuer));
            $this->assertSame([$this->evaluations[$i]->id], $this->evaluationIds($valuer, ['@or' => 1, 'id' => 'GT(0)']));
        }
    }

    public function testViewPermissionOfAnEvaluation(): void
    {
        $this->createEvaluations();
        $common = $this->userDirector->createUser();

        foreach ($this->evaluations as $evaluation) {
            $this->login($common);
            $this->assertFalse($evaluation->canUser('view', $common), 'usuário comum');

            foreach ([$this->valuers[0], $this->valuers[1], $this->admin] as $user) {
                $this->login($user);
                $this->assertTrue($evaluation->canUser('view', $user), "usuário {$user->id}, situação {$evaluation->status}");
            }

            $this->logout();
            $this->assertFalse($evaluation->canUser('view'), 'visitante');
        }
    }

    // ------------------------------------------------------------ findEvaluations

    private function findEvaluations(User $user, array $query): mixed
    {
        return $this->api($user, 'opportunity/findEvaluations', $query + [
            '@opportunity' => $this->opportunity->id,
            '@select' => 'id,owner.name',
            'registration:@select' => 'id',
        ]);
    }

    private function foundIds(mixed $result): array
    {
        $this->assertIsArray($result);
        $this->assertArrayNotHasKey('error', $result);
        $ids = array_filter(array_map(fn ($row) => $row['evaluation']['id'] ?? null, $result));
        sort($ids);
        return $ids;
    }

    public function testFindEvaluationsKeepsTheScreenFilters(): void
    {
        $this->createEvaluations();
        [$first, $second] = array_map(fn ($evaluation) => $evaluation->id, $this->evaluations);

        $expected = [
            'all' => [$first, $second],
            'pending' => [],
            '0' => [],
            '1' => [$first],
            '2' => [$second],
        ];
        foreach ($expected as $filter => $ids) {
            $this->assertSame($ids, $this->foundIds($this->findEvaluations($this->admin, ['@filterStatus' => (string) $filter])), "filtro {$filter}");
        }

        $this->assertSame([$first, $second], $this->foundIds($this->findEvaluations($this->admin, [])), 'sem filtro');
        $this->assertSame([$first], $this->foundIds($this->findEvaluations($this->admin, ['@evaluationId' => (string) $this->valuers[0]->id])));
        $this->assertSame([$first, $second], $this->foundIds($this->findEvaluations($this->admin, ['@evaluationId' => "{$this->valuers[0]->id},{$this->valuers[1]->id}"])));

        // avaliador: só a própria, mesmo informando outro avaliador
        $this->assertSame([$first], $this->foundIds($this->findEvaluations($this->valuers[0], ['@filterStatus' => 'all', '@evaluationId' => (string) $this->valuers[1]->id])));
    }

    public function testFindEvaluationsRefusesValuesThatWouldChangeTheSql(): void
    {
        $this->createEvaluations();
        $common = $this->userDirector->createUser();
        $error = fn ($name) => ['error' => true, 'data' => "parameter {$name} is invalid"];

        foreach (['2 AND 1=1', '2 OR 1=1', '2 --', "2\n", '', 'EQ(2)', '1,2', ['2']] as $value) {
            foreach ([$common, $this->valuers[0], $this->admin] as $user) {
                $this->assertSame($error('@filterStatus'), $this->findEvaluations($user, ['@filterStatus' => $value]), json_encode($value));
            }
        }

        foreach (['1) OR (1=1', '1 OR 1=1', '1,', "1\n", '-1', '', ['1']] as $value) {
            $this->assertSame($error('@evaluationId'), $this->findEvaluations($this->admin, ['@evaluationId' => $value]), json_encode($value));
        }

        // a conexão continua íntegra
        $this->assertSame(1, (int) App::i()->conn->fetchScalar('SELECT 1'));
    }

    public function testFindEvaluationsDoesNotLeakThroughTheEvaluationParameters(): void
    {
        $this->createEvaluations();
        $query = ['evaluation:@or' => 1, 'evaluation:status' => 'GTE(0)'];

        $this->assertStringNotContainsString(self::OPINION, json_encode($this->findEvaluations($this->userDirector->createUser(), $query)));
        $this->assertSame([$this->evaluations[0]->id], $this->foundIds($this->findEvaluations($this->valuers[0], $query)));
    }
}
