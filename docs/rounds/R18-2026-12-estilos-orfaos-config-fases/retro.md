# Retro — R18: Estilos órfãos da configuração de fases

> Retrospectiva da rodada, escrita na reconciliação (2026-12-21). Registra os sinais do fluxo, não um julgamento de mérito do código. Variante Minimal por override: issue única #186, PR único #198.

## O processo funcionando

- **Classificação com o registro no lugar.** Os critérios objetivos pediam Technical; a decisão de Minimal ficou registrada como override, com o motivo nas palavras de quem decidiu e o evento D correspondente — é o que permite, mais tarde, calibrar o critério de origem técnica para limpezas pequenas.
- **Evidência de compilação em arquivo temporário**, três vezes e por três executores diferentes (implementador, revisor, especialista de testes), com o mesmo delta exato — sem rodar o build nem commitar artefato, como decidido.
- **Revisão antes da suíte, suíte uma vez** — terceira rodada seguida no padrão.
- **A revisão achou a origem do órfão**: os PRs da R10 (#177 e #178) tiraram os elementos do markup e deixaram o Sass. Fica a lição de revisão: quando um PR remove um elemento, conferir as regras de estilo que só ele usava.

## Desvios declarados no ato

- Nenhum. O que entrou é exatamente o escopo: dois arquivos, 27 remoções.

## Teste final

- Mudança propositalmente invisível; não há o que testar manualmente. A evidência é a conferência de compilação (seletores fora do CSS gerado, resto idêntico). Fechamento autorizado pela pessoa autora ("feche", 2026-12-21).

## Sinais para as próximas rodadas (lições)

- **Não completar o "par" por engano.** O desenho da R10 cita `evaluation-step__section` como abandonada ao lado da regra removida — mas ela continua viva em três templates. A limpeza corretamente não a tocou; o desenho é registro histórico e fica como está.
- **Mais regras sem uso nos mesmos arquivos**: `opportunity-appeal-phase-config__delete`, `opportunity-data-collection__trash`, `__preponent` (com `.field__preponent` aninhado) e `__registration` — nenhuma referência em markup nem scripts. Candidatas a issue própria de limpeza.
- **A regra de rodar a suíte antes do PR custa 37 minutos numa mudança só de Sass**, que a suíte não compila. Vale o time decidir se a regra vale para mudanças só de estilo — nesta rodada foi seguida como está.
- **Divergência entre a instrução e a ferramenta de eventos**: a referência de instrumentação documenta os campos do override e do evento D como `type`, `contested_criterion`, `stated_reason`; a ferramenta exige `override_type`, `disputed_criterion`, `declared_reason`. Ajustado na chamada; a instrução merece atualização.
- Sinais anteriores seguem abertos: temporizadores do `entity-field`, seis componentes com ouvintes sem remoção, README do `entity-field` desatualizado, particularidade do primeiro processo de teste em banco zerado, `QuotaRankingTest` instável (não falhou nesta), marcador `<!-- TEMPLATE HOOK -->` morto, formato `{error: true, message}` não lido, espelho legado de `appealPhase`.

## Sinais do ferramental

- Worktree sem dependências de front-end: sexta aplicação da receita, sem retrabalho — ainda fora de qualquer runbook.
- O reinício de fim de semana derrubou o ambiente de testes e limpou o `/tmp` da sessão (os arquivos temporários das rodadas anteriores se perderam; nenhum efeito nos registros, que estão no repositório e na plataforma). `docker compose up -d` em `dev/` e `dev/watch.sh` recompõem tudo em um minuto.
- `gh pr edit` (gh 2.45) segue falhando sem mutar; endpoint REST para corpos de PR.

## Saúde da rodada

- Houve feedback (revisão independente com ressalvas de registro + compilação conferida três vezes), nenhum desvio, **1 override** (variante, registrado) e nenhum `doc-bug`.
