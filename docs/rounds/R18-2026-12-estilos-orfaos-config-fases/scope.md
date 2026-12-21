# Scope — R18: Estilos órfãos da configuração de fases

> Registro da rodada (record) — variante Minimal por override, issue única #186 (a issue é o briefing). Criado em 2026-12-21; selado na reconciliação.

## Requisitos alterados

- Nenhum requisito do PRD. A limpeza remove duas regras de estilo sem uso do tema BaseV2, sem efeito visual: `.opportunity-appeal-phase-config__datepicker` (disposição dos campos de data da configuração de recurso) e `.opportunity-data-collection__section` (bordas e espaçamento de uma seção da configuração de coleta). Nenhum documento em `docs/reference/` descreve essas classes.

## Requisitos introduzidos

- Nenhum requisito novo de produto.

## Descontinuados

- Nenhum comportamento. As duas regras sem uso deixam de existir no Sass do tema.

## Classificação

- Os critérios objetivos apontavam a variante Technical (origem técnica, comportamento preservado). Decidido Minimal por override, registrado na issue #186 em 2026-12-21: *"limpeza de duas regras sem uso; não muda nada visível e cabe em uma tarefa única"*.

## Fora de escopo da rodada

1. O build do tema e a recompilação da imagem — por decisão da pessoa autora (2026-12-21): em produção o build roda na construção da imagem (`docker/Dockerfile:95`); localmente, `dev/watch.sh` com o ambiente no ar.
2. Outras regras sem uso nos mesmos arquivos (`__delete`, `__trash`, `__preponent`, `__registration`) — sinal para a retrospectiva.
3. `evaluation-step__section`, citada no desenho da R10 ao lado da regra removida, continua em uso e não foi tocada.

## Critérios de aceite

Os quatro critérios da issue #186, na redação confirmada na triagem de 2026-12-21:

1. As duas regras saem de `_opportunity-appeal-phase-config.scss` e `_opportunity-phase-config-data-collection.scss`, sem alterar outras regras.
2. O tema compila sem erro, e os dois seletores não aparecem mais no CSS gerado — conferência de compilação com saída em arquivo temporário; nenhum artefato de build entra no PR.
3. Nenhuma mudança visual na Configuração de fases (as classes não eram usadas).
4. Build e imagem ficam fora da tarefa, como decidido.
