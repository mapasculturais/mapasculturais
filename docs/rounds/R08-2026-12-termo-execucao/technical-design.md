# Desenho técnico — R08: Termo de execução assinado na fase de resultados

> RECORD do Stage 2 da rodada R08 (épico #149, variante Full). Aprovado pelo Tech Lead em 2026-12-01 sem alterações.
> **Mesa J9 considerada e dispensada pelo Tech Lead em 2026-12-01** — inclusive para o ADR-0021 (único que toca múltiplos domínios), decidido diretamente.
> ADRs produzidos nesta rodada: [0020](../../reference/decisions/0020-termo-execucao-modelagem-metadados-file-group.md), [0021](../../reference/decisions/0021-termo-execucao-bloqueio-progressao-hook-candidatos.md), [0022](../../reference/decisions/0022-termo-execucao-upload-override-permissao-request-scoped.md).

## Decisões

### D1 — Moradia: módulo novo `src/modules/ExecutionTerm/`

`Module.php` com `_init()` (hooks) + `register()` (metadados/file groups), carregado por autodescoberta de diretório. Justificativa pelos precedentes: domínios com lifecycle próprio viram módulos separados (`OpportunityAppealPhase`, `OpportunityExecution`, `ProjectMonitoring`); o termo tem o mesmo perfil (6 metadados, 2 file groups, job recorrente, Notifier, endpoints e componentes Vue próprios). Estender `OpportunityPhases` inflaria módulo compartilhado crítico (sync) com política alheia; estender `OpportunityExecution` cobriria só a fase de execução e deixaria a prestação final (RF-A29) órfã. Módulo novo dá feature-toggle natural por instalação.

### D2 — Modelagem: metadados EAV na Registration + file group (ADR-0020)

Sem entidade nova. Metadados Registration `private`: `executionTermDeadline` (datetime; nulo = vigora o global) e `executionTermExempt` (checkbox). Status **derivado** (Rascunho/Pendente/Perdeu prazo) a partir de File + prazo vigente, por método único `ExecutionTerm\Term::status(Registration)`. Arquivo em file group `executionTerm` (unique+private) com renomeação por hook próprio (`{number} - {uniqid} - termo-execucao.{ext}` — o padrão `rfc_*` não cobre grupos fora do prefixo). **Substituição do arquivo dentro do prazo: permitida** (grupo unique, auto-replace em `Traits/ControllerUploads.php:185-193`) — resolve a decisão adiada do Stage 1. Config da fase final em metadados da Opportunity filha: `executionTermRequired`, `executionTermWindowOpen`, `executionTermWindowClose`, `executionTermBlocksProgression`; modelo em grupo `executionTermModel` (unique, público). Auditoria por `EntityRevision` (versiona EAV).

### D3 — Bloqueio de progressão (ADR-0021)

Novo hook `OpportunityPhases.importPreviousPhaseRegistrations.candidates` aplicado sobre `&$candidates` nos dois ramos do método-hook de importação (genérico e `isFinalReportingPhase`, cuja DQL é fixa `status = 10` sem hook hoje) — alteração aditiva mínima em módulo compartilhado. O ExecutionTerm consome o hook e filtra bloqueadas (em lote). `removeOrphanRegistrations` **não é tocado** (bloqueio não altera qualificação na origem). Guarda `POST(opportunity.createExecutionRequest)` com prioridade 0 (alta; o handler do OpportunityExecution é default 10) rejeita bloqueadas com `errorJson` 403. **Liberação automática**: `file(executionTerm).insert:after` e transição false→true de `executionTermExempt` em `entity(Registration).save:after` chamam `importPreviousPhaseRegistrations(false, [$registration])` nas fases destino existentes (idempotente, dedup by number); para a fase de execução a liberação é o guarda deixar de rejeitar.

### D4 — Permissão de upload (ADR-0022)

`File::canUserCreate` → `owner->canUser('modify')` → `Registration::canUserModify` exige DRAFT — bloqueia o proponente selecionado (status 10). Solução: **grant request-scoped** — `POST(registration.upload):before` prioridade 0 valida (a) grupo `executionTerm`, (b) exigência ativa + selecionada, (c) usuário é owner sem permissão nativa, (d) prazo vigente aberto (individual ?? global); seta flag estático `ExecutionTerm\UploadGrant`. O hook `entity(Registration).canUser(modify)` só retorna true com o grant — zero alargamento fora do request de upload. **Bloqueio por prazo vive no route hook** (mensagem "prazo encerrado", 403), não no `insert:before` (exceção ali viraria 500 sem mensagem de domínio). Gestores `@control` seguem o caminho nativo. Privacidade do arquivo: `private: true` nativo (`viewPrivateFiles` cobre dono e `@control`).

### D5 — R3 Retroatividade: não-retroativa e não-destrutiva

Fases de execução/prestação criadas **antes** de ligar a exigência mantêm suas inscrições; o bloqueio só impede **novas** importações/criações a partir da ativação. Justificativa: o filtro atua na entrada, não na expurgação; remover inscrições já importadas destruiria fichas de monitoramento preenchidas por efeito colateral de um toggle. Via de escape: remoção manual pelo gestor (ação visível e auditada). Alternativa retroativa (filtro também no removeOrphan) descartada por confundir "bloqueado de entrar" com "desqualificado na origem".

### D6 — Testes: dentro de cada tarefa, não como tarefa separada

Padrão `tests/src` com Builders/Directors, transação+rollback e `processJobs`/`processPCache` obrigatórios. Justificativa (teste de acoplamento): os testes usam as mesmas fixtures da feature; tarefa única de testes ao final criaria janela de features sem cobertura e acoplamento artificial com todas as tarefas.

## Regra de desseleção (consolidada)

Inscrição desselecionada **após** o envio: o arquivo permanece como histórico (não é removido); a exigência deixa de se aplicar — sem status na coluna, sem bloqueio, sem notificações. Implementada pela verificação de seleção vigente no cálculo de status/bloqueio (D2/D3).

## Decomposição em tarefas (Stage 3)

| # | Tarefa | RFs |
|---|--------|-----|
| T1 | Termo de execução assinado — configuração da exigência na fase final | A31 |
| T2 | Termo de execução assinado — envio do termo pelo proponente | A32 (+ regra desseleção) |
| T3 | Termo de execução assinado — status e downloads na lista de inscritos | A33 |
| T4 | Termo de execução assinado — prazo individual e dispensa manual | A34 |
| T5 | Termo de execução assinado — bloqueio de progressão | A35 |
| T6 | Termo de execução assinado — notificações e job de lembrete | A36 |

**Cobertura bidirecional**: A31→T1 · A32→T2 · A33→T3 · A34→T4 · A35→T5 · A36→T6 · regra de desseleção→T2 (status derivado) e T5 (bloqueio ignora desselecionadas). Nenhum RF órfão; nenhuma tarefa sem RF.

### T1 — Termo de execução assinado — configuração da exigência na fase final *(RF-A31)*

- **Fronteiras**: `src/modules/ExecutionTerm/Module.php` (`register()`: 4 metadados Opportunity + file group `executionTermModel`); `src/modules/ExecutionTerm/components/execution-term-config/` (template.php/script.js/texts.php) injetado na área de publicação da fase final ao lado de `opportunity-phase-publish-config-registration`, com `entity-field` + autosave; validação server-side da janela obrigatória quando ativa. *(Ajuste na implementação, desvio #1 de deviations.md: validação híbrida — `should_validate` nos metadados de janela + hook `entity(Opportunity).validationErrors` anexando o erro ao toggle, porque o PATCH filtra erros por campo presente e exceção em `save:before` viraria 500; o `save:before` ficou só com a limpeza ao desativar. Tipos dos metadados de janela: `datetime` com serializers explícitos — round-trip JS.)*
- **Critérios de aceite** (PRD): gestor com `@control` ativa o toggle e os campos aparecem; salvar com exigência ativa e janela incompleta falha com validação por campo; modelo não é exigido; desmarcar (confirm-button) limpa a configuração salva.
- **Testes**: save com exigência+janela completa persiste; sem janela → erro; desmarcar limpa metadados.
- **Acoplamento**: deployável sozinha (config inerte sem T2/T5).

### T2 — Termo de execução assinado — envio do termo pelo proponente *(RF-A32)*

- **Fronteiras**: `registerFileGroup('registration', 'executionTerm', unique+private)`; hooks `POST(registration.upload):before` prioridade 0 e `entity(Registration).canUser(modify)` com grant request-scoped (D4); `file(executionTerm).insert:before` renomeação (D2); classe `ExecutionTerm\UploadGrant`; componente na tela de acompanhamento da inscrição (BaseV2) com modelo, prazo vigente, status derivado e upload de 1 arquivo.
- **Critérios de aceite** (PRD): dentro do prazo (global ou prorrogado) upload aceito e status muda; fora do prazo → recusado com mensagem de prazo encerrado; inscrição não selecionada não exibe a exigência; acesso ao arquivo restrito a dono e `@control`; substituição permitida dentro do prazo (D2).
- **Testes**: upload dentro/fora do prazo; owner sem permissão nativa só via grant; grant não habilita PUT na inscrição; arquivo privado invisível a terceiros.
- **Acoplamento**: depende dos metadados de T1; T3/T4/T5 consomem o File + status que ela produz.

### T3 — Termo de execução assinado — status e downloads na lista de inscritos *(RF-A33)*

- **Fronteiras**: hook `component(opportunity-registrations-table).additionalHeaders` + enrich em `ApiQuery(registration).findResult` (precedente `enrichRegistrationScoreColumns`, `OpportunityAppealPhase/Module.php:141-144`) computando o status derivado (`ExecutionTerm\Term::status`); slot `#actions` + evento global + modal (precedente CA-21); download individual via `file/privateFile` (`Controllers/File.php:37-81`); **download em lote incluído nesta rodada** (decisão: a métrica de sucesso do briefing — "baixar 100% dos termos pela lista" — exige lote; avaliação de viabilidade #151) como `GET_executionTermsZip` em controller próprio do módulo, no padrão de `GET_createZipFiles` (`Controllers/Registration.php:990-1074`).
- **Critérios de aceite** (PRD): coluna com Rascunho/Pendente/Perdeu prazo; download individual por inscrição; lote gera zip dos termos presentes (ausentes não bloqueiam); ações exigem `@control`.
- **Testes**: enrich devolve os 3 estados conforme File+prazo; zip contém só inscrições com termo.
- **Acoplamento**: depende de T2; read-only/aditivo — falha aqui não afeta T2/T5.

### T4 — Termo de execução assinado — prazo individual e dispensa manual *(RF-A34)*

- **Fronteiras**: metadados Registration `executionTermDeadline` + `executionTermExempt` no `register()` do módulo; ações na lista de inscritos com modal; gravação por `Entity::save()` (ciclo de domínio + `EntityRevision` para auditoria). *(Ajuste na implementação, desvio #2 de deviations.md: as ações são POR INSCRIÇÃO — coluna por linha + evento global + modal na view (precedente F1), não o slot `#actions`, que é a área de ações EM LOTE. E a gravação usa `Entity::save()` dentro de `disableAccessControl()` — padrão canônico de `Registration::_setStatusTo()` — porque inscrição fora de rascunho não concede `canUser('modify')` nem ao gestor; o ciclo de domínio e o histórico são preservados.)*
- **Critérios de aceite** (PRD): após prorrogação, upload antes recusado volta a ser aceito até o novo prazo; dispensa remove a pendência da lista e libera a progressão (integra T5); ambas exigem `@control` e ficam registradas.
- **Testes**: prazo individual prevalece sobre global no "prazo vigente"; dispensa muda status derivado e dispara a liberação.
- **Acoplamento**: depende de T1/T2; gatilho de notificação de prorrogação vive em T6 (fronteira compartilhada declarada).

### T5 — Termo de execução assinado — bloqueio de progressão *(RF-A35)*

- **Fronteiras**: `src/modules/OpportunityPhases/Module.php` (**única alteração fora do módulo**: aplicar o hook `OpportunityPhases.importPreviousPhaseRegistrations.candidates` nos dois ramos do método-hook de importação); `src/modules/ExecutionTerm/` consome o hook (filtro em lote), registra a guarda `POST(opportunity.createExecutionRequest)` prioridade 0, e implementa a liberação automática nas fases destino existentes. *(Ajustes na implementação — desvios #3, #4 e #5 de deviations.md: (i) o ramo genérico da importação foi reestruturado para lista materializada de ids — com filtro externo, o laço streaming anterior cairia em loop infinito; (ii) a liberação automática executa num listener `postFlush` com fila request-scoped — executar direto em `insert:after`/`save:after` corromperia o commit do Doctrine (`em->clear()` da importação no meio do flush); (iii) a descoberta das fases de destino usa query própria `getDownstreamReportingPhases` — o getter `entity(Opportunity).get(lastPhase)` tem bug pré-existente (`return $this` em vez de atribuir o valor, OpportunityPhases/Module.php:1116) que zera o `nextPhase` da fase final; bug registrado como product-feedback, não corrigido nesta rodada.)*
- **Critérios de aceite** (PRD): criar a fase de execução/prestação final não importa bloqueadas; após envio (ou dispensa) a inscrição passa a ser elegível à importação (reimportada nas fases de acompanhamento/prestação; desbloqueada para pedido de execução); checkbox desligado = fluxo atual intacto; `removeOrphanRegistrations` não remove bloqueadas (D5).
- **Testes**: sync da prestação final exclui bloqueada; upload → reimportação automática; dispensa → idem; guarda 403 antes/200 depois; regressão da sync sem o hook consumidor.
- **Acoplamento**: a tarefa mais transversal (OpportunityPhases + OpportunityExecution) — mesa J9 considerada e dispensada pelo Tech Lead (D3).

### T6 — Termo de execução assinado — notificações e job de lembrete *(RF-A36)*

- **Fronteiras**: `src/modules/ExecutionTerm/TermNotifier.php` (Notification entity + `createAndSendMailMessage` Mustache com gate `SEND_MAIL_EXECUTION_TERM`, precedente `OpportunityAppealPhase/AppealReview/Notifier.php:246-305`); templates Mustache em `src/modules/ExecutionTerm/templates/`; gatilhos: abertura do prazo (save/publicação da fase final com exigência ativa e janela aberta, para as selecionadas), prorrogação individual (`entity(Registration).save:after` na mudança de `executionTermDeadline`, fronteira com T4); job diário recorrente `ExecutionTermReminder` (interval_string + iterations, precedente `Seals/Jobs/NotifySealExpirations`) para lembrete perto do vencimento (default: 3 dias antes; só não enviadas/não dispensadas).
- **Critérios de aceite** (PRD): os três eventos disparam notificação interna + e-mail ao proponente dono; inscrições fora da exigência (não selecionadas, dispensadas ou já enviadas, conforme o evento) não recebem; respeita o gate de env.
- **Testes**: gatilhos emitem Notification + mail mockado; job diário com `processJobs` só notifica quem está na janela de lembrete.
- **Acoplamento**: depende de T1/T2/T4 pelos eventos; falha de e-mail não bloqueia o fluxo (fire-and-forget).
