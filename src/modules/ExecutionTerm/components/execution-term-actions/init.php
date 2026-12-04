<?php
/**
 * Componente: execution-term-actions (T4 do épico #149 — RF-A34).
 *
 * Modal ÚNICA de ações do GESTOR sobre a exigência do termo de execução,
 * por inscrição, na lista de inscritos da fase final (QA #156/#157 —
 * redesign aprovado pelo PO: a coluna passa a ter UM botão por inscrição
 * selecionada, cujo clique abre esta modal):
 * - prazo global da fase, como referência (em negrito);
 * - prazo INDIVIDUAL de envio (metadado `executionTermDeadline`, que
 *   prevalece sobre o global da fase — `ExecutionTerm\Term::deadline()`):
 *   definição/prorrogação (data/hora) e remoção (volta a vigorar o global);
 * - dispensa da inscrição da exigência (`executionTermExempt`, com
 *   confirmação) e remoção da dispensa.
 *
 * Abertura (interface pública, mesmo padrão do
 * opportunity-appeal-correction-assignment):
 *
 *     window.dispatchEvent(new CustomEvent(
 *         'execution-term-actions:open',
 *         {
 *             detail: {
 *                 // inscrição da FASE FINAL (Entity do SDK ou objeto com
 *                 // ao menos {id, number}). O estado atual da linha
 *                 // (executionTermDeadline / executionTermExempt) é
 *                 // carregado aqui para a modal abrir preenchida.
 *                 registration: Entity|{id, number?, executionTermDeadline?, executionTermExempt?},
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
 *   final (janela global; o fechamento é o prazo de referência da coluna e
 *   da modal, e a abertura decide a cor neutra do botão antes da janela);
 *   consumido também pela opportunity-registrations-table para decidir se
 *   a coluna "Termo de execução" aparece.
 *
 * Backend consumido (controller próprio do módulo — ver docblock de
 * ExecutionTerm\Controllers\TermActions):
 * - POST /executionTerm/extendDeadline/{id}   { deadline: "Y-m-d H:i:s"|"" }
 *   (payload vazio remove o prazo individual — "Remover prazo individual")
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
