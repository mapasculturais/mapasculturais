# Scope — R16: Vazamento de listener em campos de entidade

> Registro da rodada (record) — variante Minimal, issue única #182 (a issue é o briefing). Criado em 2026-12-18; selado na reconciliação.

## Requisitos alterados

- Nenhum requisito do PRD. A correção elimina um defeito interno de desempenho e memória: o componente de campo de entidade (`entity-field`) cancela agora a inscrição no aviso global de "entidade salva" (`entitySave`) quando é desmontado. Nenhum documento em `docs/reference/` descreve esse ouvinte, e o README do componente não o documenta.

## Requisitos introduzidos

- Nenhum requisito novo de produto.

## Descontinuados

- Nenhum.

## Fora de escopo da rodada

1. Os temporizadores (`setTimeout`) do `entity-field`, que também não são limpos na desmontagem — sinal registrado na retrospectiva.
2. O padrão equivalente em outros componentes de núcleo (seis componentes com ouvintes em `window`/`document` sem remoção) e a infraestrutura de teste JavaScript do repositório.
3. #186 (estilos órfãos da configuração de fases).

## Critérios de aceite

Os quatro critérios da issue #182, na redação confirmada na triagem de 2026-12-18:

1. Depois de montar e desmontar campos (troca de aba, recolher e expandir), a quantidade de ouvintes de `entitySave` volta ao número de campos visíveis — não cresce a cada ciclo.
2. Enquanto o campo está na tela, o comportamento atual se mantém: ao salvar uma entidade, o campo recalcula o estado de somente leitura como hoje.
3. A correção se limita ao componente `entity-field`: registro e cancelamento do ouvinte em `script.js`, e o README do componente se ele documentar o ouvinte.
4. Nada mais muda: os demais campos, o `entity-actions` e o restante do formulário seguem iguais.
