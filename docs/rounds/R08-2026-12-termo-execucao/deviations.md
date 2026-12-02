# Deviations — R08: Termo de execução assinado

> Registro de desvios da rodada. Cada entrada: tripla factual (planejado → implementado → motivo nas palavras de quem decidiu) + link do documento de referência atualizado. Criado em 2026-12-01; fechado na reconciliação.

## 1. Validação da janela obrigatória (tarefa #154)

- **Planejado:** validação da janela obrigatória (exigência ativa sem abertura/fechamento) no hook `entity(Opportunity).save:before` (technical-design.md, T1 — "What to do", item de validação).
- **Implementado:** validação híbrida — `should_validate` nos metadados `executionTermWindowOpen/Close` + hook `entity(Opportunity).validationErrors` anexando o erro também ao `executionTermRequired`; o `save:before` ficou apenas com a limpeza dos campos ao desativar a exigência.
- **Motivo (palavras do implementador):** "o `PATCH_single` filtra erros apenas para campos presentes na requisição (`ControllerEntityActions.php:250-269`) — um PATCH do toggle sozinho passaria com a janela vazia; e exceção em `save:before` viraria erro 500 genérico, sem validação por campo".
- **Documento de referência atualizado:** `docs/rounds/R08-2026-12-termo-execucao/technical-design.md` (T1) — 2026-12-01.

## 2. Ações do gestor por inscrição, não no slot de ações em lote (tarefa #157)

- **Planejado:** ações de prorrogar prazo e dispensar no slot `#actions` da lista de inscritos (technical-design.md, T4 — "Fronteiras"; o desenho citava o precedente CA-21).
- **Implementado:** ações por linha — coluna "Termo de execução" na tabela + evento global + modal renderizado na view (precedente F1 da correção de notas); gravação via `Entity::save()` dentro de `disableAccessControl()` (padrão de `Registration::_setStatusTo()`), preservando EntityRevision.
- **Motivo (palavras do implementador):** "o slot `#actions` é a área de ações **em lote**; a tarefa exige ações **por inscrição** — o precedente correto para ação por linha é o F1 (coluna + evento global + modal); o CA-21 citado no desenho é lote". Sobre o save: "inscrições fora de rascunho não têm `canUser('modify')` nem para gestores — o padrão canônico é o de `_setStatusTo()`".
- **Documento de referência atualizado:** `docs/rounds/R08-2026-12-termo-execucao/technical-design.md` (T4) — 2026-12-02.

## 3. Ramo genérico da importação reestruturado (tarefa #158)

- **Planejado:** hook de candidatos aplicado nos dois ramos do método-hook de importação, "aditivo, sem mudar a DQL" (ADR-0021; technical-design.md, T5).
- **Implementado:** no ramo genérico, o laço streaming (`setMaxResults(1)` + `while`) foi substituído por materialização de ids + hook + `foreach`; filtros WHERE intactos — sem consumidor do hook, o conjunto importado é idêntico.
- **Motivo (palavras do implementador):** "com o laço anterior, um candidato removido pelo filtro faria a query retornar sempre o mesmo registro — loop infinito. Necessário, não cosmético."
- **Documento de referência atualizado:** `docs/rounds/R08-2026-12-termo-execucao/technical-design.md` (T5) — 2026-12-02.

## 4. Liberação automática via listener postFlush (tarefa #158)

- **Planejado:** liberação executada diretamente nos hooks `file(executionTerm).insert:after` e `entity(Registration).save:after` (ADR-0021 item 5; technical-design.md, T5).
- **Implementado:** os hooks apenas enfileiram (fila request-scoped); a reimportação executa num listener Doctrine `postFlush` (`ExecutionTerm\PostFlushReleaseListener`), com dreno antes do processamento (anti-reentrância) e reanexação do owner do arquivo após o `em->clear()` da importação.
- **Motivo (palavras do implementador):** "o insert do arquivo ocorre no meio do commit do Doctrine e o save:after antes do flush dos metadados; o `em->clear()` da rotina de importação no meio do commit descartaria inserts pendentes. O postFlush é o ponto seguro."
- **Documento de referência atualizado:** `docs/rounds/R08-2026-12-termo-execucao/technical-design.md` (T5) — 2026-12-02.

## 5. Descoberta de fases de destino por query própria — workaround de bug pré-existente (tarefa #158)

- **Planejado:** liberação nas "fases posteriores da linha" usando a navegação existente (`getDownstreamMainPhases` / cadeia `nextPhase`).
- **Implementado:** query própria `getDownstreamReportingPhases` para localizar as fases de acompanhamento/prestação posteriores à fase final.
- **Motivo (palavras do implementador):** "bug pré-existente: o getter `entity(Opportunity).get(lastPhase)` usa `return $this` em vez de atribuir `$value` (OpportunityPhases/Module.php:1116) — o retorno é descartado pelo sistema de hooks, `lastPhase` da fase final fica null e o `nextPhase` dela é zerado. Não corrigido aqui (mudaria a cascata de sync — fora de escopo); documentado no docblock."
- **Encaminhamento:** bug registrado como product-feedback (issue própria, label `product-feedback`) — correção fora do escopo da R08.
- **Documento de referência atualizado:** `docs/rounds/R08-2026-12-termo-execucao/technical-design.md` (T5) — 2026-12-02.
