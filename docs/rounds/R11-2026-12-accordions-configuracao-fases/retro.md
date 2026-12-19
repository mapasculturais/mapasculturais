# Retro — R11: Accordions nas seções da configuração de fases

> Retrospectiva da rodada, escrita na reconciliação (2026-12-16). Registra os sinais do fluxo, não um julgamento de mérito do código. Variante Minimal: issue única #172, PR único #188.

## O processo funcionando

- **O corte da R10 virou entrega própria e voltou.** O CA-26, cortado da R10 por custo e capturado na #172, foi entregue num PR só, com o registro da rodada nascendo junto (pasta R11 no primeiro artefato). A variante Minimal se confirmou na prática: uma issue, uma branch de tarefa que é a própria integração, sem épico.

## Desvios declarados no ato

- Um desvio, vindo do teste final: a etapa de recurso virou seção recolhível (ver `deviations.md`). Declarado no ato, com o PRD atualizado. Nenhum desvio descoberto depois do fato.

## Teste final com a pessoa autora

- Quatro rodadas de ajustes de apresentação (2026-12-16), todas resolvidas no mesmo PR: títulos no tamanho padronizado (a base do `mc-accordion` limita o título a 14px); Expandir/Diminuir e seção recolhível na etapa de recurso; recuo de 14px nas seções de comissões e selos (classe de tema do layout antigo); colisão de nome de classe com regra legada do tema e ícone de ajuda na linha do título.

## Sinais para as próximas rodadas (lições)

- **Fronteira do briefing apertada demais.** O componente do recurso foi excluído da fronteira por "já ser accordion", sem conferir que ele não mostrava o rótulo Expandir/Diminuir nem era recolhível como seção. Lição: ao herdar o entendimento de "já é accordion", conferir no template (ou em tela) o que o accordion realmente exibe.
- **Accordion novo precisa da sobrescrita da casa.** Todo `mc-accordion` com `withText` fora dos componentes que já sobrescrevem a base herda título de 14px, cartão de 870px e coluna de 30px para o ícone. A sobrescrita agora está copiada em quatro `style.css` (bloco de datas e os três componentes de fase, pela classe compartilhada `opportunity-phase-section`). Candidata a extração para um estilo compartilhado no tema — fora desta rodada, não absorvida.
- **Nome de classe novo × tema legado.** `opportunity-data-collection__category` colidiu com uma regra do CSS compilado do tema (grid de duas colunas). Lição: antes de nomear uma classe nova no padrão do componente, procurar o nome em `src/themes/BaseV2/assets/css/theme-BaseV2.css`.
- **Ícone de ajuda é bloco.** `faq-info` (módulo de FAQ) renderiza `div.mc-popover`; em títulos de accordion, usar flex inline.

## Independência da revisão

- A revisão de código independente não aconteceu: os três tipos de especialista falharam com "all keys failed or unavailable" (provedor de modelos, três tentativas seguidas). A revisão foi feita pelo facilitador, estática e com evidência executada (seletores de ocultação conferidos contra os templates reais dos componentes compartilhados, ganchos, condições, ordem e compilação dos templates). Registrado como lacuna de independência: os quatro achados posteriores vieram do teste em tela da pessoa autora, não de uma revisão.

## Sinais do ferramental

- Provedor de modelos instável para subagentes (revisão de código, especialista geral e arquiteto — mesma falha).
- `gh` 2.45: sem `--type`; `gh pr edit` falha — edição de PR pela API REST.
- Assets de componente são versionados por `filemtime`: mudanças de CSS e de template aparecem no ambiente de teste com um reload, sem rebuild — o teste final em quatro rodadas foi rápido por isso.

## Saúde da rodada

- Houve feedback (teste final com quatro rodadas), um desvio declarado no ato, nenhum override registrado e nenhum `doc-bug`.
