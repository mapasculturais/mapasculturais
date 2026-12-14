# Mini-briefing — R10 (Configuração de fases: datas e recurso)

> Registro da rodada (record) — selado no fechamento. Épico: #167, rodada R10. Variante: Condensed. Demanda do time, nascida de texto livre em 2026-12-10; triagem confirmada; briefing aprovado no chat em 2026-12-10 ("registre"), com as premissas A–E aceitas como escritas.

## Problema
Na aba **Configuração de fases** de uma oportunidade (tema BaseV2), quem monta o edital procura as datas — a informação que mais muda e mais precisa estar à vista — espalhadas pela fase:

1. **Publicação de resultados longe das datas** — na avaliação e na publicação final, a configuração de publicação vem depois de status (e, na avaliação, de comissões e método).
2. **Datas do recurso escondidas** — só aparecem dentro dos accordions do recurso, no fim da fase; e ativar o recurso é um botão solto ("Adicionar recurso"), fora do contexto das datas.
3. **Fase aberta longa e sem controle** — a maior parte das seções internas de uma fase aberta não tem Expandir/Diminuir; só Selos certificadores, Termo de execução, Textos explicativos e os dois blocos do recurso têm (e nascem recolhidas).

## Para quem
O gestor do edital: quem tem controle sobre a oportunidade e configura fases, comissões e publicação.

## Métrica de sucesso
Os seis critérios de aceite da demanda (CA-22 a CA-27), conferidos um a um na tela. Na prática: ao abrir qualquer fase, as três datas (da fase, de publicação e do recurso, quando ativo) aparecem como primeiro conteúdo; e o recurso é ativado e desativado ali mesmo.

## Como é hoje (âncora, 2026-12-10)
- **Coleta** — datas no topo; depois limites/vagas, categorias, tipos de proponente, faixas, botão "Configurar formulário", status, publicação (só quando a fase seguinte não é de avaliação) e selos.
- **Avaliação** — datas no topo; depois comissões, configuração do método de avaliação, avaliação automática por selos, campos visíveis aos avaliadores, textos explicativos, status, publicação, autoaplicação, selos e recurso.
- **Publicação final** — status, publicação, recurso, selos e termo de execução.
- Detalhamento componente a componente (arquivo e linha): seção "Estado atual verificado no código" do épico #167.

## O que muda
1. **Bloco de datas no topo** — em coleta, avaliação e publicação final, na ordem: datas da fase → publicação de resultados → datas do recurso (só com o recurso ativo). Na coleta seguida de avaliação, a publicação continua aparecendo na avaliação, como hoje. Os controles vizinhos das datas na coleta (ocultar datas da fase, incluir plano de trabalho, "habilitar data final" do fluxo contínuo) ficam no bloco.
2. **Recurso por checkbox** — no bloco de datas, nas fases de avaliação e de publicação final, no mesmo padrão do "Exigir termo de execução assinado" (RF-A31): marcar cria o recurso (fluxo de hoje) e mostra no topo as datas de coleta e de resposta do recurso; desmarcar pede confirmação e exclui (fluxo de hoje, com o aviso de exclusão permanente). O restante do recurso (formulário, comissões, opções, status, publicação do recurso) continua abaixo.
3. **Expandir/Diminuir em todas as seções internas** — com texto Expandir/Diminuir; as que já têm continuam como estão, sem envelope duplo. O da fase inteira (lista de fases) não muda.

## Premissas aceitas pela pessoa autora (2026-12-10)
- **A.** O bloco de datas nasce **aberto** (para ser de fato o primeiro conteúdo) e pode ser recolhido; as demais seções novas nascem **recolhidas**, como as existentes (decisão do Produto de 25/09/2026, issue #89).
- **B.** Os títulos "Recurso" e "Resposta do recurso" continuam mostrando o resumo das datas quando recolhidos — só os campos de data sobem.
- **C.** Na publicação final, a seção "Termo de execução" continua no corpo da fase, abaixo; não sobe para o bloco de datas.
- **D.** O botão "Excluir recurso" existente no corpo do recurso continua lá; só o "Adicionar recurso" é substituído pelo checkbox.
- **E.** Fluxo contínuo: o recurso continua oculto na avaliação e presente na publicação final, exatamente como hoje.

## Constraints
- Só organização da tela: nenhuma regra de negócio de sincronização entre fases, validação de datas entre fases ou API muda; criar e excluir recurso usam os fluxos de hoje (`createAppealPhase` / `destroy`).
- Vale para o tema BaseV2 — os componentes-alvo são dele; BaseV1 não é tocado.
- A aba **Inscrições e Resultados** usa o mesmo componente de recurso (`opportunity-appeal-phase-config`) e não pode mudar: as alterações nele ficam restritas à aba de configuração (`tab === 'config'`).
- Como o estado do recurso passa a ser compartilhado entre o bloco de datas (topo) e o corpo do recurso (abaixo) fica com a Engenharia (desenho técnico da Etapa 2).
- Sem refatoração ampla, sem mudança de schema ou de API.

## Out of scope
1. Comportamento da aba "Inscrições e Resultados".
2. Os mini-cards recolhidos da lista de fases (recurso e termo de execução), salvo ajuste mínimo de sincronização que a mudança de datas/recurso exigir.
3. Refatoração ampla, mudança de schema ou de API; regras de negócio de sincronização e de validação de datas entre fases; API de criação/exclusão do recurso.
4. Tema BaseV1.

## Lacuna declarada
- Não foi informado o que motivou a mudança agora (âncora "problema / por que agora": cobertura parcial). Não afeta o desenho do escopo; pode ser acrescentado na retrospectiva.

## Critérios (aplicados ao PRD vivo)
CA-22 a CA-27 — ver RF-A37 em [prd.md](../../reference/prd.md). Jornada afetada: J8 (montagem do edital), passo 3, em [jornadas.md](../../reference/jornadas.md).

## Adendo (2026-12-10) — decisão após a avaliação de viabilidade (#169)

Registro datado; o texto acima não é reescrito. Decisões da pessoa autora, tomadas com base na avaliação de viabilidade publicada em #169:

1. **Corte de escopo:** o item 3 de "O que muda" (Expandir/Diminuir em todas as seções internas) sai desta rodada e segue como entrega própria. Ficam nesta rodada os itens 1 e 2 — bloco de datas no topo e recurso por checkbox. Estimativa revisada: 1,5–2,5 dias assistidos (a avaliação estimou 3–5 dias com os três objetivos juntos).
2. **Premissa A (reduzida):** o bloco de datas nasce **aberto** e pode ser recolhido; as seções que já são accordion continuam como estão. Com o corte do item 3, nenhuma outra seção nova vira accordion nesta rodada.
3. **Premissa E (reescrita):** em fluxo contínuo, a criação do recurso fica oculta na avaliação **e também na publicação final** — alinhada à regra do servidor, que recusa a criação de recurso em fluxo contínuo (`src/modules/OpportunityAppealPhase/Module.php:168-170`). O corpo do recurso permanece exibido quando já houver recurso.
4. **Registrado à parte:** a divergência de condições no componente do recurso em fluxo contínuo (resumo de datas × campo de término) segue como issue própria.

Os critérios desta rodada passam a ser CA-22 a CA-25 e CA-27; CA-26 fica reservado para a entrega própria.

## Adendo (2026-12-11) — esclarecimento após o teste final

Registro datado; o texto acima não é reescrito.

1. **O que sobe da publicação para o bloco de datas:** do item 2 de "O que muda", sobem somente a data/hora de publicação de resultados e a opção "Publicar automaticamente" (com seus avisos), sob o título "Data de publicação". O restante da seção "Publicação de Resultados" (botões Publicar/Despublicar e as opções de detalhes das avaliações) permanece abaixo, como estava antes. Esclarecimento da pessoa autora em 2026-12-11, registrado nas tarefas #177 e #178; o critério CA-22 não muda.

## Adendo (2026-12-14) — segundo esclarecimento após o teste final

Registro datado; o texto acima não é reescrito.

1. **Título da fase:** o campo "Título" (avaliação) e o nome das fases de coleta que não são a primeira ficam logo acima do bloco "Datas", fora dele; o cabeçalho "Datas", com Expandir/Diminuir, continua.
2. **Sem o texto "A publicação do resultado é opcional."** na parte de publicação que está no bloco.
3. **Rótulos e linha única:** os campos de data da fase se chamam "Data e hora de início" e "Data e hora do término"; o campo de data/hora da publicação dos resultados entra na mesma linha, identificado pelo rótulo que já tem (o subtítulo "Data de publicação" deixa de existir); "Publicar automaticamente", com seus avisos, fica na linha seguinte. As datas do recurso mantêm "Início"/"Término" sob seus subtítulos.

Esclarecimento da pessoa autora em 2026-12-14, registrado nas tarefas #177 e #178; os critérios CA-22 a CA-25 e CA-27 não mudam.

## Adendo (2026-12-14, 2) — ajustes finos de apresentação (teste final)

Registro datado; o texto acima não é reescrito.

1. **Rótulos sem "hora":** fases — "Data de início", "Data do término" e "Data de publicação dos resultados"; recurso — "Data de início" e "Data de término".
2. **Título do bloco:** "Datas da fase", no tamanho dos títulos das outras seções da fase.
3. **Excluir recurso:** o botão "Excluir recurso" sai do corpo do recurso; a exclusão fica só na checkbox do bloco de datas (com a mesma confirmação). A premissa D (o botão continua) é revista.

Esclarecimento da pessoa autora em 2026-12-14, registrado nas tarefas #177 e #178; os critérios CA-22 a CA-25 e CA-27 não mudam.
