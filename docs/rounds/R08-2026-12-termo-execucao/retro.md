# Retro — Rodada R08: Termo de execução assinado na fase de resultados

> Classe: RECORD — selada na reconciliação (2026-12-07).

## O que a rodada entregou

Épico #149 completo (variante Full): RF-A31..A36 + jornada J10, no módulo novo `src/modules/ExecutionTerm/` (46 testes em 8 arquivos `tests/src/ExecutionTerm*`), ADRs 0020–0022. Entrega integrada no PR #163 (merge 2026-12-07); o PR #161 (configuração da exigência, T1) já tinha merge em 2026-12-01. 10 desvios registrados — 5 durante a execução (#1–#5) e 5 na onda de QA com o PO (#6–#10). Product-feedback gerado: 2 issues (#162, #164).

## O que funcionou

1. **TDD dentro de cada tarefa (D6)** — 46 testes cobrindo status derivado, upload+grant request-scoped, bloqueio/liberação, notificações e a guarda de ciclo. A cobertura segurou refactors grandes durante a rodada (ramo genérico da importação materializado, liberação movida para listener `postFlush`) sem regressão silenciosa.
2. **Ambiente dedicado de QA** — a sessão de QA visual com o PO (2026-12-07) pegou problemas que a suíte não vê: o status sempre amarelo na lista real (chaves virtuais morrendo no populate do SDK) e o erro de upload invisível na modal. Teste unitário não substitui esse passo em features com UI de gestor.
3. **ADRs + desvios declarados no ato** — os 5 desvios de execução (#1–#5) foram registrados com o motivo nas palavras de quem decidiu, no momento da decisão; nada teve que ser reconstruído de memória na reconciliação. Os 3 ADRs (0020–0022) saíram no Stage 2 e nenhuma decisão precisou ser revertida — só ajustada (nota no ADR-0021 sobre o postFlush).
4. **Decomposição em tarefas deployáveis com acoplamento declarado** — a onda de QA mexeu em T1–T4 (UX e validações) sem reabrir T5/T6, exatamente como o mapa de acoplamento previa.

## O que não funcionou

1. **Onda longa de QA visual (5 desvios tardios, #6–#10)** — as specs de UI ficaram abertas no desenho ("coluna de status", "ações com modal", sem estrutura da seção) e foram fechadas só no QA com o PO: cores e rótulo do botão, modal unificada, seção colapsável, minicards. O desenho técnico cobre arquitetura, não UX. **Ação:** em features com superfície de gestor, incluir specs de UI (ou um mock aprovado) no Stage 2, antes da implementação.
2. **Bug de status na lista só pego em QA manual** — o hook `additionalHeaders` resolvia o contexto sem binding (as chaves do termo nunca entravam no `@select`) e as chaves virtuais morriam no populate do SDK; o `ExecutionTermListTest` consome a `ApiQuery` direto e por isso não reproduzia. **Ação:** para features de lista/tabela, um teste atravessando o pipeline do SDK (ou QA automatizado de browser) no final da tarefa.
3. **Duplicação de trabalho por restart de sessão** — restarts reexecutaram seeds e retrabalho já concluído. **Ação:** registrar no handoff da sessão o estado do ambiente (banco, storage) e verificar antes de reexecutar — os seeds não são idempotentes na prática.
4. **Seeds recriando storage root-owned** — os seeds rodam como root no container e deixam o storage inacessível ao processo web, exigindo `chown` manual a cada reseed (e a troca do volume `docker-data` para `postgres-2` no compose de dev). **Ação:** rodar o seed como o usuário do webserver ou fazer `chown` no fim do script; registrar no runbook de dev.

## Métricas de saúde da rodada (9.4)

- **Desvios tardios:** 5 de 10 (#6–#10), todos na onda de QA e concentrados em UX/fronteira de módulo — não em arquitetura. Os 5 de execução foram declarados no ato (evento F: durante=5, na revisão=5).
- **Product-feedback:** 2 issues abertas nesta rodada — **#162** (getter `entity(Opportunity).get(lastPhase)` retorna `$this` em vez de atribuir o valor — workaround no desvio #5) e **#164** (plataforma permite múltiplas fases com `isLastPhase=1` — o mc-update não desmarca a final anterior; defesa mínima no núcleo no desvio #9).
- **Overrides:** 1 registrado — PR único do épico (#163) integrou todas as tarefas de uma vez (exigência do fluxo do épico), em vez de 1 PR por tarefa como a decomposição sugeria.
- **doc-bug:** 0.
- **Requisitos novos tardios:** minicards na lista de fases (#8) e refinamentos de UX (#10) — absorvidos como desvios declarados, sem cerimônia extra.

## Métricas invertidas (anti-bypass #11)

Zero doc-bug **nesta rodada isolada** não deve ser lido como absorção: a rodada teve 10 desvios (5 tardios), 2 product-feedbacks e 1 override — volume de correção de rumo saudável para um épico Full com 6 RFs e superfície de UX. O ponto de atenção real é a concentração de desvios tardios em specs de UI abertas (item 1 de "o que não funcionou"). Acompanhar na consolidação de 3 rodadas.
