# Retro — R16: Vazamento de listener em campos de entidade

> Retrospectiva da rodada, escrita na reconciliação (2026-12-18). Registra os sinais do fluxo, não um julgamento de mérito do código. Variante Minimal: issue única #182, PR único #196.

## O processo funcionando

- **Lição da R15 aplicada: uma única rodada de suíte.** Revisão independente primeiro (aprova, sem ajustes), suíte completa depois — 36 minutos, uma rodada só, contra as duas da rodada anterior.
- **Evidência antes/depois em duas camadas**, sem infraestrutura de teste JavaScript no repositório: o `script.js` real em ambiente simulado, e o componente montado pelo Vue 3.5.30 real (renderizador sem host DOM), que dirigiu `created()`/`beforeUnmount()` e entregou a mesma referência de função ao `removeEventListener` nas 50 desmontagens. Padrão viável para outros componentes, sem instalar nada.
- **Explicação simples antes da triagem a pedido da pessoa autora**: a issue saiu da pré-triagem no mesmo dia.

## Desvios declarados no ato

- Nenhum. O que entrou é exatamente o escopo: o `beforeUnmount()` do componente.

## Teste final

- Comportamento invisível na tela; a evidência é o teste antes/depois com o componente real. A pessoa autora autorizou o fechamento ("Pode", 2026-12-18) sem relatar teste manual no ambiente — registrado como está e combinado no plano (teste final bem-vindo, não exigido).

## Sinais para as próximas rodadas (lições)

- **Mesmo componente, outros vazamentos.** `this.__timeout` (debounce do `change`) e `this._saveTimeout` (autosave da custom-table) não são limpos na desmontagem: um temporizador pendente pode disparar sobre um campo destruído, alterar `entity[prop]`, emitir `change` em instância morta e chamar `entity.save()`. `_customTableSaveTimeout` só recebe `null` — variável morta. Candidato a issue própria.
- **Seis componentes de núcleo com o mesmo padrão** (ouvintes em `window`/`document` sem `removeEventListener`): `mc-popover`, `entity-gallery`, `entity-gallery-video`, `entity-table` (tem `beforeUnmount`, mas só interrompe o auto-scroll), `mc-tabs`, `mc-file`. A maioria usa arrow functions anônimas, não removíveis sem trocar por handler nomeado. Candidato a issue única de limpeza.
- **README do `entity-field` desatualizado** em várias props (`hiddenLabel` vs `hideLabel`, `change` via um `defineNames` inexistente, ~15 props não documentadas). Sinal de documentação.
- **Primeiro processo de teste em banco zerado roda como usuário 1.** Os updates de dados do entrypoint gravam o usuário autenticado no arquivo do provedor de autenticação de teste; o primeiro processo PHPUnit que renderiza uma página BaseV2 como visitante herda esse usuário no objeto JavaScript do rodapé e morre com `TypeError` (`GuestUser` onde se espera `User`). Não afeta a suíte completa (o primeiro teste é de e-mail), mas afeta testes de fumaça após `down`. Sinal de ferramental.
- **`QuotaRankingTest` instável** — não falhou nesta rodada; segue intermitente (2 falhas em 5 rodadas completas).
- **Sinais anteriores ainda sem issue**: marcador `<!-- TEMPLATE HOOK -->` morto; formato `{error: true, message}` não lido pela camada genérica; espelho legado de `appealPhase` em `evaluation_method_configuration_meta`.

## Sinais do ferramental

- Worktree sem dependências de front-end: quarta aplicação da receita de completar o ambiente — sem retrabalho, mas segue fora de qualquer runbook.
- `gh pr edit` (gh 2.45) continua falhando sem mutar; endpoint REST para corpos de PR.

## Saúde da rodada

- Houve feedback (revisão independente sem ressalvas + teste antes/depois em duas camadas), nenhum desvio, nenhum override e nenhum `doc-bug`. Seis sinais anotados para fora da rodada.
