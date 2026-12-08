<?php

/*
 * R09 (#165): duas listas em vocabulários distintos (verificado — as props do
 * opportunity-registrations-table não estão invertidas):
 *
 * - $visibleColumns → prop `avaliableColumns`: filtra os headers por
 *   `item.value` (opportunity-registrations-table/script.js:450-454). A coluna
 *   de agente tem `value: 'owner?.name'` (init da tabela de inscrições), então
 *   a lista precisa desse valor exato — com owner.name (sem o "?") a coluna
 *   era silenciosamente descartada da aba Resultados.
 * - $columns → prop `visibleColumns`: slugs das colunas visíveis por padrão
 *   (o slug da coluna de agente é 'agent'), usadas como fallback quando não há
 *   config global salva pelo gestor.
 */
$visibleColumns = [
    'category',
    'number',
    'owner?.name',
    'proponentType',
    'range',
    'score',
    'status',
    // R09 (#165) — aceite: colunas que o gestor pode marcar na fase final e
    // precisam chegar à aba pública. Sem elas, o filtro por item.value
    // descartava silenciosamente a seleção do gestor (data de envio, médias
    // do método de avaliação e o resultado consolidado da fase).
    'sentTimestamp',
    'averageOriginalScore',
    'averageCorrectedScore',
    'consolidatedResult',
];

$columns = [
    'category',
    'number',
    'agent',
    'proponentType',
    'range',
    'score',
    'status'
];

$app->applyHook('component(opportunity-results-table).visibleColumns', [&$visibleColumns]);

$this->jsObject['config']['opportunityResultsTable']['visibleColumns'] = $visibleColumns;
$this->jsObject['config']['opportunityResultsTable']['columns'] = $columns;