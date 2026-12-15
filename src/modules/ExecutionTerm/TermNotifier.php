<?php

namespace ExecutionTerm;

use MapasCulturais\App;
use MapasCulturais\Entities\Notification;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\User;
use MapasCulturais\i;

/**
 * Notificações do termo de execução (T6 do épico #149 — RF-A36).
 *
 * Três eventos, sempre ao proponente dono da inscrição:
 * - opening: abertura do prazo (transição da configuração da fase final —
 *   ver Module::notifyOpeningOnTransition);
 * - extension: prorrogação individual (mudança do executionTermDeadline —
 *   ver Module::notifyDeadlineExtension);
 * - reminder: lembrete perto do vencimento (job diário Jobs\TermReminder).
 *
 * Precedente: OpportunityAppealPhase\AppealReview\Notifier (Notification
 * entity + createAndSendMailMessage com renderMustacheTemplate).
 *
 * Gate: a config `sendMailNotification.executionTerm` (env
 * SEND_MAIL_EXECUTION_TERM, default false) cobre SOMENTE o e-mail — a
 * notificação interna é sempre criada (mesmo recorte do precedente:
 * Notifier.php:235-244 + testNotifierRespectsMailConfigDisabled).
 */
class TermNotifier
{
    const EVENT_OPENING = 'opening';
    const EVENT_EXTENSION = 'extension';
    const EVENT_REMINDER = 'reminder';

    /**
     * Abertura do prazo: notifica os proponentes das inscrições
     * SELECIONADAS sob a exigência na fase final. Exclui as dispensadas e
     * as que já enviaram o termo (a mensagem pede o envio — notificar quem
     * já enviou seria spam na reconfiguração da janela).
     */
    public static function notifyOpening(Opportunity $last_phase): void
    {
        $app = App::i();

        $registrations = $app->em->createQuery('
                SELECT r FROM MapasCulturais\Entities\Registration r
                WHERE r.opportunity = :opportunity AND r.status = 10
                ORDER BY r.id ASC')
            ->setParameter('opportunity', $last_phase)
            ->getResult();

        foreach ($registrations as $registration) {
            if (!Term::applies($registration) || Term::file($registration)) {
                continue;
            }

            self::notify($registration, self::EVENT_OPENING);
        }
    }

    /**
     * Prorrogação individual do prazo (mudança do executionTermDeadline).
     * Inscrições fora da exigência (não selecionadas ou dispensadas) não
     * recebem — o recorte é o mesmo de Term::applies.
     */
    public static function notifyExtension(Registration $registration): void
    {
        if (!Term::applies($registration)) {
            return;
        }

        self::notify($registration, self::EVENT_EXTENSION);
    }

    /**
     * Lembrete de vencimento (job diário). O recorte de elegibilidade
     * (janela de 3 dias, sem arquivo, sem dispensa, ainda não lembrada) é
     * feito pelo job; aqui só o envio.
     */
    public static function notifyReminder(Registration $registration): void
    {
        self::notify($registration, self::EVENT_REMINDER);
    }

    private static function notify(Registration $registration, string $event): void
    {
        $user = $registration->getOwnerUser();
        if (!$user instanceof User || $user->is('guest')) {
            return;
        }

        $opportunity = $registration->opportunity;
        $deadline = Term::deadline($registration)?->format('d/m/Y H:i') ?? '';
        $window_open = Term::windowOpen($registration)?->format('d/m/Y H:i') ?? '';

        $message = match ($event) {
            self::EVENT_OPENING => sprintf(
                i::__('Foi aberto o envio do termo de execução assinado da inscrição %s em %s. O envio pode ser feito de %s até %s.'),
                $registration->number,
                $opportunity->name,
                $window_open,
                $deadline
            ),
            self::EVENT_EXTENSION => sprintf(
                i::__('O prazo para envio do termo de execução da inscrição %s em %s foi prorrogado. Novo prazo: %s.'),
                $registration->number,
                $opportunity->name,
                $deadline
            ),
            default => sprintf(
                i::__('O prazo para envio do termo de execução da inscrição %s em %s vence em %s. Envie o termo assinado para não perder o prazo.'),
                $registration->number,
                $opportunity->name,
                $deadline
            ),
        };

        $notification_message = sprintf(
            '%s <a href="%s">%s</a>',
            $message,
            $registration->singleUrl,
            i::__('Acessar inscrição')
        );

        self::sendNotification($user, $notification_message);
        self::sendEmail($user, $registration, $event, $message);
    }

    private static function isMailEnabled(): bool
    {
        $module = App::i()->modules['ExecutionTerm'] ?? null;
        $default = false;
        if ($module instanceof Module) {
            $default = (bool) ($module->config['sendMailNotification.executionTerm'] ?? false);
        }

        return (bool) env('SEND_MAIL_EXECUTION_TERM', $default);
    }

    private static function sendNotification(User $user, string $message): void
    {
        $notification = new Notification;
        $notification->user = $user;
        $notification->message = $message;
        $notification->save(true);
    }

    private static function sendEmail(User $user, Registration $registration, string $event, string $message): void
    {
        if (!self::isMailEnabled()) {
            return;
        }

        $app = App::i();

        $email = null;
        if ($user->profile) {
            $email = $user->profile->emailPrivado ?? $user->profile->emailPublico ?? null;
        }
        $email = $email ?? $user->email;

        if (!$email) {
            return;
        }

        $opportunity = $registration->opportunity;

        $subject = match ($event) {
            self::EVENT_OPENING => sprintf(i::__('Envio do termo de execução aberto em %s'), $opportunity->name),
            self::EVENT_EXTENSION => sprintf(i::__('Prazo do termo de execução prorrogado em %s'), $opportunity->name),
            default => sprintf(i::__('Prazo do termo de execução perto do fim em %s'), $opportunity->name),
        };

        $params = [
            'siteName' => $app->siteName,
            'message' => $message,
            'opportunityName' => $opportunity->name,
            'opportunityUrl' => $opportunity->singleUrl,
            'registrationNumber' => $registration->number,
            'registrationUrl' => $registration->singleUrl,
            'windowOpen' => Term::windowOpen($registration)?->format('d/m/Y H:i'),
            'deadline' => Term::deadline($registration)?->format('d/m/Y H:i'),
        ];

        $app->createAndSendMailMessage([
            'from' => $app->config['mailer.from'],
            'to' => $email,
            'subject' => $subject,
            'body' => $app->renderMustacheTemplate("execution-term-{$event}.html", $params),
        ]);
    }
}
