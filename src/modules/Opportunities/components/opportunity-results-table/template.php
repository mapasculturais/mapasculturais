<?php
/**
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

use MapasCulturais\i;

$this->import('
    opportunity-registrations-table
');
?>

<?php
/*
 * R09 (#165): a aba Resultados consome a mesma config global de colunas que o
 * gestor salva na tabela de inscrições da publicação final. O identifier
 * `registrationsList` alinha a chave global do entity-table
 * (`opportunity-findRegistrations-<lastPhaseId>-registrationsList`) à chave
 * gravada pela UI do gestor (POST opportunity.saveTableColumnsConfig). Antes,
 * `registrationsResults` gerava uma chave que a UI nunca gravava — a seleção
 * do gestor não chegava à aba.
 *
 * A decisão do aceite foi de NÃO ratificar a precedência da config local
 * (localStorage do navegador do visitante): o visitor não escolhe colunas e
 * a config local é ignorada — `disable-columns-config` oculta o popover
 * "Configurar colunas" e força a precedência exclusiva do padrão global.
 *
 * As props NÃO estão invertidas (verificado no histórico, commit 823b175cc2):
 * `visibleColumns` do opportunity-registrations-table espera SLUGS (lista
 * `columns`: number, agent, ...) e `avaliableColumns` filtra headers por
 * `item.value` (lista `visibleColumns`: number, owner?.name, ...).
 */
?>
<opportunity-registrations-table :phase="lastPhase" identifier="registrationsList" :visible-columns="columns" :avaliable-columns="visibleColumns" hide-filters hide-sort status-not-editable hide-actions hide-title hide-header disable-columns-config></opportunity-registrations-table>