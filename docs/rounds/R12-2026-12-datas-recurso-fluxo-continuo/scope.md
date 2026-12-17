# Scope — R12: Datas do recurso em fluxo contínuo

> Registro da rodada (record) — variante Minimal, issue única #173 (a issue é o briefing). Selado na reconciliação.

## Requisitos introduzidos

- **CA-28** (em RF-A37, `docs/reference/prd.md`) — em fluxo contínuo com a data final habilitada, os campos "Data de término" do recurso e da resposta aparecem e salvam; sem data final, permanecem ocultos.

## Requisitos alterados

- **RF-A37** (item 3, datas do recurso) — **antes:** em fluxo contínuo, os campos "Data de término" do recurso e da resposta ficavam sempre ocultos, enquanto o resumo "Data final" dos blocos do recurso aparecia quando a data final estava habilitada. **agora:** os dois campos seguem a regra `!isContinuousFlow || hasEndDate` — a mesma da fase principal e do resumo dos blocos. No servidor, a fase de recurso não herda `isContinuousFlow`, então `registrationTo` sempre é obrigatória e validada (`Opportunity::validateRegistrationDates`); a mudança é só de visibilidade.

## Descontinuados

- Nenhum.

## Fora de escopo da rodada

1. Avisos de erro do bloco de datas do recurso (#185).
2. A regra do resumo "Data final" dos blocos do recurso (já é a de referência).
3. Limites de data do recurso, criação do recurso em fluxo contínuo (CA-27) e qualquer regra de negócio ou servidor.
4. Recurso pré-existente em fluxo contínuo **sem** data final: "Data de término" permanece oculto (regra desta rodada) e o servidor continua a exigi-lo — o salvamento isolado de "Data de início" é recusado ("A data inicial das inscrições deve ser menor ou igual a data final"). Limite pré-existente, reduzido mas não fechado por esta rodada; avisos de erro do bloco seguem na #185.
