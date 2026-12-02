<?php
/**
 * Componente: execution-term-actions (T4 do épico #149 — RF-A34).
 *
 * Modal de ações do GESTOR sobre a exigência do termo de execução, por
 * inscrição, na lista de inscritos da fase final:
 * - prorrogar o prazo de envio (metadado individual `executionTermDeadline`,
 *   que prevalece sobre o global da fase — `ExecutionTerm\Term::deadline()`);
 * - dispensar a inscrição da exigência (`executionTermExempt`, com
 *   confirmação) e remover a dispensa.
 *
 * Abertura (interface pública, mesmo padrão do
 * opportunity-appeal-correction-assignment):
 *
 *     window.dispatchEvent(new CustomEvent(
 *         'execution-term-actions:open',
 *         {
 *             detail: {
 *                 // inscrição da FASE FINAL (Entity do SDK ou objeto com
 *                 // ao menos {id, number}).
 *                 registration: Entity|{id, number?},
 *
 *                 // 'extend' (prorrogar prazo) | 'exempt' (dispensar) |
 *                 // 'removeExemption' (remover dispensa).
 *                 mode: 'extend'|'exempt'|'removeExemption',
 *
 *                 // id da fase final em contexto (chave do config).
 *                 phaseId: number,
 *
 *                 // callback opcional disparado após cada gravação
 *                 // (a tabela passa o refresh da linha/lista).
 *                 onSaved?: (payload) => void,
 *             }
 *         }
 *     ));
 *
 * Requisitos:
 * - A view deve importar e renderizar o componente uma única vez:
 *   `$this->import('execution-term-actions');` seguido de
 *   `<execution-term-actions></execution-term-actions>`
 *   (o listener do evento é registrado no mounted() do Vue).
 * - As ações só ficam habilitadas quando a oportunidade em contexto é a
 *   fase final, com a exigência ativa, e o usuário tem `@control` nela —
 *   gate espelhado de ExecutionTerm\Module::isTermActionsContext(); a
 *   presença da chave em `contexts` JÁ carrega a checagem de permissão.
 *   O servidor recheca `@control` em cada ação do controller executionTerm.
 *
 * Config injetada ($MAPAS.config.executionTermActions):
 * - `contexts[phaseId] = {windowOpen, windowClose}` — contexto da fase
 *   final (prazo global, exibido no modal como referência da prorrogação);
 *   consumido também pela opportunity-registrations-table para decidir se
 *   a coluna "Termo de execução" aparece.
 *
 * Backend consumido (controller próprio do módulo — ver docblock de
 * ExecutionTerm\Controllers\TermActions):
 * - POST /executionTerm/extendDeadline/{id}   { deadline: "Y-m-d H:i:s"|"" }
 * - POST /executionTerm/exempt/{id}
 * - POST /executionTerm/removeExemption/{id}
 *
 * @var MapasCulturais\App $app
 * @var MapasCulturais\Themes\BaseV2\Theme $this
 */

$config = [
    // phaseId (fase final) => {windowOpen, windowClose} — presente somente
    // em contexto elegível (fase final + exigência ativa + @control).
    'contexts' => new stdClass(),
];

if (\ExecutionTerm\Module::isTermActionsContext($this)) {
    $opportunity = $this->controller->requestedEntity;
    $phase_id = (int) $opportunity->id;

    $normalize = function ($value) {
        return $value instanceof DateTime ? $value->format('Y-m-d H:i:s') : ($value ?: null);
    };

    $config['contexts']->{$phase_id} = [
        'windowOpen' => $normalize($opportunity->executionTermWindowOpen),
        'windowClose' => $normalize($opportunity->executionTermWindowClose),
    ];
}

$app->applyHook('component(execution-term-actions).config', [&$config]);

$this->jsObject['config']['executionTermActions'] = $config;
