# Retro — R14: Avisos de erro ao criar ou excluir recurso

> Retrospectiva da rodada, escrita na reconciliação (2026-12-17). Registra os sinais do fluxo, não um julgamento de mérito do código. Variante Minimal: issue única #185, PR único #194.

## O processo funcionando

- **Correção pequena com três camadas de evidência.** Teste temporário, fora do commit, carregando o `script.js` com a fila de mensagens real em 12 cenários (3/12 antes, 12/12 depois); revisão de código independente (aprova com ressalvas, nenhuma bloqueante, acolhidas no mesmo PR); e suíte PHP completa.
- **A triagem separou dois problemas que moravam na mesma tela.** A exibição dos avisos ficou na #185; o metadado `appealPhase` órfão no servidor — levantado na retrospectiva da R12 como hipótese — foi confirmado por leitura do código na triagem e aberto como #193.
- **Desvio declarado no ato.** O critério 4 previa diff só no `script.js`; a implementação precisou do dicionário do componente e a revisão pediu uma linha no README. Foi proposto à pessoa autora assim que apareceu e confirmado no mesmo dia (D1 em `deviations.md`).

## Desvios declarados no ato

- 1 — alcance do diff do critério 4 (D1).

## Teste final

- A pessoa autora respondeu "esta ok" (2026-12-17) à lista de pendências que incluía o teste final no ambiente de teste, e depois autorizou o fechamento ("Pode fechar"). Não relatou cenário executado. A evidência executada do comportamento é o teste temporário antes/depois com a fila real; para uma correção de avisos, isso bastou nesta rodada, mas o registro fica como está: sem teste manual relatado.

## Sinais para as próximas rodadas (lições)

- **`QuotaRankingTest` instável — segunda ocorrência.** Em duas rodadas completas seguidas (R13 e R14) a suíte terminou com uma falha nessa classe, em métodos diferentes, sempre passando isolado. Proposta no aceite: issue para a suíte.
- **A camada genérica de requisições não lê `{error: true, message}` no topo** — formato com que exceções não capturadas do servidor chegam ao cliente. O usuário vê "erro inesperado" em vez do texto do servidor. Limitação anterior a esta rodada; sinal de produto para a fila.
- **Critério de aceite que antecipa o diff.** O critério 4 nomeou um arquivo; a implementação precisou de três, no mesmo componente. Lição: em correções de interface, redigir o critério pelo componente, não pelo arquivo — e deixar explícito que textos e documentação do próprio componente entram.
- **Suíte PHP não cobre JavaScript de componente.** Nenhum teste referencia o componente; a rodada de 28 minutos só confirma o lado PHP. Vale dizer isso no plano de execução sempre que a mudança for só de `script.js`, e combinar com a pessoa autora se ela roda assim mesmo.

## Sinais do ferramental

- `gh pr edit` (gh 2.45) falha sem mutar: consulta o campo `projectCards`, aposentado pela API. Para editar corpo de PR, usar o endpoint REST.
- A receita de completar o ambiente de teste num worktree (dependências de front-end e artefatos de build copiados do checkout principal) foi reaproveitada da R13 sem retrabalho — vale virar passo documentado no runbook de testes.

## Saúde da rodada

- Houve feedback (revisão independente com ressalvas acolhidas + teste antes/depois), 1 desvio declarado no ato, nenhum override e nenhum `doc-bug`. Dois sinais anotados para fora da rodada: o teste instável e o formato de erro não lido pela camada genérica.
