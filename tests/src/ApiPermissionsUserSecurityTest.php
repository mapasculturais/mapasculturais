<?php

namespace Tests;

use MapasCulturais\ApiQuery;
use MapasCulturais\App;
use MapasCulturais\Entities\Agent;
use MapasCulturais\Entities\ChatMessage;
use MapasCulturais\Entities\ChatThread;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\User;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\Factory\UriFactory;
use Slim\Psr7\Headers;
use Slim\Psr7\Request;
use Tests\Abstract\TestCase;
use Tests\Builders\PhasePeriods\Open;
use Tests\Enums\ProponentTypes;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RegistrationDirector;
use Tests\Traits\UserDirector;

/**
 * O @permissionsUser troca o usuário do filtro de permissão e não pode ampliar o acesso de quem consulta
 */
class ApiPermissionsUserSecurityTest extends TestCase
{
    use OpportunityBuilder,
        RegistrationDirector,
        UserDirector;

    private const CPF = '529.982.247-25';
    private const CNPJ = '11.222.333/0001-81';
    private const CHAT_MESSAGE_ID = 999999;

    private User $saasAdmin;
    private User $admin;
    private User $manager;
    private User $commonUser;
    private Registration $registration;

    private function createScenario(): void
    {
        $app = App::i();

        $this->saasAdmin = $this->userDirector->createUser('saasSuperAdmin');
        $this->admin = $this->userDirector->createUser('admin');
        $this->manager = $this->userDirector->createUser();
        $this->commonUser = $this->userDirector->createUser();

        $this->registration = $this->createRegistration($this->manager);

        $app->disableAccessControl();
        $owner = $this->registration->owner;
        $owner->emailPrivado = 'maria.secreta@vitima.test';
        $owner->nomeCompleto = 'Maria Proponente da Silva';
        $owner->cpf = self::CPF;
        $owner->save(true);

        $thread = new ChatThread($this->registration, $this->registration, 'EvaluationMethodContinuous');
        $thread->save(true);
        $app->enableAccessControl();

        $app->conn->executeStatement(
            'INSERT INTO chat_message (id, chat_thread_id, user_id, payload, create_timestamp) VALUES (:id, :thread, :user, :payload, now())',
            ['id' => self::CHAT_MESSAGE_ID, 'thread' => $thread->id, 'user' => $this->manager->id, 'payload' => '"mensagem sigilosa"']
        );

        $this->processPCache();
    }

    private function createRegistration(User $manager): Registration
    {
        $this->login($this->admin);

        $opportunity = $this->opportunityBuilder
            ->reset(owner: $manager->profile, owner_entity: $manager->profile)
            ->fillRequiredProperties()
            ->setProponentTypes()
            ->save()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->refresh()
            ->getInstance();

        return $this->registrationDirector->createSentRegistrations(
            $opportunity,
            number_of_registrations: 1,
            proponent_type: ProponentTypes::MEI->value
        )[0];
    }

    /**
     * Leva a entidade para um subsite que o admin do cenário não administra
     */
    private function moveToOtherSubsite(string $table, int $id): void
    {
        $conn = App::i()->conn;
        $conn->executeStatement(
            "INSERT INTO subsite (id, name, create_timestamp, status, agent_id, url, namespace)
                VALUES (9999, 'Outro', now(), 1, :agent, 'outro.test', 'Subsite') ON CONFLICT DO NOTHING",
            ['agent' => $this->saasAdmin->profile->id]
        );
        $conn->executeStatement("UPDATE {$table} SET subsite_id = 9999 WHERE id = :id", ['id' => $id]);
        $conn->executeStatement('DELETE FROM pcache WHERE user_id = :id', ['id' => $this->admin->id]);
    }

    private function grantPermission(User $user, string $class, int $id, string $action): void
    {
        App::i()->conn->executeStatement(
            "INSERT INTO pcache (id, user_id, action, create_timestamp, object_type, object_id)
                VALUES (nextval('pcache_id_seq'), :user, :action, now(), :class, :id)",
            ['user' => $user->id, 'action' => $action, 'class' => $class, 'id' => $id]
        );
    }

    private function loginAs(?User $user): void
    {
        $user ? $this->login($user) : $this->logout();
    }

    private function findIds(string $class, array $params): array
    {
        $ids = array_column((new ApiQuery($class, ['@select' => 'id'] + $params))->find(), 'id');
        sort($ids);

        return $ids;
    }

    private function getFromApi(string $path, array $params): array
    {
        $app = App::i();
        $app->reset();
        $uri = (new UriFactory)->createUri("http://localhost/api/{$path}?" . http_build_query($params));
        $app->run(new Request('GET', $uri, new Headers, [], [], (new StreamFactory)->createStream('')), false);

        $this->assertEquals(200, $app->response->getStatusCode());

        return json_decode((string) $app->response->getBody(), true);
    }

    function testUnprivilegedUsersCannotBorrowPermissionsToSeePrivateEntities()
    {
        $this->createScenario();

        $targets = [$this->saasAdmin->id, $this->admin->id, $this->manager->id];

        foreach (['visitante' => null, 'usuário comum' => $this->commonUser] as $label => $requester) {
            $this->loginAs($requester);

            foreach ($targets as $target) {
                foreach (['@permissionsUser', '@permissionsuser', '@PERMISSIONSUSER'] as $param) {
                    foreach ([[], ['@permissions' => 'view'], ['@permissions' => '@control'], ['@permissions' => '']] as $permissions) {
                        $params = [$param => $target] + $permissions;
                        $message = "{$label}: " . json_encode($params);

                        $this->assertSame([], $this->findIds(Registration::class, $params), "inscrição, {$message}");
                        $this->assertSame([], $this->findIds(ChatMessage::class, $params), "chat, {$message}");
                    }
                }
            }
        }
    }

    function testAnonymousHttpRequestCannotBorrowPermissions()
    {
        $this->createScenario();
        $this->logout();

        foreach (['registration/find', 'chatMessage/find'] as $path) {
            $this->assertSame([], $this->getFromApi($path, ['@select' => 'id', '@permissionsUser' => $this->saasAdmin->id]), $path);
        }
    }

    function testUnprivilegedUserCannotBorrowPermissionsToSeeDrafts()
    {
        $this->createScenario();
        $draft_id = $this->manager->profile->id;
        App::i()->conn->executeStatement('UPDATE agent SET status = 0 WHERE id = :id', ['id' => $draft_id]);

        $params = ['id' => "EQ({$draft_id})", 'status' => 'EQ(0)', '@permissionsUser' => $this->saasAdmin->id, '@permissions' => 'view'];

        foreach ([null, $this->commonUser] as $requester) {
            $this->loginAs($requester);
            $this->assertSame([], $this->findIds(Agent::class, $params));
        }

        $this->login($this->saasAdmin);
        $this->assertSame([$draft_id], $this->findIds(Agent::class, $params), 'o rascunho precisa existir e ser consultável');
    }

    function testSubsiteAdminCannotBorrowSaasAdminToSeeOtherSubsite()
    {
        $this->createScenario();
        $registration_id = $this->registration->id;
        $this->moveToOtherSubsite('registration', $registration_id);

        $params = ['id' => "EQ({$registration_id})", '@permissionsUser' => $this->saasAdmin->id];

        $this->login($this->admin);
        $this->assertSame([], $this->findIds(Registration::class, $params));

        $this->login($this->saasAdmin);
        $this->assertSame([$registration_id], $this->findIds(Registration::class, $params), 'a inscrição precisa existir e ser consultável');
    }

    function testInvalidTargetIsIgnored()
    {
        $this->createScenario();

        // o admin continua vendo só o que já via sem o parâmetro
        $this->login($this->admin);
        $this->assertSame([$this->registration->id], $this->findIds(Registration::class, []));
        foreach (['99999999', 'abc', "1' OR '1'='1"] as $target) {
            $this->assertSame([$this->registration->id], $this->findIds(Registration::class, ['@permissionsUser' => $target]), "alvo: {$target}");
        }

        foreach ([null, $this->commonUser] as $requester) {
            $this->loginAs($requester);

            foreach (['', '0', '99999999', 'abc', "1' OR '1'='1"] as $target) {
                $this->assertSame([], $this->findIds(Registration::class, ['@permissionsUser' => $target]), "alvo: {$target}");
            }
        }
    }

    function testUserCanInformOwnId()
    {
        $this->createScenario();
        $this->login($this->manager);

        $this->assertSame([$this->registration->id], $this->findIds(Registration::class, []));
        $this->assertSame([$this->registration->id], $this->findIds(Registration::class, ['@permissionsUser' => $this->manager->id]));
    }

    function testKeywordDoesNotRevealPrivateDataToUnprivilegedUsers()
    {
        $this->createScenario();

        foreach ([null, $this->commonUser] as $requester) {
            $this->loginAs($requester);

            foreach (['maria.s%@', self::CPF, 'Maria Proponente da S'] as $keyword) {
                $params = ['@permissionsUser' => $this->saasAdmin->id, '@keyword' => $keyword];
                $this->assertSame([], $this->findIds(Registration::class, $params), "termo: {$keyword}");
            }
        }
    }

    function testManagerStillFindsRegistrationByPrivateData()
    {
        $this->createScenario();
        $this->login($this->manager);
        $conn = App::i()->conn;

        $keywords = ['maria.secreta@vitima.test', 'Maria Proponente', self::CPF, '52998224725'];

        // o documento pode estar gravado com ou sem pontuação
        foreach ([self::CPF, '52998224725'] as $stored) {
            $conn->executeStatement(
                "UPDATE agent_meta SET value = :value WHERE key = 'cpf' AND object_id = :id",
                ['value' => $stored, 'id' => $this->registration->owner->id]
            );

            foreach ($keywords as $keyword) {
                $this->assertSame([$this->registration->id], $this->findIds(Registration::class, ['@keyword' => $keyword]), "termo: {$keyword}, gravado: {$stored}");
            }
        }

        $this->assertSame([], $this->findIds(Registration::class, ['@keyword' => '111.111.111-11']));
    }

    function testKeywordDocumentIsNotInterpretedAsDql()
    {
        $this->createScenario();

        // termos com 11 e 14 dígitos, que entram na busca por documento
        $keywords = [
            "111111111' OR 2 > 1 OR 'a'='b",
            "111111111111' OR 2 > 1 OR 'a'='b",
            "11111111111'",
            "11111111111111'",
        ];

        foreach ([$this->manager, $this->saasAdmin] as $requester) {
            $this->login($requester);

            foreach ($keywords as $keyword) {
                $this->assertSame([], $this->findIds(Registration::class, ['@keyword' => $keyword]), "inscrição: {$keyword}");
                $this->assertSame([], $this->findIds(Agent::class, ['@keyword' => $keyword]), "agente: {$keyword}");
            }
        }
    }

    function testAdminStillFindsAgentByCnpj()
    {
        $this->createScenario();
        $app = App::i();

        $agent = $this->registration->owner;
        $app->disableAccessControl();
        $agent->cnpj = self::CNPJ;
        $agent->save(true);
        $app->enableAccessControl();

        $this->login($this->admin);

        foreach ([self::CNPJ, '11222333000181'] as $keyword) {
            $this->assertSame([$agent->id], $this->findIds(Agent::class, ['@keyword' => $keyword]), "termo: {$keyword}");
        }
    }

    /**
     * Aba "Com permissão" da gestão de usuários (panel--entity-tabs), com os parâmetros que a tela envia
     */
    function testUserManagementGrantedTabKeepsItsResults()
    {
        $this->createScenario();
        $agent = $this->commonUser->profile;

        // fora do subsite do admin, o resultado só aparece pela permissão do usuário consultado
        $this->moveToOtherSubsite('agent', $agent->id);
        $this->moveToOtherSubsite('registration', $this->registration->id);
        $this->grantPermission($this->manager, Agent::class, $agent->id, '@control');
        $this->grantPermission($this->manager, Registration::class, $this->registration->id, '@control');

        $granted_query = fn (User $target, int $id) => [
            'id' => "EQ({$id})",
            '@order' => 'createTimestamp ASC',
            '@permissions' => '@control',
            'user' => "!EQ({$target->id})",
            'status' => 'GTE(0)',
            '@permissionsUser' => $target->id,
        ];

        foreach ([Agent::class => $agent->id, Registration::class => $this->registration->id] as $class => $id) {
            $this->login($this->admin);
            $this->assertSame([$id], $this->findIds($class, $granted_query($this->manager, $id)), "admin: {$class}");

            $without_permission = $this->userDirector->createUser();
            $this->login($this->admin);
            $this->assertSame([], $this->findIds($class, $granted_query($without_permission, $id)), "admin, usuário sem permissão: {$class}");

            $this->login($this->saasAdmin);
            $this->assertSame([$id], $this->findIds($class, $granted_query($this->manager, $id)), "saasAdmin: {$class}");
            $this->assertSame([], $this->findIds($class, $granted_query($without_permission, $id)), "saasAdmin, usuário sem permissão: {$class}");
        }
    }

    /**
     * Aba de avaliações da gestão de usuários (user-management--evaluations-tabs), com os parâmetros que a tela envia
     */
    function testUserManagementEvaluationsTabKeepsItsResults()
    {
        $this->createScenario();
        $opportunity = $this->registration->opportunity;
        $class = $opportunity->getClassName();

        $this->moveToOtherSubsite('opportunity', $opportunity->id);
        $this->grantPermission($this->commonUser, \MapasCulturais\Entities\Opportunity::class, $opportunity->id, 'evaluateRegistrations');

        $params = [
            'id' => "IN({$opportunity->id})",
            '@permissions' => 'evaluateRegistrations',
            '@permissionsUser' => $this->commonUser->id,
            'status' => 'IN(1,-1,-20)',
            '@order' => 'createTimestamp DESC',
        ];

        foreach ([$this->saasAdmin, $this->admin] as $requester) {
            $this->login($requester);
            $this->assertSame([$opportunity->id], $this->findIds($class, $params));
        }
    }

    /**
     * Requisições do relato de segurança, sem login
     */
    function testReportedRequestsReturnNothingToVisitors()
    {
        $this->createScenario();
        $this->logout();

        $select = 'id,number,status,owner.{name},opportunity.{name}';
        $keywords = [
            'maria.s%@',
            'maria.t%@',
            self::CPF,
            '111.111.111-11',
            'Maria Proponente da S',
            'Maria Proponente da X',
            "111111111' OR 2 > 1 OR 'a'='b",
            "111111111' OR 1 > 2 OR 'a'='b",
            "11111111111'",
        ];

        foreach ([null, $this->saasAdmin->id, $this->admin->id, $this->manager->id] as $target) {
            $borrow = $target ? ['@permissionsUser' => $target] : [];
            $message = 'alvo: ' . ($target ?: 'nenhum');

            $this->assertSame([], $this->getFromApi('registration/find', ['@select' => $select] + $borrow), $message);
            $this->assertSame([], $this->getFromApi('registration/find', ['@select' => '*'] + $borrow), "{$message}, select *");
            $this->assertSame([], $this->getFromApi('chatMessage/find', ['@select' => 'id,payload'] + $borrow), "{$message}, chat");

            foreach ($keywords as $keyword) {
                $this->assertSame([], $this->getFromApi('registration/find', ['@select' => $select, '@keyword' => $keyword] + $borrow), "{$message}, termo: {$keyword}");
            }
        }
    }

    /**
     * O filtro por avaliador informa o id como inteiro (Controllers\Opportunity::apiFindEvaluations)
     */
    function testIntegerTargetDoesNotRaiseWarnings()
    {
        $this->createScenario();
        $id = $this->registration->id;
        $raised = [];
        set_error_handler(function ($level, $message) use (&$raised) {
            $raised[] = $message;
            return true;
        });

        try {
            foreach ([$this->admin, $this->saasAdmin] as $requester) {
                $this->login($requester);
                $this->assertSame([$id], $this->findIds(Registration::class, ['id' => "EQ({$id})", '@permissionsUser' => (int) $this->manager->id]));
            }
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], preg_grep('/ctype_digit/', $raised));
    }
}
