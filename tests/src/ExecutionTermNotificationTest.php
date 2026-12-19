<?php

namespace Tests;

use DateTime;
use ExecutionTerm\Term;
use ExecutionTerm\UploadGrant;
use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\User;
use MapasCulturais\Exceptions\Halt;
use Symfony\Component\Mime\Email;
use Tests\Abstract\TestCase;
use Tests\Builders\PhasePeriods\Open;
use Tests\Mailer\TestTransport;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RegistrationBuilder;
use Tests\Traits\RequestFactory;
use Tests\Traits\UserDirector;

/**
 * T6 do épico #149 (RF-A36): notificações do termo de execução —
 * notificação interna (sempre) + e-mail (gated por SEND_MAIL_EXECUTION_TERM)
 * ao proponente dono da inscrição, em 3 eventos:
 *
 * (1) ABERTURA do prazo — transição da configuração da fase final para
 *     "completa" (exigência ativa + janela) ou alteração da janela; só as
 *     selecionadas sem termo e sem dispensa recebem; idempotente;
 * (2) PRORROGAÇÃO individual — mudança do executionTermDeadline (criado ou
 *     alterado; remoção não notifica);
 * (3) LEMBRETE de vencimento — job diário ExecutionTermReminder: só quem
 *     está na janela de lembrete (3 dias), sem arquivo e sem dispensa;
 *     idempotente pelo metadado executionTermReminderSent (prazo vigente
 *     lembrado — prorrogação re-habilita o lembrete);
 * (4) gate de e-mail desligado → sem e-mail, com notificação interna
 *     (mesmo recorte do precedente OpportunityAppealPhase).
 */
class ExecutionTermNotificationTest extends TestCase
{
    use OpportunityBuilder,
        RegistrationBuilder,
        RequestFactory,
        UserDirector;

    private array $temporary_files = [];

    protected function setUp(): void
    {
        parent::setUp();

        $app = App::i();
        $app->clearHooks('mailer.transport');
        $app->hook('mailer.transport', function (&$transport) {
            $transport = new TestTransport;
        });
        $app->config['mailer.from'] = 'test@mapasculturais.org';
        $_ENV['SEND_MAIL_EXECUTION_TERM'] = 'true';
        TestTransport::reset();
    }

    protected function tearDown(): void
    {
        foreach ($this->temporary_files as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        unset($_ENV['SEND_MAIL_EXECUTION_TERM']);
        parent::tearDown();
    }

    // ================= helpers de cenário =================

    /**
     * Cria a oportunidade SEM a configuração do termo e devolve
     * [admin, fase final].
     */
    private function createOpportunity(): array
    {
        $admin = $this->userDirector->createUser('admin');
        $this->login($admin);

        /** @var Opportunity $first_phase */
        $first_phase = $this->opportunityBuilder
            ->reset(owner: $admin->profile, owner_entity: $admin->profile)
            ->fillRequiredProperties()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->done()
            ->save()
            ->getInstance();

        return [$admin, $first_phase->lastPhase];
    }

    /**
     * Ativa (ou altera) a configuração do termo na fase final e salva —
     * é o salvamento que dispara a notificação de abertura.
     */
    private function saveTermConfig(Opportunity $last_phase, ?DateTime $window_open, ?DateTime $window_close): void
    {
        $last_phase->executionTermRequired = true;
        $last_phase->executionTermWindowOpen = $window_open;
        $last_phase->executionTermWindowClose = $window_close;
        $last_phase->save(true);
    }

    private function createSelectedRegistration(Opportunity $last_phase, User $proponent): Registration
    {
        /** @var Registration $registration */
        $registration = $this->registrationBuilder
            ->reset($last_phase, $proponent->profile)
            ->fillRequiredProperties()
            ->save()
            ->getInstance();

        $registration->send();
        $registration->setStatusToApproved(true);

        return $registration;
    }

    private function createSentRegistration(Opportunity $last_phase, User $proponent): Registration
    {
        /** @var Registration $registration */
        return $this->registrationBuilder
            ->reset($last_phase, $proponent->profile)
            ->fillRequiredProperties()
            ->send()
            ->getInstance();
    }

    private function reload(Registration $registration): Registration
    {
        $app = App::i();
        $id = $registration->id;
        $app->em->clear();

        return $app->repo('Registration')->find($id);
    }

    // ================= helpers de asserção =================

    private function countNotifications(int $user_id): int
    {
        return (int) App::i()->conn->fetchScalar("SELECT count(*) FROM notification WHERE user_id = {$user_id}");
    }

    private function lastNotificationMessage(int $user_id): ?string
    {
        $message = App::i()->conn->fetchOne(
            "SELECT message FROM notification WHERE user_id = :user_id ORDER BY id DESC LIMIT 1",
            ['user_id' => $user_id]
        );

        return $message === false ? null : (string) $message;
    }

    private function lastEmailTo(string $email): ?Email
    {
        $found = null;
        foreach (TestTransport::getSentMessages() as $sent) {
            $original = $sent->getOriginalMessage();
            if (!$original instanceof Email) {
                continue;
            }
            foreach ($original->getTo() as $address) {
                if ($address->getAddress() === $email) {
                    $found = $original;
                }
            }
        }

        return $found;
    }

    /**
     * Executa a fila de jobs de forma limitada: executeJob() faz (int) no
     * id md5 do job — ids começando com [a-f] viram 0 e quebrariam o while
     * do processJobs padrão (o job ExecutionTermReminder tem id constante).
     * O laço executa cada job devido uma vez por passada; como o lembrete é
     * recorrente e reagenda para +1 dia (sempre <= 2100), cada passada o
     * executa de novo — por isso o teste de idempotência conta as
     * notificações entre DUAS chamadas deste helper.
     */
    private function runJobs(int $max_jobs = 10): void
    {
        $app = App::i();
        $current_loggedin_user = $app->user;

        for ($i = 0; $i < $max_jobs; $i++) {
            if ($app->executeJob('2100-01-01 00:00') === false) {
                break;
            }
        }

        $this->login($current_loggedin_user);
    }

    /**
     * Upload do termo pelo proponente (mesmo padrão do
     * ExecutionTermDeadlineTest::uploadTerm).
     */
    private function uploadTerm(Registration $registration): array
    {
        $app = $this->app;
        $content = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\nxref\n0 1\n0000000000 65535 f \ntrailer<</Size 1/Root 1 0 R>>\nstartxref\n0\n%%EOF\n";

        $tmp_path = tempnam(sys_get_temp_dir(), 'term-upload-');
        file_put_contents($tmp_path, $content);
        $this->temporary_files[] = $tmp_path;

        $files_backup = $_FILES;
        $_FILES = [
            Term::GROUP => [
                'error' => UPLOAD_ERR_OK,
                'name' => 'termo.pdf',
                'type' => 'application/pdf',
                'tmp_name' => $tmp_path,
                'size' => strlen($content),
            ],
        ];

        $app->request = $this->requestFactory->mapasPOST('registration', 'upload', [$registration->id]);
        $app->response = new \Slim\Psr7\Response();

        try {
            $controller = $app->controller('registration');
            $controller->setRequestData(['id' => $registration->id]);
            $controller->callAction('POST', 'upload', []);
        } catch (Halt) {
        } finally {
            $_FILES = $files_backup;
        }

        $body = $app->response->getBody();
        $body->rewind();

        return [
            'status' => $app->response->getStatusCode(),
            'body' => json_decode($body->getContents(), true),
        ];
    }

    private function extendDeadline(int $registration_id, string $deadline): array
    {
        $app = App::i();
        $app->reset();
        $app->run($this->requestFactory->POST('executionTerm', 'extendDeadline', [$registration_id], ['deadline' => $deadline]), false);

        return [
            'status' => $app->response->getStatusCode(),
            'body' => json_decode((string) $app->response->getBody(), true),
        ];
    }

    // ================= (1) abertura do prazo =================

    function testOpeningNotifiesSelectedProponents()
    {
        [$admin, $last_phase] = $this->createOpportunity();

        $selected_owner = $this->userDirector->createUser();
        $not_selected_owner = $this->userDirector->createUser();
        $selected = $this->createSelectedRegistration($last_phase, $selected_owner);
        $not_selected = $this->createSentRegistration($last_phase, $not_selected_owner);

        TestTransport::reset();
        $selected_before = $this->countNotifications($selected_owner->id);
        $not_selected_before = $this->countNotifications($not_selected_owner->id);

        // Ativação da exigência com a janela completa → abertura do prazo
        $this->saveTermConfig($last_phase, new DateTime('-1 day'), new DateTime('+10 days'));

        $this->assertSame(
            $selected_before + 1,
            $this->countNotifications($selected_owner->id),
            'A inscrição selecionada deve receber exatamente 1 notificação de abertura.'
        );

        $message = $this->lastNotificationMessage($selected_owner->id);
        $this->assertStringContainsString('termo de execução', $message);
        $this->assertStringContainsString($selected->number, $message);

        $this->assertSame(
            $not_selected_before,
            $this->countNotifications($not_selected_owner->id),
            'A inscrição NÃO selecionada não pode receber a notificação de abertura.'
        );

        // E-mail da abertura somente para a selecionada
        $email = $this->lastEmailTo($selected_owner->email);
        $this->assertNotNull($email, 'A inscrição selecionada deve receber o e-mail de abertura.');
        $this->assertStringContainsString('aberto', (string) $email->getSubject());
        $this->assertStringContainsString($selected->number, (string) $email->getHtmlBody());
        $this->assertNull($this->lastEmailTo($not_selected_owner->email), 'A não selecionada não pode receber e-mail de abertura.');
    }

    function testOpeningIsIdempotentAndNotifiesAgainOnWindowChange()
    {
        [$admin, $last_phase] = $this->createOpportunity();

        $owner = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $owner);

        $this->saveTermConfig($last_phase, new DateTime('-1 day'), new DateTime('+10 days'));
        $this->assertSame(1, $this->countNotifications($owner->id), 'A abertura deve notificar uma vez.');

        // Regravar a mesma configuração NÃO re-notifica (anti-spam)
        $last_phase->save(true);
        $this->assertSame(1, $this->countNotifications($owner->id), 'Salvar sem mudar a janela não pode re-notificar.');

        // Alterar a janela é uma nova abertura → notifica de novo
        $last_phase->executionTermWindowClose = new DateTime('+20 days');
        $last_phase->save(true);
        $this->assertSame(2, $this->countNotifications($owner->id), 'Alterar a janela deve notificar novamente.');
    }

    function testOpeningSkipsExemptAndSentRegistrations()
    {
        [$admin, $last_phase] = $this->createOpportunity();
        $this->saveTermConfig($last_phase, new DateTime('-1 day'), new DateTime('+10 days'));

        // Inscrições criadas DEPOIS da abertura não receberam a notificação
        // de abertura (a transição já ocorreu); aqui o recorte testado é o
        // de uma NOVA abertura (alteração da janela) sobre os estados atuais.
        $exempt_owner = $this->userDirector->createUser();
        $sent_owner = $this->userDirector->createUser();
        $exempt = $this->createSelectedRegistration($last_phase, $exempt_owner);
        $sent = $this->createSelectedRegistration($last_phase, $sent_owner);

        // Dispensa manual (gravação direta, sem o controller) e envio do termo
        $app = App::i();
        $app->disableAccessControl();
        $exempt->executionTermExempt = true;
        $exempt->save(true);
        $app->enableAccessControl();

        $this->login($sent_owner);
        $upload = $this->uploadTerm($sent);
        $this->assertEquals(200, $upload['status'], 'O upload do termo deve ser aceito com a janela aberta.');
        UploadGrant::reset();

        $this->login($admin);
        $exempt_before = $this->countNotifications($exempt_owner->id);
        $sent_before = $this->countNotifications($sent_owner->id);

        // Nova abertura (janela alterada)
        $last_phase->executionTermWindowClose = new DateTime('+15 days');
        $last_phase->save(true);

        $this->assertSame($exempt_before, $this->countNotifications($exempt_owner->id),
            'Inscrição dispensada não recebe a notificação de abertura.');
        $this->assertSame($sent_before, $this->countNotifications($sent_owner->id),
            'Inscrição que já enviou o termo não recebe a notificação de abertura.');
    }

    // ================= (2) prorrogação individual =================

    function testDeadlineExtensionNotifiesOwner()
    {
        [$admin, $last_phase] = $this->createOpportunity();

        $owner = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $owner);
        $this->saveTermConfig($last_phase, new DateTime('-1 day'), new DateTime('+10 days'));

        $before = $this->countNotifications($owner->id);
        TestTransport::reset();

        $response = $this->extendDeadline($registration->id, (new DateTime('+20 days'))->format('Y-m-d H:i:s'));

        $this->assertEquals(200, $response['status'], 'A prorrogação pelo gestor deve ser aceita.');
        $this->assertSame($before + 1, $this->countNotifications($owner->id),
            'A prorrogação deve gerar exatamente 1 notificação interna ao proponente.');

        $message = $this->lastNotificationMessage($owner->id);
        $this->assertStringContainsString('prorrogado', $message);
        $this->assertStringContainsString($registration->number, $message);

        $email = $this->lastEmailTo($owner->email);
        $this->assertNotNull($email, 'A prorrogação deve disparar e-mail ao proponente.');
        $this->assertStringContainsString('prorrogado', (string) $email->getSubject());
    }

    function testDeadlineRemovalDoesNotNotify()
    {
        [$admin, $last_phase] = $this->createOpportunity();

        $owner = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $owner);
        $this->saveTermConfig($last_phase, new DateTime('-1 day'), new DateTime('+10 days'));

        $response = $this->extendDeadline($registration->id, (new DateTime('+20 days'))->format('Y-m-d H:i:s'));
        $this->assertEquals(200, $response['status']);

        $before = $this->countNotifications($owner->id);
        TestTransport::reset();

        // Remoção do prazo individual: sem notificação e sem e-mail
        $response = $this->extendDeadline($registration->id, '');

        $this->assertEquals(200, $response['status'], 'A remoção do prazo individual deve ser aceita.');
        $this->assertSame($before, $this->countNotifications($owner->id),
            'A remoção do prazo individual não pode notificar.');
        $this->assertSame(0, TestTransport::getMessagesCount(),
            'A remoção do prazo individual não pode disparar e-mail.');
    }

    // ================= (3) lembrete de vencimento (job diário) =================

    function testReminderJobNotifiesOnlyDueRegistrations()
    {
        [$admin, $last_phase] = $this->createOpportunity();

        // Janela fecha em 2 dias → dentro da janela de lembrete (3 dias)
        $this->saveTermConfig($last_phase, new DateTime('-10 days'), new DateTime('+2 days'));

        $due_owner = $this->userDirector->createUser();
        $exempt_owner = $this->userDirector->createUser();
        $sent_owner = $this->userDirector->createUser();
        $not_selected_owner = $this->userDirector->createUser();

        $due = $this->createSelectedRegistration($last_phase, $due_owner);
        $exempt = $this->createSelectedRegistration($last_phase, $exempt_owner);
        $sent = $this->createSelectedRegistration($last_phase, $sent_owner);
        $not_selected = $this->createSentRegistration($last_phase, $not_selected_owner);

        // Dispensada
        $app = App::i();
        $app->disableAccessControl();
        $exempt->executionTermExempt = true;
        $exempt->save(true);
        $app->enableAccessControl();

        // Com termo enviado
        $this->login($sent_owner);
        $upload = $this->uploadTerm($sent);
        $this->assertEquals(200, $upload['status']);
        UploadGrant::reset();

        // Fora da janela de lembrete: outra fase final com prazo em +10 dias
        $this->login($admin);
        [, $other_last_phase] = $this->createOpportunity();
        $this->saveTermConfig($other_last_phase, new DateTime('-10 days'), new DateTime('+10 days'));
        $far_owner = $this->userDirector->createUser();
        $far = $this->createSelectedRegistration($other_last_phase, $far_owner);

        TestTransport::reset();
        $baseline = [
            'due' => $this->countNotifications($due_owner->id),
            'exempt' => $this->countNotifications($exempt_owner->id),
            'sent' => $this->countNotifications($sent_owner->id),
            'not_selected' => $this->countNotifications($not_selected_owner->id),
            'far' => $this->countNotifications($far_owner->id),
        ];

        $this->runJobs();

        $this->assertSame($baseline['due'] + 1, $this->countNotifications($due_owner->id),
            'O lembrete deve ser enviado a quem está na janela, sem arquivo e sem dispensa.');
        $this->assertStringContainsString('vence em', (string) $this->lastNotificationMessage($due_owner->id));

        $this->assertSame($baseline['exempt'], $this->countNotifications($exempt_owner->id),
            'Inscrição dispensada não recebe lembrete.');
        $this->assertSame($baseline['sent'], $this->countNotifications($sent_owner->id),
            'Inscrição com termo enviado não recebe lembrete.');
        $this->assertSame($baseline['not_selected'], $this->countNotifications($not_selected_owner->id),
            'Inscrição não selecionada não recebe lembrete.');
        $this->assertSame($baseline['far'], $this->countNotifications($far_owner->id),
            'Prazo fora da janela de lembrete (mais de 3 dias) não recebe lembrete.');

        $email = $this->lastEmailTo($due_owner->email);
        $this->assertNotNull($email, 'O lembrete deve disparar e-mail ao proponente.');
        $this->assertStringContainsString('perto do fim', (string) $email->getSubject());

        // Flag de idempotência persistida com o prazo vigente lembrado
        $reloaded = $this->reload($due);
        $this->assertNotNull($reloaded->executionTermReminderSent,
            'A flag de idempotência do lembrete deve ser gravada na inscrição.');
    }

    function testReminderJobIsIdempotentAndResendsAfterExtension()
    {
        [$admin, $last_phase] = $this->createOpportunity();
        $this->saveTermConfig($last_phase, new DateTime('-10 days'), new DateTime('+2 days'));

        $owner = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $owner);

        $this->runJobs();
        $after_first_run = $this->countNotifications($owner->id);
        $this->assertSame(1, $after_first_run, 'A primeira execução do job deve lembrar o proponente.');

        // Segunda execução: mesmo prazo vigente já lembrado → não reenvia
        $this->runJobs();
        $this->assertSame($after_first_run, $this->countNotifications($owner->id),
            'A segunda execução do job não pode reenviar o lembrete do mesmo prazo.');

        // Prorrogação muda o prazo vigente → notificação de prorrogação e
        // o lembrete volta a ser elegível para o NOVO prazo
        $response = $this->extendDeadline($registration->id, (new DateTime('+1 day'))->format('Y-m-d H:i:s'));
        $this->assertEquals(200, $response['status']);

        $after_extension = $this->countNotifications($owner->id);
        $this->assertSame($after_first_run + 1, $after_extension,
            'A prorrogação deve notificar o proponente.');

        $this->runJobs();
        $this->assertSame($after_extension + 1, $this->countNotifications($owner->id),
            'Após a prorrogação, o lembrete deve ser reenviado para o novo prazo.');
        $this->assertStringContainsString('vence em', (string) $this->lastNotificationMessage($owner->id));
    }

    // ================= (4) gate de e-mail =================

    function testMailGateDisabledSendsOnlyInternalNotification()
    {
        $_ENV['SEND_MAIL_EXECUTION_TERM'] = 'false';

        [$admin, $last_phase] = $this->createOpportunity();

        $owner = $this->userDirector->createUser();
        $registration = $this->createSelectedRegistration($last_phase, $owner);

        TestTransport::reset();
        $before = $this->countNotifications($owner->id);

        $this->saveTermConfig($last_phase, new DateTime('-1 day'), new DateTime('+10 days'));

        $this->assertSame($before + 1, $this->countNotifications($owner->id),
            'Com o gate de e-mail desligado, a notificação interna continua sendo criada.');
        $this->assertSame(0, TestTransport::getMessagesCount(),
            'Com o gate de e-mail desligado, nenhum e-mail pode ser enviado.');
    }
}
