# Deviations — R08: Termo de execução assinado

> Registro de desvios da rodada. Cada entrada: tripla factual (planejado → implementado → motivo nas palavras de quem decidiu) + link do documento de referência atualizado. Criado em 2026-12-01; fechado na reconciliação.

## 1. Validação da janela obrigatória (tarefa #154)

- **Planejado:** validação da janela obrigatória (exigência ativa sem abertura/fechamento) no hook `entity(Opportunity).save:before` (technical-design.md, T1 — "What to do", item de validação).
- **Implementado:** validação híbrida — `should_validate` nos metadados `executionTermWindowOpen/Close` + hook `entity(Opportunity).validationErrors` anexando o erro também ao `executionTermRequired`; o `save:before` ficou apenas com a limpeza dos campos ao desativar a exigência.
- **Motivo (palavras do implementador):** "o `PATCH_single` filtra erros apenas para campos presentes na requisição (`ControllerEntityActions.php:250-269`) — um PATCH do toggle sozinho passaria com a janela vazia; e exceção em `save:before` viraria erro 500 genérico, sem validação por campo".
- **Documento de referência atualizado:** `docs/rounds/R08-2026-12-termo-execucao/technical-design.md` (T1) — 2026-12-01.
