# 0021. Bloqueio de progressão por termo de execução: filtro de candidatos em OpportunityPhases + guarda de alta prioridade no createExecutionRequest, com liberação automática por reimportação explícita

**Status:** Current
**Round:** R08 (épica #149; RF-A35 do PRD)

> **Nota de reconciliação (2026-12-07):** a decisão permanece Current, com três ajustes de implementação registrados como desvios da R08 (deviations.md #3, #4, #5): (a) no ramo genérico da importação, o laço streaming (`setMaxResults(1)` + `while`) foi substituído por materialização de ids + hook + `foreach` — com um filtro externo removendo candidatos, o laço anterior cairia em loop infinito (#3); (b) a liberação automática do item 5 não executa diretamente em `insert:after`/`save:after` — os hooks apenas enfileiram numa fila request-scoped e a reimportação executa num listener Doctrine `postFlush` (`ExecutionTerm\PostFlushReleaseListener`), porque o `em->clear()` da rotina de importação no meio do commit descartaria inserts pendentes (#4); (c) a descoberta das "fases de destino aplicáveis da linha" usa a query própria `getDownstreamReportingPhases` — workaround do bug pré-existente #162 (getter `entity(Opportunity).get(lastPhase)` com `return $this`, descartado pelo sistema de hooks, zerando o `nextPhase` da fase final) (#5). Os itens 1–4 e as consequências seguem como decididos.

## Contexto

Com `executionTermBlocksProgression` ligado, a inscrição selecionada sem termo e sem dispensa não pode entrar na fase de execução (RF-A18) nem na prestação final de informações (RF-A29). Os dois caminhos de entrada são estruturalmente diferentes:

- **Prestação final / fases de acompanhamento**: importação por sync. O método-hook `Entities\Opportunity::importPreviousPhaseRegistrations` (`OpportunityPhases/Module.php:1610+`) é chamado pela sync (`:1457`) e por ação manual (`:1307`). A seleção de elegíveis é **DQL fixa** — no ramo de prestação final (`:1779-1796`) é literalmente `r1.status = 10` na `lastPhase`, sem passar por `getPreviousPhaseQualificationDql` (`:506-538`) e **sem nenhum hook** no ponto de seleção. `removeOrphanRegistrations` (`:1505`, chamado em `:1458`) usa a DQL espelhada (`number NOT IN (qualificadas)`).
- **Fase de execução**: não há importação automática — o hook-método retorna cedo para `isExecutionPhase` (`:1614`). A entrada é o "pedido" do proponente via `POST(opportunity.createExecutionRequest)` (`OpportunityExecution/Module.php:292`), cuja validação `validateApprovedRegistration` (`:665-679`, privada) só confere status 10 na `lastPhase`.

## Decisão

1. **Novo ponto de extensão em OpportunityPhases**: hook `OpportunityPhases.importPreviousPhaseRegistrations.candidates`, aplicado com `applyHook` sobre `&$candidates` **nos dois ramos** do método-hook de importação (o ramo genérico com `where_numbers` e o ramo `isFinalReportingPhase` com a DQL fixa), recebendo `[$this /* fase alvo */, $previous_phase]`. É uma alteração mínima e cirúrgica no módulo OpportunityPhases (aditiva, sem mudar a DQL): quem não registra o hook, comportamento idêntico ao atual.
2. **O módulo ExecutionTerm consome o hook** e remove dos candidatos as inscrições bloqueadas: selecionada na fase final com exigência ativa, sem arquivo no grupo `executionTerm` e `executionTermExempt != true`. A consulta é por lote (uma query em registration_meta + files), não N+1.
3. **`removeOrphanRegistrations` não é tocado**: o bloqueio não altera a qualificação na fase anterior (a inscrição segue `status = 10`), logo a DQL de órfãos não a remove — e não deve remover (decisão R3: não-retroativo, não destrutivo). Cobertura declarativa: nenhuma mudança necessária.
4. **Guarda no createExecutionRequest**: o módulo registra `POST(opportunity.createExecutionRequest)` com **prioridade 0** (alta — `src/core/Hooks.php:113`: 0 = alta, 10 = baixa; o handler do OpportunityExecution usa o default 10, logo o guarda executa antes). Se a inscrição estiver bloqueada, responde `errorJson` 403 com mensagem própria e encerra — sem tocar o método privado `validateApprovedRegistration`.
5. **Liberação automática**:
   - No envio do termo: `entity(Registration).file(executionTerm).insert:after` (`Entities/File.php:518-519`) → para cada fase de destino aplicável da linha (prestação final / fases de acompanhamento posteriores já existentes), chama `$phase->importPreviousPhaseRegistrations(false, [$registration])` — o método aceita lista explícita e o filtro do item 1 deixa passar a inscrição recém-liberada. Para a fase de **execução** não há o que reimportar (entrada é por pedido): a liberação é simplesmente o guarda do item 4 deixar de rejeitar.
   - Na dispensa manual: hook `entity(Registration).save:after` detectando transição de `executionTermExempt` false→true dispara a mesma reimportação.
   - A reimportação é idempotente: o método já dedup by number (`removeOrphanRegistrations`/`NOT IN` e a checagem de existência na fase).

## Alternativas consideradas

- **Filtro na DQL (subquery em registration_meta/files)**: descartado — exigiria reescrever as duas DQLs fixas (inclusive a de prestação final) com subqueries EAV caras e acoplaria o módulo OpportunityPhases ao conceito de termo; o hook de candidatos mantém a DQL intacta e a política no módulo dono.
- **Hook só no ramo de prestação final**: descartado — fases de acompanhamento (reporting não-final) também importam pelo ramo genérico e o RF-A35 exige o bloqueio em ambas.
- **Reimportar via a sync normal** (esperar o próximo save da fase): descartado — a liberação automática é requisito (CA: "após o envio, a inscrição passa a ser elegível à importação") e depender de um save posterior é efeito não-determinístico para o proponente.

## Consequências

**Positivas:** (+) um único ponto de extensão cobre sync automática, ação manual e reimportação explícita — não há como uma inscrição bloqueada "escapar" por um caminho alternativo; (+) a política de bloqueio fica inteira no módulo ExecutionTerm; (+) liberação por envio/dispensa é imediata e auditável (a reimportação cria a inscrição na fase destino com o ciclo de domínio normal).

**Negativas:** (−) OpportunityPhases ganha um hook novo — alteração em módulo de domínio compartilhado, exige teste de regressão da sync; (−) a reimportação automática em `insert:after`/`save:after` pode ser pesada em linhas com muitas fases posteriores (mitigável: só fases já existentes e reporting/final-reporting posteriores à final); (−) se a inscrição for bloqueada **depois** de já ter pedido de execução criado, o pedido existente não é removido (aceito — decisão R3).

**Relações:** apoia-se no ADR 0010 (fases filhas sincronizadas por número) e no ADR 0020 (de onde vêm os metadados que o filtro lê).
