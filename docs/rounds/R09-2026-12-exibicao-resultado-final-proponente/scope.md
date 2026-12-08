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
- `src/modules/Opportunities/components/opportunity-results-table/template.php` — identifier `registrationsResults` → `registrationsList` (alinha a chave global à que o gestor grava) + `disable-columns-config` no componente da aba (ver Deviation 4).
- `src/modules/Opportunities/components/opportunity-results-table/init.php` — `'owner.name'` → `'owner?.name'` (coluna de agente volta a aparecer); whitelist `avaliableColumns` ampliada com `sentTimestamp`, `averageOriginalScore`, `averageCorrectedScore` e `consolidatedResult` (2ª rodada, Finding 6 — sem isso o filtro por `item.value` descartava silenciosamente as colunas marcadas pelo gestor).
- `src/modules/Entities/components/entity-table/script.js` — novo prop `disableColumnsConfig`: com o gate ativo, a config local (localStorage) é ignorada no boot e a persistência local é bloqueada.
- `src/modules/Entities/components/entity-table/template.php` — popover "Configurar colunas" ocultado quando o gate está ativo.
- `src/modules/Opportunities/components/opportunity-registrations-table/script.js` + `template.php` — prop repassada ao entity-table; na fase final, header de status só assume o rótulo "Resultado final" se não houver coluna `score` (que a instância já rotula como "Resultado final" — `config/entities.php:69`; 2ª rodada, Finding 7).

**Decisão do aceite (2026-12-08):** a precedência da config local NÃO foi ratificada — o visitante (deslogado ou não) não escolhe colunas na aba Resultados e a config local do navegador é ignorada; vale exclusivamente o padrão global salvo pelo gestor. A tabela de inscrições do gestor segue inalterada.

## Fora de escopo

- Alterar o conteúdo exibido na caixa (status aplicado — definido na #78).
- Outras fases, métodos de avaliação ou a tela de configuração da publicação.

## Critérios de aceite (da #165)

1. Com a fase final publicada, o proponente vê na tela de acompanhamento a caixa com o resultado da inscrição (o mesmo resultado que o gestor vê na tabela de inscrições).
2. Com a fase final NÃO publicada, a caixa não aparece — comportamento igual ao das demais fases.
3. A aba Resultados da oportunidade exibe exatamente os campos selecionados pelo gestor na configuração da publicação final de resultados.

## Verificação executada

- Build de assets com `CI=true npx -y pnpm@10 run build` (o pnpm@11 do ambiente aborta com `ERR_PNPM_IGNORED_BUILDS`; o projeto pina pnpm@10 no `docker/Dockerfile:20`) — sucesso.
- Testes dockerizados: teste estático da rodada (**5 testes, 17 assertions, OK** — inclui `Results tab disables local columns config`, adicionado no aceite) + regressão de `EntityTableColumnsConfig*`, `OpportunityPhaseDatesVisibility*`, `RegistrationPartiallyApprovedStatus`, `AppealTwoStagePublish`, `AppealPreliminarySnapshot` — 38 testes OK.
- `node --check` e `php -l` limpos nos arquivos tocados.
- **QA no browser (aceite, 2026-12-08):** deslogado com localStorage poluído (7 colunas "visíveis"), a aba Resultados exibe exclusivamente as 4 colunas do gestor (`inscrição, agente, Status, Categoria`) com as 2 inscrições corretas, **sem** popover "Configurar colunas" no DOM (checagem estrutural `.mc-popover`). Regressão: gestor em `/lista-de-inscricoes/4` mantém o popover e o seletor abre ("Selecione as colunas que deseja exibir:").
- **QA no browser (2ª rodada do aceite, 2026-12-08):** reproduzido o cenário rejeitado — gestor marca exatamente `Resultado final, data de envio, Média original, Média corrigida` (desmarcando Status/Categoria) e clica em "Salvar padrão global" ("Padrão global salvo"; JSON global persistido com `visible: [number, agent, score, sentTimestamp, averageOriginalScore, averageCorrectedScore]`). Deslogado, com localStorage poluído (`visible: ["number"]`), a aba `/oportunidade/3#results` exibe exatamente `inscrição, agente, Resultado final, data de envio, Média original, Média corrigida`, `popovers: 0` no DOM e **sem** rótulo duplicado (guarda do Finding 7: uma linha "Resultado final" = score; status volta ao rótulo "Status" no popover). Teste estático ampliado: **7 testes, 26 assertions, OK**.
- **Aceite final (2026-12-08):** validado pelo humano ("Validado") — critérios 1, 2 e 3 aprovados após as duas rodadas de correção. Detalhes e decisões: `deviations.md` (Deviations 1–4, Findings 1–7). Encerramento: issue fechada com comentário por critério; card → Done e remoção do worktree ficam condicionados ao merge do PR #166.
- **Harness oficial de testes (pré-merge, 2026-12-08):** subset de regressão dockerizado via `tests/docker-compose.yml` (mount oficial: `tests/src` → `/var/www/tests`): rodada `7 testes / 26 assertions OK`, `EntityTableColumnsConfig` (4 OK), `OpportunityPhaseDatesVisibility` (6 OK), `RegistrationPartiallyApprovedStatus` (6 OK), `AppealTwoStagePublish` (5 OK), `AppealPreliminarySnapshot` (6 OK). Resolução de root do teste da rodada ajustada ao layout do harness oficial (`dirname(__DIR__)` com fallback para layout ad hoc).
