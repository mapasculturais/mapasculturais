<?php

namespace ExecutionTerm;

use MapasCulturais\UserInterface;

/**
 * Grant request-scoped para o upload do termo de execução (ADR-0022).
 *
 * A inscrição selecionada (status 10) está fora do DRAFT, então o
 * `Registration::canUserModify` nativo nega o `File::canUserCreate`
 * (`File.php:201-205` delega a `owner->canUser('modify')`). Para o proponente
 * poder anexar o termo, o hook de rota `POST(registration.upload):before`
 * (prioridade 0) valida grupo, exigência, dono e prazo — e só então chama
 * `UploadGrant::allow()`. O hook `entity(Registration).canUser(modify)`
 * retorna true exclusivamente enquanto o grant estiver ativo, ou seja, apenas
 * durante o request de upload já validado.
 *
 * O estado é um estático de request (PHP-FPM é stateless por request): fora
 * do request de upload o grant não existe e nenhuma permissão extra é dada.
 */
class UploadGrant
{
    private static ?int $registration_id = null;
    private static ?int $user_id = null;

    public static function allow(int $registration_id, int $user_id): void
    {
        self::$registration_id = $registration_id;
        self::$user_id = $user_id;
    }

    public static function isAllowed(int $registration_id, UserInterface $user): bool
    {
        return self::$registration_id === $registration_id
            && self::$user_id === $user->id;
    }

    /**
     * Limpa o grant. Em produção o processo morre com o request, então o
     * estático nunca vaza; em testes (processo único simulando vários
     * requests), chame reset() entre requests simulados.
     */
    public static function reset(): void
    {
        self::$registration_id = null;
        self::$user_id = null;
    }
}
