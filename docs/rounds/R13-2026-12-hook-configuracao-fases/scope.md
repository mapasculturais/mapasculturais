# Scope — R13: Hook de configuração de fases disparado duas vezes

> Registro da rodada (record) — variante Minimal, issue única #183 (a issue é o briefing). Criado em 2026-12-17; selado na reconciliação.

## Requisitos introduzidos

- Nenhum requisito novo de produto. A correção restabelece o contrato de um ponto de extensão existente: na fase de coleta da aba Configuração de fases, o hook de template `opportunity-data-collection-config` volta a ser aplicado uma única vez em cada posição (`before`, `begin`, `end`, `after`). Até aqui a posição `end` era aplicada duas vezes — no bloco de datas (par do `begin`) e de novo, órfã, dentro do accordion "Limites" —, e qualquer plugin ou tema que escuta `template(opportunity.edit.opportunity-data-collection-config):end` recebia o evento em dobro a cada renderização.

## Requisitos alterados

- Nenhum requisito do PRD. Nenhum documento em `docs/reference/` descreve esse hook (busca por `data-collection-config` sem resultados em 2026-12-17) — não há referência a atualizar.

## Descontinuados

- Nenhum.

## Fora de escopo da rodada

1. Criar, renomear ou reposicionar qualquer hook.
2. #186 — estilos órfãos da configuração de fases (mesma origem: revisão de código da #177).
3. PR ao repositório de origem (`mapasculturais/mapasculturais`), que tem a mesma duplicação em `develop` e em `master` — decisão registrada no aceite.

## Critérios de aceite

Os quatro critérios da issue #183, na mesma redação:

1. No template, cada posição do hook (`before`, `begin`, `end`, `after`) aparece uma única vez; o `end` que permanece é o do bloco de datas.
2. Em modo desenvolvimento, a renderização do template traz o marcador `<!-- TEMPLATE HOOK: template(opportunity.edit.opportunity-data-collection-config):end -->` exatamente uma vez.
3. O diff se limita à linha removida; os hooks `-form`, `bottom` e os demais ficam iguais.
4. A aba Configuração de fases (fase de coleta) segue funcionando, sem mudança visível.
