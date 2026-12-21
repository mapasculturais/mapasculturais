# Scope — R10: Configuração de fases — datas e recurso

> Editável dentro da rodada; imutável após o fechamento. **Selado na reconciliação (2026-12-16).** Épico #167 (variante Condensed). Briefing: `mini-briefing.md` (aprovado em 2026-12-10; adendo de 2026-12-10 após a avaliação de viabilidade, #169).

## Requisitos introducidos

- **RF-A37** — Organização da tela de Configuração de fases: bloco de datas no topo (fase, publicação e recurso quando ativo) e ativação de recurso por checkbox. *(2026-12-10: a parte "seções internas recolhíveis" saiu desta rodada — ver Fora de escopo, item 5.)*
- **CA-22 a CA-25 e CA-27** — critérios de aceite de RF-A37 mantidos nesta rodada. CA-27 foi reescrito em 2026-12-10: em fluxo contínuo, a criação do recurso fica oculta na avaliação e também na publicação final. *(CA-26 fica reservado para a entrega própria.)*
- **Jornada J8** (montagem do edital), passo 3 — descreve a nova organização da aba em `docs/reference/jornadas.md`.

## Requisitos alterados

- **RF-A15 / J4** (fase de recurso) — **antes:** na configuração, o gestor cria a fase de recurso pelo botão "Adicionar recurso", dentro do corpo da fase de avaliação ou da publicação final. **agora:** pela checkbox do bloco de datas (marcar = criar; desmarcar = confirmar e excluir). O endpoint `POST(opportunity.createAppealPhase)` e o fluxo do proponente não mudam.
- **RF-A31** (termo de execução) — **antes:** seção "Termo de execução" no corpo da fase final, depois de status, publicação, recurso e selos. **agora:** continua no corpo da fase final, abaixo do bloco de datas; toggle e campos inalterados (muda apenas a posição relativa, porque a configuração de publicação sobe para o bloco de datas).

## Descontinuados

- Botão "Adicionar recurso" na aba de configuração (substituído pela checkbox do bloco de datas).
- Campos de data do recurso dentro dos accordions "Recurso" e "Resposta do recurso" (sobem para o bloco de datas; os títulos mantêm o resumo das datas).
- Criação de recurso na publicação final em fluxo contínuo (a tela oferecia o que o servidor recusa — `src/modules/OpportunityAppealPhase/Module.php:168-170`); em fluxo contínuo a criação fica oculta nas duas fases.

## Fora de escopo da rodada

1. Comportamento da aba "Inscrições e Resultados" (usa o mesmo componente de recurso — não muda).
2. Mini-cards recolhidos da lista de fases (recurso e termo de execução), salvo ajuste mínimo de sincronização que a mudança de datas/recurso exigir.
3. Refatoração ampla, mudança de schema ou de API; regras de negócio de sincronização e de validação de datas entre fases; API de criação/exclusão do recurso.
4. Tema BaseV1.
5. **Expandir/Diminuir em todas as seções internas** (objetivo 3 da demanda, critério CA-26) — **cortado em 2026-12-10**, por decisão da pessoa autora após a avaliação de viabilidade (#169: 3–5 dias assistidos com os três objetivos, contra 1–2 estimados); segue como entrega própria. O bloco de datas continua sendo um accordion aberto por padrão.
6. **Divergência de condições no componente do recurso em fluxo contínuo** (resumo de datas × campo de término) — comportamento atual; segue como issue à parte (decisão de 2026-12-10).

## Decisões da rodada (2026-12-10, após a avaliação de viabilidade #169)

- **Cortar:** objetivos 1 e 2 nesta rodada (estimativa revisada: 1,5–2,5 dias assistidos); objetivo 3 como entrega própria.
- **Fluxo contínuo:** a criação do recurso passa a ficar oculta também na publicação final (premissa E reescrita; CA-27 reescrito).
- **Divergência do recurso em fluxo contínuo:** issue à parte.
