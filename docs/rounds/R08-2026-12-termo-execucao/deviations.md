# Deviations — R08: Termo de execução assinado

> Registro de desvios da rodada. Cada entrada: tripla factual (planejado → implementado → motivo nas palavras de quem decidiu) + link do documento de referência atualizado. Criado em 2026-12-01; fechado na reconciliação.

## 1. Validação da janela obrigatória (tarefa #154)

- **Planejado:** validação da janela obrigatória (exigência ativa sem abertura/fechamento) no hook `entity(Opportunity).save:before` (technical-design.md, T1 — "What to do", item de validação).
- **Implementado:** validação híbrida — `should_validate` nos metadados `executionTermWindowOpen/Close` + hook `entity(Opportunity).validationErrors` anexando o erro também ao `executionTermRequired`; o `save:before` ficou apenas com a limpeza dos campos ao desativar a exigência.
- **Motivo (palavras do implementador):** "o `PATCH_single` filtra erros apenas para campos presentes na requisição (`ControllerEntityActions.php:250-269`) — um PATCH do toggle sozinho passaria com a janela vazia; e exceção em `save:before` viraria erro 500 genérico, sem validação por campo".
- **Documento de referência atualizado:** `docs/rounds/R08-2026-12-termo-execucao/technical-design.md` (T1) — 2026-12-01.

## 2. Ações do gestor por inscrição, não no slot de ações em lote (tarefa #157)

- **Planejado:** ações de prorrogar prazo e dispensar no slot `#actions` da lista de inscritos (technical-design.md, T4 — "Fronteiras"; o desenho citava o precedente CA-21).
- **Implementado:** ações por linha — coluna "Termo de execução" na tabela + evento global + modal renderizado na view (precedente F1 da correção de notas); gravação via `Entity::save()` dentro de `disableAccessControl()` (padrão de `Registration::_setStatusTo()`), preservando EntityRevision.
- **Motivo (palavras do implementador):** "o slot `#actions` é a área de ações **em lote**; a tarefa exige ações **por inscrição** — o precedente correto para ação por linha é o F1 (coluna + evento global + modal); o CA-21 citado no desenho é lote". Sobre o save: "inscrições fora de rascunho não têm `canUser('modify')` nem para gestores — o padrão canônico é o de `_setStatusTo()`".
- **Documento de referência atualizado:** `docs/rounds/R08-2026-12-termo-execucao/technical-design.md` (T4) — 2026-12-02.

## 3. Ramo genérico da importação reestruturado (tarefa #158)

- **Planejado:** hook de candidatos aplicado nos dois ramos do método-hook de importação, "aditivo, sem mudar a DQL" (ADR-0021; technical-design.md, T5).
- **Implementado:** no ramo genérico, o laço streaming (`setMaxResults(1)` + `while`) foi substituído por materialização de ids + hook + `foreach`; filtros WHERE intactos — sem consumidor do hook, o conjunto importado é idêntico.
- **Motivo (palavras do implementador):** "com o laço anterior, um candidato removido pelo filtro faria a query retornar sempre o mesmo registro — loop infinito. Necessário, não cosmético."
- **Documento de referência atualizado:** `docs/rounds/R08-2026-12-termo-execucao/technical-design.md` (T5) — 2026-12-02.

## 4. Liberação automática via listener postFlush (tarefa #158)

- **Planejado:** liberação executada diretamente nos hooks `file(executionTerm).insert:after` e `entity(Registration).save:after` (ADR-0021 item 5; technical-design.md, T5).
- **Implementado:** os hooks apenas enfileiram (fila request-scoped); a reimportação executa num listener Doctrine `postFlush` (`ExecutionTerm\PostFlushReleaseListener`), com dreno antes do processamento (anti-reentrância) e reanexação do owner do arquivo após o `em->clear()` da importação.
- **Motivo (palavras do implementador):** "o insert do arquivo ocorre no meio do commit do Doctrine e o save:after antes do flush dos metadados; o `em->clear()` da rotina de importação no meio do commit descartaria inserts pendentes. O postFlush é o ponto seguro."
- **Documento de referência atualizado:** `docs/rounds/R08-2026-12-termo-execucao/technical-design.md` (T5) — 2026-12-02.

## 5. Descoberta de fases de destino por query própria — workaround de bug pré-existente (tarefa #158)

- **Planejado:** liberação nas "fases posteriores da linha" usando a navegação existente (`getDownstreamMainPhases` / cadeia `nextPhase`).
- **Implementado:** query própria `getDownstreamReportingPhases` para localizar as fases de acompanhamento/prestação posteriores à fase final.
- **Motivo (palavras do implementador):** "bug pré-existente: o getter `entity(Opportunity).get(lastPhase)` usa `return $this` em vez de atribuir `$value` (OpportunityPhases/Module.php:1116) — o retorno é descartado pelo sistema de hooks, `lastPhase` da fase final fica null e o `nextPhase` dela é zerado. Não corrigido aqui (mudaria a cascata de sync — fora de escopo); documentado no docblock."
- **Encaminhamento:** bug registrado como product-feedback (issue própria, label `product-feedback`) — correção fora do escopo da R08.
- **Documento de referência atualizado:** `docs/rounds/R08-2026-12-termo-execucao/technical-design.md` (T5) — 2026-12-02.

## 6. Apenas PDF nos dois file groups (QA com o PO)

- **Planejado:** os dois file groups da feature — `executionTermModel` (documento-modelo da fase, Opportunity) e `executionTerm` (termo do proponente, Registration) — com tipos de arquivo amplos na implementação inicial (`application/pdf`, `image/*`, `application/*`).
- **Implementado:** ambos restritos a `^application/pdf$`, com mensagem de erro explícita ("Tipo de arquivo não suportado. Envie apenas arquivo em PDF.") — `src/modules/ExecutionTerm/Module.php:1051-1070`.
- **Motivo (decisão do PO no QA de 2026-12-07):** o termo de execução é um documento formal assinado; aceitar imagem ou outros tipos dilui a exigência e dificulta a conferência pelo gestor. PDF único nos dois anexos.
- **Documento de referência atualizado:** `docs/reference/prd.md` (RF-A31, RF-A32) — 2026-12-07.

## 7. Falha silenciosa de upload no componente genérico `entity-file` (QA)

- **Planejado:** upload do termo usando o componente genérico `entity-file` (src/modules/Entities/) sem alterações no componente — o desenho confinava todas as mudanças ao módulo ExecutionTerm (mais o hook em OpportunityPhases).
- **Implementado:** correção no componente compartilhado — o `catch` do upload engolia a resposta de validação do servidor; agora a mensagem real é exibida inline na modal (`parseUploadError`) e emitida no evento `error` (`src/modules/Entities/components/entity-file/script.js`). Fronteira de módulo expandida além do desenho; a correção beneficia todas as telas que usam `entity-file`.
- **Motivo (QA de 2026-12-07):** o erro de upload (ex.: a recusa PDF-only do desvio #6) não aparecia na UI — o usuário não sabia por que o anexo falhava. Aceito como correção de falha silenciosa pré-existente no caminho da feature.
- **Documento de referência atualizado:** `docs/rounds/R08-2026-12-termo-execucao/technical-design.md` (T2) — 2026-12-07.

## 8. Minicards na visão colapsada das fases (`opportunity-phases-config`, QA)

- **Planejado:** configuração do termo apenas na área de publicação da fase final (technical-design.md, T1); sem nenhuma indicação visual na lista de fases (`opportunity-phases-config`, módulo Opportunities — fora das fronteiras do desenho).
- **Implementado:** a fase final com termo configurado exibe na visão colapsada um minicard "Termo de execução" (janela de envio) no estilo do minicard de recurso; e o minicard de recurso passou a renderizar também no item da fase final quando ela tem `appealPhase` (recurso anexado direto na publicação) — empilhados: recurso acima, termo abaixo (`Opportunities/components/opportunity-phases-config/template.php:77-132` + `appealPhaseOf()` no script.js). As datas da fase final são lidas de `publishTimestamp` (a fase final não tem `registrationFrom/To`). Fronteira expandida para o módulo Opportunities.
- **Motivo (decisão do PO no QA de 2026-12-07):** o gestor precisa ver a janela do termo sem expandir a fase — e o recurso anexado direto na fase final ficava invisível na visão colapsada (mesmo problema de exibição, corrigido junto).
- **Documento de referência atualizado:** `docs/reference/jornadas.md` (J10) e `docs/reference/architecture.md` (§14.4) — 2026-12-07.

## 9. Guarda de ciclo em `src/core/Entities/Opportunity.php` (QA — bug de plataforma)

- **Planejado:** nenhuma alteração no núcleo — o desenho declarava uma única alteração fora do módulo ExecutionTerm (o hook de candidatos em OpportunityPhases, desvio já registrado como mudança aditiva).
- **Implementado:** guarda de ciclo em `Opportunity::registerRegistrationMetadata()` / `unregisterRegistrationMetadata()` (`src/core/Entities/Opportunity.php:1863-1888+`) — os ids de fases visitados são propagados pela cadeia recursiva e cortam o ciclo no primeiro reencontro. Com mais de uma fase `isLastPhase=1` na mesma oportunidade, o getter `previousPhase` podia formar ciclo (A.previousPhase = B e B.previousPhase = A) e a caminhada entrava em recursão infinita.
- **Motivo (QA de 2026-12-07):** loop infinito descoberto com fase final duplicada — a causa raiz é bug de plataforma (#164, product-feedback: o mc-update não desmarca a final anterior ao criar uma nova). A correção da causa fica fora do escopo da R08, mas a entidade do núcleo não pode depender de um invariante quebrável — a guarda é a defesa mínima no núcleo.
- **Encaminhamento:** causa raiz registrada como product-feedback (#164), correção fora do escopo da R08. Irmão do #162 (desvio #5).
- **Documento de referência atualizado:** `docs/reference/architecture.md` (§14.4) — 2026-12-07.

## 10. Refinamentos de UX fechados pelo PO no QA (botão de status, modal unificada, seção colapsável)

- **Planejado:** specs de UI abertas no desenho — RF-A33 especificava uma "coluna de status" com os três estados; RF-A34 especificava "ações com modal" sem layout definido; RF-A31 não definia a estrutura da seção de configuração.
- **Implementado (specs fechadas pelo PO no QA de 2026-12-07):**
  - **Botão de status na lista de inscritos** — rótulo = **prazo vigente** (individual ?? global); cores semânticas: **amarelo** = pendente/rascunho (default), **vermelho** = perdeu prazo, **verde** = enviado, **neutro** = apenas dispensada (`opportunity-registrations-table/script.js:1064-1112`).
  - **Modal unificada** de ações do gestor — prazo global da fase em destaque no topo, prazo individual com definir/remover, e a dispensa no rodapé entre "Fechar" e "Salvar prazo" (`execution-term-actions/template.php`).
  - **Seção de configuração colapsável** — componente `mc-accordion`, fechada por padrão, mesmo padrão dos "Selos certificadores" (`execution-term-config/template.php`).
- **Motivo (palavras do PO no QA):** o status sozinho não informa ação — o gestor precisa ver a data limite vigente para decidir a prorrogação; e prazo individual/dispensa são uma única decisão de gestão, então vivem numa modal só.
- **Justificativa do registro como desvio único:** os três itens são refinamentos de apresentação (não mudam arquitetura, metadados nem permissões), mas são **materiais** porque o rótulo do botão substitui a "coluna de status" especificada no RF-A33 e a modal unificada muda o fluxo de RF-A34 — o PRD e a J10 precisam refletir a UI real.
- **Documento de referência atualizado:** `docs/reference/prd.md` (RF-A31, RF-A33, RF-A34) e `docs/reference/jornadas.md` (J10) — 2026-12-07.
