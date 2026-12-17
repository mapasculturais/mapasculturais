# Deviations — R14: Avisos de erro ao criar ou excluir recurso

> Registro de desvios da rodada. Cada entrada: tripla factual (planejado → implementado → motivo nas palavras de quem decidiu) + link do documento de referência atualizado. Criado em 2026-12-17; fechado na reconciliação.

## D1 — Critério 4: alcance do diff

- **Planejado:** a correção se limitaria ao tratamento de erro de `createAppealPhase` e `deleteAppealPhase` em `opportunity-appeal-phase-config/script.js` (redação original do critério 4, confirmada na triagem).
- **Implementado:** o tratamento de erro no `script.js` (+35/−2: o helper `appealPhaseErrorMessage` e os dois tratadores), mais dois textos de fallback em `texts.php` (+2) e uma linha no `README.md` (+3) do mesmo componente. Nenhum arquivo fora do componente.
- **Motivo:** os textos de fallback precisaram entrar no dicionário do componente, para o aviso nunca nascer vazio; a linha do README veio da revisão de código independente. Proposto pelo facilitador assim que o implementador reportou o `texts.php`; a pessoa autora acolheu em 2026-12-17 ("esta ok").
- **Decisão registrada em:** issue #185, camada de execução, critério 4 (nota datada de 2026-12-17); PR #194.
- **Documento de referência atualizado:** nenhum documento em `docs/reference/` descreve esse comportamento; a regra do aviso único consta no README do componente (`src/modules/OpportunityAppealPhase/components/opportunity-appeal-phase-config/README.md`).
