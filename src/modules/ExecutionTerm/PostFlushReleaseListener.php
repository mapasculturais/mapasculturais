<?php

namespace ExecutionTerm;

use Doctrine\ORM\Event\PostFlushEventArgs;

/**
 * Ouvinte Doctrine que executa, após cada flush, as reimportações
 * enfileiradas pela liberação automática do termo de execução
 * (T5 do épico #149 — RF-A35; ADR-0021, item 5).
 *
 * Por que postFlush: o insert do arquivo (`File::_postPersist`) acontece NO
 * MEIO do commit do Doctrine e o `save:after` da dispensa acontece ANTES do
 * flush dos metadados (Entity::save). A reimportação
 * (importPreviousPhaseRegistrations) cria inscrições e chama em->clear(),
 * o que não pode ocorrer durante o commit — entidades pendentes de insert
 * na mesma unidade de trabalho seriam perdidas. O postFlush é o ponto
 * documentado pelo Doctrine como seguro para novas escritas (um novo flush
 * disparado aqui é válido).
 *
 * Registrado sob demanda (Module::ensurePostFlushListener), somente quando
 * há alguma liberação enfileirada no request.
 */
class PostFlushReleaseListener
{
    public function postFlush(PostFlushEventArgs $args): void
    {
        Module::processPendingReleases();
    }
}
