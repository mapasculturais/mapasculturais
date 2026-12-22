# Retro — R15: Referência órfã de recurso ao excluir a fase

> Retrospectiva da rodada, escrita na reconciliação (2026-12-18). Registra os sinais do fluxo, não um julgamento de mérito do código. Variante Minimal: issue única #193, PR único #195.

## O processo funcionando

- **Da hipótese à correção em três passos rastreáveis.** A retrospectiva da R12 levantou a suspeita; a triagem da #185 confirmou por leitura do código e abriu a #193; a pessoa autora reproduziu o defeito no ambiente (a fase de recurso da OP 12 sumiu e a referência ficou); a correção nasceu com teste automatizado vermelho na base e verde depois.
- **A revisão independente fechou o ponto do hook.** O implementador já tinha justificado o `remove:before` contra o fonte do Doctrine 2.16; o revisor confirmou e os ajustes (consulta exata pela referência serializada, predicado único do módulo de fases, relatório só no primeiro processo do runner, testes filtrados pelos donos criados) entraram antes do merge.
- **O merge esperou a segunda rodada completa da suíte**, porque os ajustes da revisão mudaram lógica real.
- **O update de dados foi validado no banco real do ambiente de teste**: 2 referências órfãs removidas pelo runner multicore (uma antiga, da OP 1; outra criada pelo teste da pessoa autora, da OP 12), com registro no ledger.

## Desvios declarados no ato

- Nenhum. O que entrou é exatamente o escopo: hook, update de dados, testes e as notas de documentação.

## Teste final

- **Reparo dos órfãos**: testado pela pessoa autora no ambiente, depois do update rodado pelo runner real ("tudo ok", 2026-12-18). **Comportamento do hook**: coberto pelos testes automatizados (rota da interface, fase na lixeira, cascata da oportunidade inteira); não houve teste manual no ambiente, que não tinha o código da branch — registrado como está.

## Sinais para as próximas rodadas (lições)

- **Suíte completa só depois dos ajustes da revisão.** Nesta rodada foram duas rodadas completas (cerca de 65 minutos no total), porque a revisão mudou lógica depois da primeira. Lição: encadear revisão → ajustes → suíte única, ou declarar desde o plano que haverá duas rodadas.
- **Worktree nasce sem dependências de front-end — terceira vez.** A receita de completar o ambiente (cópias por hardlink do checkout principal) está confirmada em três rodadas; vale virar passo documentado no runbook de testes.
- **`QuotaRankingTest` instável.** Nesta rodada não falhou; segue intermitente (2 falhas em 4 rodadas completas, em métodos distintos, sempre passando isolado). Issue proposta.
- **Espelho legado de `appealPhase` em `evaluation_method_configuration_meta`** mantém o valor bruto antigo depois da remoção — inerte na leitura, mas visível por `@select` na ApiQuery. Sinal para a fila.
- **Sinais das rodadas R13 e R14 ainda sem issue**: o marcador `<!-- TEMPLATE HOOK -->` morto no core e o formato `{error: true, message}` não lido pela camada genérica de requisições.

## Sinais do ferramental

- `gh pr edit` (gh 2.45) falha sem mutar (campo `projectCards` aposentado); para editar corpo de PR, usar o endpoint REST.
- O runner multicore executa cada closure de `mc-updates.php` em todos os processos: entradas novas devem reportar só no primeiro (`PROCESS_NUM == 1`).

## Saúde da rodada

- Houve feedback (revisão independente com ressalvas acolhidas, teste antes/depois e validação do update no banco real), nenhum desvio, nenhum override e nenhum `doc-bug`. O PRD (CA-24) foi alterado; a validação de Produto fica como pendência informada no aceite.
