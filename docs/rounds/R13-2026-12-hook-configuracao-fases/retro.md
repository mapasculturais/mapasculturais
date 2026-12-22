# Retro — R13: Hook de configuração de fases disparado duas vezes

> Retrospectiva da rodada, escrita na reconciliação (2026-12-17). Registra os sinais do fluxo, não um julgamento de mérito do código. Variante Minimal: issue única #183, PR único #192.

## O processo funcionando

- **Correção de uma linha com três camadas de evidência.** Revisão de código independente (aprova com ressalvas, nenhuma bloqueante); suíte completa verde (`OK (1321 tests, 7347 assertions)`); e um teste A/B temporário, fora do commit, com um listener registrado como um plugin faria: o hook `end` chegou **1 vez** na branch e **2 vezes** na base, e a página de edição da oportunidade ficou idêntica nos dois casos, exceto a linha de depuração do hook órfão (132 componentes comparados; `jsObject` sem folhas divergentes).
- **Do stage-0 à entrega no mesmo dia em que foi priorizada.** A issue nasceu capturada, na revisão de código da #177; a triagem não fez nenhuma pergunta de elicitação (evento A com zero), e o aceite ocorreu com evidência por critério.

## Desvios declarados no ato

- Nenhum. O que entrou é exatamente o escopo: a linha removida e o registro da rodada. O PR carrega `CHANGELOG.md` do commit base do repositório de origem, como previsto no plano aprovado.

## Teste final

- Evidência executada no lugar do teste manual. A pessoa autora não relatou teste no navegador; autorizou o aceite em 2026-12-17 ("pode aceitar o PR") com base na revisão independente e na suíte, e a evidência A/B (listener + comparação do HTML renderizado) foi executada antes do aceite formal. Para uma remoção sem listener no repositório, isso bastou; onde houver mudança visível, o teste da pessoa autora continua necessário.

## Sinais para as próximas rodadas (lições)

- **Worktree nasce sem as dependências de front-end.** A primeira rodada da suíte no worktree terminou com 33 erros (`Asset not found: ../node_modules/@vuepic/vue-datepicker/dist/main.css`): `src/node_modules`, os `node_modules` aninhados do workspace pnpm e os artefatos de build do laravel-mix são gitignored e só existem no checkout principal — e o bind-mount de `../src` esconde os que estão na imagem de teste. Com o ambiente completado (cópia por hardlink dos artefatos), a suíte ficou verde. Lição: antes de rodar a suíte num worktree, completar o ambiente — candidato a passo no runbook de testes. E o diretório `tests/` de qualquer worktree resolve para o mesmo nome de projeto compose (`tests`): não rodar duas suítes em paralelo.
- **`QuotaRankingTest::testCopyFromPreviousRegistrationDoesNothingWhenPreviousHasNoPosition` é instável ou depende de ordem.** Falhou em uma rodada completa (a primeira, com ambiente incompleto) e passou isolado na base e nas outras duas rodadas completas. Sinal para a suíte, fora desta rodada.
- **O marcador `<!-- TEMPLATE HOOK -->` nunca é emitido.** `Theme::applyTemplateHook` só ecoa o marcador quando `$app->mode == APPMODE_DEVELOPMENT` (`src/core/Theme.php:865`), mas `$app->mode` nunca é atribuído em `src/` — o bootstrap usa `$config['app.mode']` (`src/core/App.php:467`). O marcador é código morto em todo ambiente, e o critério 2 da #183 foi escrito contando com ele; a verificação usou um listener e o marcador de depuração do módulo Components. Sinal de ferramental, proposto como issue `product-feedback` no aceite.
- **Lista de hooks no desenho técnico engoliu um órfão.** O desenho da R10 enumerou o segundo `end` como "outro hook" (`docs/rounds/R10-2026-12-configuracao-fases-datas-recurso/design.md:137`); a duplicação só apareceu na revisão de código. Lição: ao listar pontos de extensão de uma região, conferir os pares `begin`/`end` por nome, não por posição.
- **Saída da suíte cortada.** A primeira rodada foi capturada com `tail -60` e perdeu a lista dos erros; repetir a suíte custou cerca de 35 minutos. Lição: salvar a saída integral em arquivo.

## Sinais do ferramental

- O board do GitHub aceitou escrita (`move-card` funcionou na primeira tentativa), ao contrário do que a sondagem do ambiente e o cookbook advertem para `read:project`. A anotação de ambiente merece correção.
- `gh` 2.45 não expõe `type` em `gh issue list --json` nem `closingIssuesReferences` em `gh pr view --json`; para esses campos, usar `gh api`.

## Saúde da rodada

- Houve feedback (revisão independente com ressalvas + evidência A/B), nenhum desvio, nenhum override e nenhum `doc-bug`. Dois sinais anotados acima para fora da rodada: o marcador morto no core e o teste instável.
