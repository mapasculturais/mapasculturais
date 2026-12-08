# Scope — R09: Exibir resultado final publicado ao proponente

Issue: **#165** (Minimal, single issue). Base: `upstream/develop` `4e581a4597`.

## Frente A — Caixa de resultado final na tela de acompanhamento

**Problema:** na publicação final de resultados, o proponente não via caixa nenhuma — o gate do box final lia a flag de publicação da fase do item (intermediária), e o item da última fase suprimia os boxes (`!phase.isLastPhase`).

**Mudanças:**
- `src/modules/Opportunities/components/registration-status/template.php` — box "Resultado final": `v-if="!phase.isLastPhase && publishState.final"` → `v-if="publishState.final"` (renderiza também no item da fase final; nesse item a flag vem da própria lastPhase e a inscrição é a da lastPhase — espelho de status). Box preliminar permanece suprimido na fase final.
- `src/modules/Opportunities/components/opportunity-phases-timeline/script.js` — gate `shouldShowResults` com branch explícita para `isLastPhase` (ver Deviation 2).

**Arquivos:** os 2 acima + teste estático novo `tests/src/RegistrationFinalResultProponentStaticTest.php`.

## Frente B — Aba Resultados refletindo a seleção do gestor

**Problema:** colunas hardcoded; a tabela da aba usava identifier `registrationsResults`, cuja chave global de colunas nenhuma UI gravava — a seleção salva pelo gestor (`registrationsList`, `POST opportunity/saveTableColumnsConfig`) nunca chegava à aba. Bônus: coluna de agente descartada silenciosamente (`owner.name` vs header `owner?.name`).

**Mudanças:**
- `src/modules/Opportunities/components/opportunity-results-table/template.php` — identifier `registrationsResults` → `registrationsList` (alinha a chave global à que o gestor grava).
- `src/modules/Opportunities/components/opportunity-results-table/init.php` — `'owner.name'` → `'owner?.name'` (coluna de agente volta a aparecer).

## Fora de escopo

- Alterar o conteúdo exibido na caixa (status aplicado — definido na #78).
- Outras fases, métodos de avaliação ou a tela de configuração da publicação.

## Critérios de aceite (da #165)

1. Com a fase final publicada, o proponente vê na tela de acompanhamento a caixa com o resultado da inscrição (o mesmo resultado que o gestor vê na tabela de inscrições).
2. Com a fase final NÃO publicada, a caixa não aparece — comportamento igual ao das demais fases.
3. A aba Resultados da oportunidade exibe exatamente os campos selecionados pelo gestor na configuração da publicação final de resultados.

## Verificação executada

- Build de assets com `CI=true npx -y pnpm@10 run build` (o pnpm@11 do ambiente aborta com `ERR_PNPM_IGNORED_BUILDS`; o projeto pina pnpm@10 no `docker/Dockerfile:20`) — sucesso.
- Testes dockerizados: novo teste estático (4 testes, 10 assertions, OK) + regressão de `EntityTableColumnsConfig*`, `OpportunityPhaseDatesVisibility*`, `RegistrationPartiallyApprovedStatus`, `AppealTwoStagePublish`, `AppealPreliminarySnapshot` — 38 testes OK.
- `node --check` e `php -l` limpos nos arquivos tocados.
