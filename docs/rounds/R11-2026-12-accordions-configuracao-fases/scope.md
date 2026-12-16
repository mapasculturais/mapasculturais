# Scope — R11: Accordions nas seções da configuração de fases

> Registro da rodada (record) — variante Minimal, issue única #172 (a issue é o briefing). Selado na reconciliação.

## Requisitos introduzidos

- **CA-26** (em RF-A37, `docs/reference/prd.md`) — todas as seções internas de uma fase aberta na Configuração de fases têm Expandir/Diminuir via `mc-accordion`, recolhidas por padrão; o bloco "Datas da fase" continua aberto por padrão.
- **Jornada J8** (passo 3, `docs/reference/jornadas.md`) — as seções abaixo do bloco de datas ficam recolhíveis.

## Requisitos alterados

- **RF-A37** — **antes:** só o bloco de datas, selos, termo de execução, textos explicativos e os blocos do recurso tinham Expandir/Diminuir; as demais seções internas ficavam sempre abertas. **agora:** todas as seções internas de uma fase aberta têm Expandir/Diminuir, recolhidas por padrão, com títulos no tamanho padronizado das seções; a etapa de recurso, quando ativa, é uma seção recolhível ("Etapa de recurso") com os dois blocos dentro — esclarecido pela pessoa autora no teste final (desvio 1).

## Descontinuados

- Nenhum.

## Fora de escopo da rodada

1. Mudar o que está dentro das seções (campos, condições, componentes compartilhados e suas regras).
2. Aba "Inscrições e Resultados", mini-cards recolhidos da lista de fases, SCSS do tema BaseV2 e regras de negócio.
3. #173 (datas do recurso em fluxo contínuo) e os achados à parte (#182–#186).
