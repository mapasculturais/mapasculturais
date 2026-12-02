<?php

namespace ExecutionTerm;

use DateTime;
use MapasCulturais\App;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\RegistrationFile;

/**
 * Regras de domínio do termo de execução por inscrição (ADR-0020).
 *
 * O estado do termo é DERIVADO (não persistido): combina a exigência ativa
 * na fase final, a seleção vigente da inscrição, a dispensa manual
 * (metadado `executionTermExempt` — T4), o arquivo anexado e o prazo
 * vigente (individual — metadado `executionTermDeadline`, T4 — com
 * fallback ao global `executionTermWindowClose` da fase final).
 */
class Term
{
    const GROUP = 'executionTerm';

    const STATUS_DRAFT = 'draft';
    const STATUS_PENDING = 'pending';
    const STATUS_MISSED = 'missed';

    /**
     * A exigência se aplica à inscrição? (RF-A32 + regra de desseleção)
     *
     * Somente inscrição selecionada (status 10) na fase final de uma
     * oportunidade com a exigência ativa. Inscrição desselecionada após o
     * envio: a exigência deixa de se aplicar e o arquivo permanece como
     * histórico (não é removido).
     */
    public static function applies(Registration $registration): bool
    {
        $opportunity = $registration->opportunity;
        if (!$opportunity) {
            return false;
        }

        if (!$opportunity->isLastPhase || !$opportunity->executionTermRequired) {
            return false;
        }

        if ($registration->status !== Registration::STATUS_APPROVED) {
            return false;
        }

        // Dispensa manual (executionTermExempt — T4): a guarda de metadado
        // registrado protege a leitura caso o módulo esteja pela metade
        // (metadado não registrado lança exceção no acesso).
        if (self::isMetadataRegistered('executionTermExempt') && $registration->executionTermExempt) {
            return false;
        }

        return true;
    }

    /**
     * Inscrição da fase final correspondente à inscrição informada (mesmo
     * número), que é onde o termo é anexado e onde vigora a seleção.
     */
    public static function lastPhaseRegistration(Registration $registration): ?Registration
    {
        /** @var Registration|null $last_phase_registration */
        $last_phase_registration = $registration->lastPhase;

        return $last_phase_registration ?: null;
    }

    /**
     * Arquivo do termo anexado (grupo único — no máximo um).
     */
    public static function file(Registration $registration): ?RegistrationFile
    {
        $app = App::i();

        /** @var RegistrationFile|null */
        return $app->repo('RegistrationFile')->findOneBy([
            'owner' => $registration,
            'group' => self::GROUP,
        ]);
    }

    /**
     * Prazo vigente: o individual (`executionTermDeadline` — T4) prevalece
     * sobre o global (`executionTermWindowClose` da fase final). Sem valor
     * individual (ou sem o metadado registrado), cai no global sem quebrar.
     */
    public static function deadline(Registration $registration): ?DateTime
    {
        if (self::isMetadataRegistered('executionTermDeadline')) {
            $individual = $registration->executionTermDeadline;

            if ($individual instanceof DateTime) {
                return $individual;
            }

            if ($individual) {
                return new DateTime((string) $individual);
            }
        }

        $close = $registration->opportunity->executionTermWindowClose;

        return $close instanceof DateTime ? $close : ($close ? new DateTime((string) $close) : null);
    }

    /**
     * Abertura da janela de envio (sempre global da fase final).
     */
    public static function windowOpen(Registration $registration): ?DateTime
    {
        $open = $registration->opportunity->executionTermWindowOpen;

        return $open instanceof DateTime ? $open : ($open ? new DateTime((string) $open) : null);
    }

    /**
     * A janela de envio está aberta agora?
     */
    public static function isWindowOpen(Registration $registration): bool
    {
        $now = new DateTime();
        $open = self::windowOpen($registration);
        $close = self::deadline($registration);

        if ($open && $now < $open) {
            return false;
        }

        if ($close && $now > $close) {
            return false;
        }

        return true;
    }

    /**
     * Status derivado (ADR-0020, item 1 — não armazenado):
     * - 'pending' (Pendente): arquivo presente;
     * - 'missed' (Perdeu prazo): sem arquivo e prazo vigente fechado;
     * - 'draft' (Rascunho): sem arquivo e prazo vigente aberto;
     * - null: exigência não se aplica (não selecionada, dispensada ou sem
     *   exigência ativa).
     */
    public static function status(Registration $registration): ?string
    {
        if (!self::applies($registration)) {
            return null;
        }

        if (self::file($registration)) {
            return self::STATUS_PENDING;
        }

        $deadline = self::deadline($registration);
        if ($deadline && new DateTime() > $deadline) {
            return self::STATUS_MISSED;
        }

        return self::STATUS_DRAFT;
    }

    /**
     * Contexto da exigência para a tela de acompanhamento da inscrição
     * (componente execution-term): documento-modelo, prazo vigente, status e
     * arquivo atual. Retorna null quando a exigência não se aplica.
     */
    public static function context(Registration $registration): ?array
    {
        if (!self::applies($registration)) {
            return null;
        }

        $app = App::i();
        $model = $registration->opportunity->getFile('executionTermModel');
        $file = self::file($registration);

        $is_owner = false;
        $profile = $app->user->profile ?? null;
        if ($profile && $registration->owner && $profile->id === $registration->owner->id) {
            $is_owner = true;
        }

        return [
            'registrationId' => $registration->id,
            'status' => self::status($registration),
            'windowOpen' => self::windowOpen($registration)?->format('d/m/Y H:i'),
            'deadline' => self::deadline($registration)?->format('d/m/Y H:i'),
            'windowIsOpen' => self::isWindowOpen($registration),
            'isOwner' => $is_owner,
            'model' => $model ? ['url' => $model->url, 'name' => $model->name] : null,
            'file' => $file ? ['id' => $file->id, 'name' => $file->name, 'url' => $file->url] : null,
        ];
    }

    /**
     * Guarda para leitura dos metadados da T4: metadado não registrado
     * lança exceção no acesso (Traits/EntityMetadata.php:330).
     */
    private static function isMetadataRegistered(string $metakey): bool
    {
        return (bool) App::i()->getRegisteredMetadataByMetakey($metakey, Registration::class);
    }
}
