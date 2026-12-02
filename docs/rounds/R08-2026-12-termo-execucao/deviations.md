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
