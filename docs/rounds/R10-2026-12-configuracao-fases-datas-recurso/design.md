# Design técnico — R10: configuração de fases — bloco de datas e recurso por checkbox

> **Registro da rodada (record) — artefato da issue #174.** Épico #167, rodada R10, variante Condensed. Base: develop `3a6f783e74`. Fontes: avaliação de viabilidade (comentário de 2026-12-10 em #169), mini-briefing (com o adendo de 2026-12-10) e escopo desta rodada, RF-A37 do PRD vivo (`docs/reference/prd.md`) e o código citado abaixo (âncoras `arquivo:linha` verificadas por leitura; nada foi executado em tela). Escopo: objetivos 1 (bloco de datas no topo) e 2 (recurso por checkbox) — critérios CA-22, CA-23, CA-24, CA-25 e CA-27; o objetivo 3 (accordions em todas as seções internas) foi cortado em 2026-12-10 e segue como entrega própria (#172). Tarefas consumidoras: T1, T2 e T3 (seção 6), a criar na leva da Etapa 3.

**Legendas:** **V** = verificado por leitura; **I** = inferido (nada executado em tela). Abreviações: `OPC/` = `src/modules/Opportunities/components/`; `OAPC/` = `src/modules/OpportunityAppealPhase/components/opportunity-appeal-phase-config/`; `CC/` = `src/modules/Components/components/`.

---

## 0. Decisões de contorno (valem para todas as seções)

| # | Decisão | Justificativa |
|---|---|---|
| D1 | **Escopo:** objetivos 1 e 2; o objetivo 3 (accordions em todas as seções internas) está fora desta rodada | Decisão da pessoa autora em 2026-12-10, após a avaliação de viabilidade (#169) |
| D2 | **Fluxo contínuo:** a criação do recurso fica oculta na avaliação e também na publicação final; o corpo do recurso permanece quando já houver recurso | O servidor recusa a criação em fluxo contínuo (`src/modules/OpportunityAppealPhase/Module.php:168-170`); premissa E reescrita |
| D3 | **Bloco de datas:** accordion aberto por padrão e recolhível; nenhuma outra seção nova vira accordion | Premissa A (reduzida) do briefing: as datas são o primeiro conteúdo ao abrir a fase |
| D4 | **Só organização da tela, só no tema BaseV2:** sem mudança de regra de negócio, de schema ou de API; a aba "Inscrições e Resultados" não muda | Restrições da demanda e do escopo |
| D5 | **Uma única fonte de verdade para o estado do recurso:** a referência canônica na fase; o dono da lógica fica montado fora de accordion; componentes de exibição só leem e emitem a intenção | Seção 2.1; evita estado duplicado entre o topo e o corpo da fase |
| D6 | **Sem build de tema:** estilo em `style.css` local nos componentes novos | Seção 2.6; evita o build pnpm do tema e o rebuild da imagem |
| D7 | **Sem ADR:** o desenho combina mecanismos já decididos; a convenção nova vai para `docs/reference/arquitetura/conventions/` | Seções 3 e 7 |

---

## 1. Encaixe na arquitetura atual

- **Onde entra (V):** `Opportunities/views/opportunity/edit.php:45` monta `opportunity-phases-config`; cada fase aberta renderiza um dos três componentes de fase (`OPC/opportunity-phases-config/template.php:61-73`), e o conteúdo só existe com `v-if="step.active"` (`CC/mc-stepper-vertical/template.php:29`). O bloco de datas entra como **primeiro filho** de cada um desses três templates; o stepper não muda.
- **Padrão (V):** componente = diretório com `template.php` + `script.js`, registrado por `app.component` com `template: $TEMPLATES['<nome>']` (`OAPC/script.js:1-2`). As dependências vêm de `$this->import` no topo do template, que renderiza o template no servidor e enfileira cada script depois das suas dependências (`src/modules/Components/Module.php:206-243,261`). Sem import/export nem SFC, componente novo **não exige build**, e a ordem de carregamento é garantida pelo `import`.
- **O que o desenho cria:** dois componentes pequenos nesse molde (Options API, props `Entity`, `emits` declarados, i18n por `i::__()` no template), reusando `mc-accordion`, `mc-confirm-button`, `entity-field` e `opportunity-phase-publish-date-config` sem alterá-los. O pai chama o filho por `$refs` de template, padrão consolidado: cerca de 40 componentes usam `$refs` de template em `script.js` (V: busca em `src/modules`).
- **Estado sem store nem global novo:** o canal entre topo e corpo é a referência `appealPhase` que o servidor já põe no objeto da fase e que o stepper já lê (`OPC/opportunity-phases-config/script.js:111-121`).

## 2. Decisões de desenho

### 2.1 Dono do estado do recurso (opção A, refinada)

- **Decisão:** o dono continua sendo `opportunity-appeal-phase-config` (corpo, montado fora de accordion). A fonte de verdade compartilhada é a **referência canônica na fase**: `alvo = phase.__objectType === 'evaluationmethodconfiguration' ? phase.opportunity : phase` → `alvo.appealPhase`. A checkbox e as datas ficam num componente novo só de exibição, `opportunity-appeal-phase-dates`, que **lê** a referência e emite `create`/`remove`; o template de fase repassa ao dono por `ref`.
- **Justificativa:** é a de menor custo das três opções e a única em que a lógica não duplica nem muda de casa. B (dois donos) pediria um helper compartilhado: não há precedente de global definido em `script.js` de componente (V: grep) e o caminho da casa para JS compartilhado é asset de módulo (`src/modules/Opportunities/Module.php:748`), mais cerimônia do que a rodada pede. D (envoltório com slot com escopo) reestrutura os três templates de fase.
- **Evidência (V):** a mesma regra de alvo já decide para onde o POST vai (`OAPC/script.js:72-74`); o servidor popula essas referências (`src/modules/OpportunityPhases/Module.php:1026,1052-1054`); o stepper lê as mesmas (`OPC/opportunity-phases-config/script.js:113,117`).
- **Recolhimento do bloco:** o conteúdo do accordion desmonta (`CC/mc-accordion/template.php:35`), mas nada se perde. A entidade vive na referência da fase e no `entity` local do dono, que segue montado; `busy` vive no template de fase; o autosave pendente mora na Entity, não no campo (`src/modules/Entities/components/entity-field/script.js:509-510`). Ao reexpandir, o componente de datas remonta e relê a referência (I: mesma reatividade que o mini-card já usa).
- **O que muda:**
  - `OAPC/script.js`: método privado `setAppealPhaseRef(valor)`, que grava em `alvo.appealPhase` e, na fase de avaliação, também em `phase.appealPhase` (espelho que o servidor também envia, `OpportunityPhases/Module.php:1052`). É chamado em `createAppealPhase` (no lugar de `:83`), em `initializeAppealPhase` (no lugar de `:137-142`) e em `deleteAppealPhase` após sucesso. `entity` segue em `data`; nomes e assinaturas dos três métodos não mudam.
  - `opportunity-appeal-phase-dates/script.js`: `props: phase (Entity), phases (Array), busy (Boolean)`; `emits: ['create','remove']`; `computed: appealPhase` (`phase.appealPhase ?? phase.opportunity.appealPhase`, só quando `instanceof Entity`), `canCreate`, `firstPhase` e os limites de data (2.4). Sem estado próprio.
  - Template de fase (avaliação e publicação final): `<opportunity-appeal-phase-dates … @create="createAppeal" @remove="removeAppeal"/>` no bloco e `<opportunity-appeal-phase-config ref="appealConfig" …/>` no corpo. O `script.js` de cada fase ganha `appealBusy` e os dois métodos: `busy = true → await $refs.appealConfig.createAppealPhase() | .deleteAppealPhase() → busy = false` (as promessas só resolvem depois do then/catch: `OAPC/script.js:78-91,150-160`).

### 2.2 `opportunity-appeal-phase-config`: manter, sem prop nova

- **Decisão:** **manter** o componente, sem divisão e sem prop nova. As mudanças ficam nos caminhos que só a aba de configuração alcança, mais o helper de referência (2.1), que é tab-agnóstico mas neutro na aba "Inscrições e Resultados".
- **Justificativa (V):** criar e excluir já são exclusivos da config (`v-if="… tab === 'config'"` em `OAPC/template.php:28,38`). Na aba registrations o `mounted` continua normalizando a entidade e gravando nas mesmas duas referências que grava hoje (`OAPC/script.js:137-142`), só que pelo helper. Prop opcional ou divisão criariam dois contratos para o mesmo componente.
- **Texto de confirmação da exclusão:** vira um **partial** único (`$this->part`), com o markup e os msgids atuais de `OAPC/template.php:40-50`, usado no botão "Excluir recurso" (premissa D) e na confirmação da checkbox. Duplicar o bloco seria manter dois alertas de exclusão permanente sincronizados.
- **Aba "Inscrições e Resultados" intocada (V):** o uso é `OPC/opportunity-phase-list-evaluation/template.php:72` com `tab="registrations"`. Ali nunca houve botão adicionar, exclusão nem campos de data (`OAPC/template.php:28,38,85,131`); os títulos com resumo de datas (`:72-81`, `:117-126`) e os conteúdos `registrations` (`:101-103`, `:174-176`) não são tocados.
- **O que muda:** em `template.php`, sai o bloco "Adicionar recurso" (`:28-36`); o `h3` "Etapa de recurso" passa a `v-if="tab === 'config' && entity"` (`:27`); saem os quatro campos de data de `:88-91` e `:134-137` (ficam o título "Configuração da fase" e o botão "Configurar formulário"); a confirmação passa a incluir o partial. Em `script.js`, só o helper e as três chamadas.

### 2.3 Composição do bloco de datas por fase

- **Decisão:** o bloco é um componente-envoltório novo, `opportunity-phase-dates-block`: accordion com `open` e `withText`, título **"Datas"** (validado com o Produto em 2026-12-10) e slot default dentro de `grid-12`. Os campos de datas da fase **não migram de dono**: continuam no template de fase, dentro do slot. Os limites de data de cada fase (`OPC/opportunity-phase-config-data-collection/script.js:39-90`, `OPC/opportunity-phase-config-evaluation/script.js:49-97`) e os hooks ficam onde estão.
- **Evidência (V):** `mc-accordion` já tem `open` e `withText` e só lê `open` na criação (`CC/mc-accordion/script.js:7-18,23`). O título é embrulhado em `h3` pelo `mc-title` (`CC/mc-accordion/template.php:17`), por isso o texto vai em `<span>`, como em `OPC/opportunity-phase-config-evaluation/template.php:94-96`.
- **O que muda (pseudo-esquema):**

```
coleta — OPC/opportunity-phase-config-data-collection/template.php
<opportunity-phase-dates-block>                      ← entra no topo; o hook :before (:22) fica fora
  hook :begin (:24)
  name se !isFirstPhase (:25) · registrationFrom (:26) · registrationTo (:27)
  hidePhaseDates (:28) · includesWorkPlan (:33) · habilitar data final (:35-46)
  hook :end (:48)
  <opportunity-phase-publish-date-config v-if="próxima fase não é avaliação" :props atuais (:112)/>
</opportunity-phase-dates-block>                    → as linhas :106-113 saem de baixo
avaliação — OPC/opportunity-phase-config-evaluation/template.php
<opportunity-phase-dates-block>
  name "Título" (:36) · evaluationFrom/evaluationTo (:37-38) · allow_proponent_response em prestação (:39)
  <opportunity-phase-publish-date-config :phase="phase.opportunity" :props atuais (:117)/>   → :117 sai
  <opportunity-appeal-phase-dates …/>                → novo (2.1)
</opportunity-phase-dates-block>
publicação final — OPC/opportunity-phase-config-results/template.php
<opportunity-phase-dates-block>
  <opportunity-phase-publish-date-config :props atuais (:19)/>
  <opportunity-appeal-phase-dates …/>
</opportunity-phase-dates-block>
status (:17) desce para logo abaixo do bloco · corpo do recurso (:20) · selos (:22) · hook bottom (:25)
```

- **Ordem e condições:** as três fases mantêm as condições atuais. Na coleta, a publicação só aparece quando a próxima fase não é de avaliação (`OPC/opportunity-phase-config-data-collection/template.php:110`), com o título oculto em fluxo contínuo (`:112`). Em fluxo contínuo sem data final, a fase final segue mostrando só os dois checkboxes de publicação (`OPC/opportunity-phase-publish-date-config/template.php:31,96-103`). *(Ajuste de 2026-12-11: com o recorte desta seção, nesse cenário o bloco não traz mais a parte de publicação; as opções de detalhes ficam na seção "Publicação de Resultados", abaixo.)* Na avaliação e na fase final, a data de publicação entra no bloco sob o subtítulo "Data de publicação" *(ajuste de 2026-12-11; a versão original previa o `h3` "Publicação de Resultados" como subtítulo)*.
- **Título da fase e `allow_proponent_response`:** ficam no bloco, na ordem de hoje. Já são o começo da mesma seção de datas (`OPC/opportunity-phase-config-data-collection/template.php:25`, `OPC/opportunity-phase-config-evaluation/template.php:36,39`); tirá-los mudaria o que os hooks `opportunity-data-collection-config:begin/end` embrulham (`:24,48`) e a posição de conteúdo injetado por plugins. O Produto confirmou em 2026-12-10 que o título fica dentro do bloco, na ordem de hoje. *(Ajuste de 2026-12-14: o título passa para logo acima do bloco, a pedido da pessoa autora; `allow_proponent_response` continua dentro.)*
- **Hooks:** na coleta, `:begin`/`:end` continuam dentro do conteúdo do bloco; `:73`, `:84`, `bottom` (`:91`) e os do formulário (`:94-102`) não mudam. Na avaliação, a seção de datas não tem hook (`:33-42`) e os demais (`evaluation-step-header`, `{método}-config`, `seal-validators-config`, `bottom` em `:131`) ficam onde estão. Na publicação final, `bottom` (`OPC/opportunity-phase-config-results/template.php:25`) continua o último elemento, então o termo de execução segue abaixo (premissa C; `src/modules/ExecutionTerm/Module.php:176-180`).
- **Ajuste de 2026-12-11 (esclarecimento da pessoa autora, após o teste final):** do componente de publicação, sobem para o bloco somente a data/hora e "Publicar automaticamente" (com seus avisos), sob o subtítulo "Data de publicação"; os botões Publicar/Despublicar e as opções de detalhes ficam na seção "Publicação de Resultados", abaixo, como antes. Para isso, `opportunity-phase-publish-date-config` ganha duas props opcionais (`showOnlyDates` e `hideDates`; sem elas o comportamento é o atual) e passa a ser usado em duas partes na avaliação e na publicação final; na coleta, só a parte de datas — e a instância de baixo aparece apenas quando a fase já tem resultado publicado (botão Despublicar, como antes).
- **Ajuste de 2026-12-14 (segundo esclarecimento da pessoa autora, após o teste final):** o campo de título da fase (avaliação) e o nome das fases de coleta que não são a primeira ficam logo acima do bloco, fora dele — na coleta, isso tira o campo da região dos hooks `opportunity-data-collection-config:begin/end`. No modo `showOnlyDates`, o componente de publicação passa a renderizar itens de grade sem invólucro (fragmento): o campo de data/hora da publicação entra na mesma linha das datas da fase (`col-4`), com o rótulo que já tem; "Publicar automaticamente" e os avisos ficam na linha seguinte; saem o subtítulo "Data de publicação" e o texto "A publicação do resultado é opcional.". Os campos de data da fase usam os rótulos "Data e hora de início" e "Data e hora do término", e `col-4` quando a data de publicação está na linha (`col-6` caso contrário). A estrutura sem as props novas e o modo `hideDates` não mudam. *(Revisão de código, 2026-12-14: o alinhamento de "Publicar automaticamente" com os campos de data vem de um `style.css` local do componente de publicação — a regra do tema dependia do invólucro que o fragmento não renderiza; e a linha com os três campos fecha em 12 colunas também quando a fase única está em fluxo contínuo com data final.)* *(Ajuste de 2026-12-14, segunda ocorrência: rótulos sem "hora" — fases: "Data de início" e "Data do término"; recurso: "Data de início" e "Data de término"; publicação: "Data de publicação dos resultados" —; o título do bloco vira "Datas da fase", no tamanho dos títulos das outras seções; e o botão "Excluir recurso" sai do corpo — a exclusão fica só na checkbox, com a mesma confirmação. Premissa D revista.)*

### 2.4 Condições em fluxo contínuo

- **Decisão:** três condições, cada uma no único lugar onde importa.
  1. **Checkbox (oferta de criação):** só quando não há recurso e `!firstPhase?.isContinuousFlow`. É a condição que hoje oculta o recurso na avaliação (`OPC/opportunity-phase-config-evaluation/template.php:126`), valendo agora também para a fase final (premissa E reescrita).
  2. **Corpo do recurso:** sem condição de fluxo contínuo (sai o `v-if` de `:126`). O corpo só renderiza quando há `entity` (`OAPC/template.php:37`), então um recurso já existente continua exibido nas duas fases.
  3. **Campos de data do recurso:** mantêm a condição que têm hoje. "Início" sempre (`OAPC/template.php:89,135`); "Término" só com `!firstPhase?.isContinuousFlow` (`:90,136`).
- **Justificativa:** a condição 1 alinha a tela ao servidor, que recusa a criação em fluxo contínuo (`src/modules/OpportunityAppealPhase/Module.php:168-170`). A 3 é "mover sem mudar comportamento": a divergência entre o resumo (`:77,122`, que usa `!isContinuousFlow || hasEndDate`) e o campo é da issue #173, e com os quatro campos reunidos no componente de datas ela passa a ter um só lugar a corrigir. `:autosave="3000"` e os limites `fromDateMin/Max` e `toDateMin/Max` (`OAPC/script.js:50-64`) são trasladados sem alteração; só esses campos os usam (V: `:89-90,135-136`).
- **Proteção (pequena melhoria):** checkbox marcado nasce `disabled` quando `!appealPhase.currentUserPermissions.remove`. Hoje essa proteção é só uma classe CSS no botão (`OAPC/template.php:52`).

### 2.5 Limpeza das referências após a exclusão

- **Decisão:** `deleteAppealPhase` chama `setAppealPhaseRef(undefined)` só depois do `destroy()` bem-sucedido. Em erro, a referência fica como está (a entidade local já é restaurada, `OAPC/script.js:155-158`). *(Ajuste de 2026-12-11, vindo da revisão de código da #176: `undefined` em vez de `null`, para não enviar `appealPhase: null` no próximo salvamento da fase — desvio 1 de `deviations.md`.)*
- **Justificativa (V):** `destroy()` só faz DELETE e `removeFromLists()` (`src/modules/Components/assets/js/components-base/Entity.js:710-722`); nada limpa `phase.appealPhase` nem `phase.opportunity.appealPhase`. Com a checkbox derivando dessa referência, a limpeza deixa de ser opcional.
- **Efeito (I):** o mini-card (`OPC/opportunity-phases-config/template.php:86`) e a classe de coluna (`OPC/opportunity-phase-publish-date-config/template.php:32`) leem a mesma referência e passam a reagir na hora. Nenhum template do stepper muda, então cabe no "ajuste mínimo de sincronização". Some também a reexibição do recurso excluído ao reabrir a fase (`OAPC/script.js:95-105`). Na criação, hoje `:83` grava só em `phase.appealPhase`, que o stepper não lê na fase de avaliação (ele lê `item.opportunity.appealPhase`, `OPC/opportunity-phases-config/script.js:113`); com o helper, o mini-card passa a aparecer logo após criar.
- **O que muda:** uma linha em `deleteAppealPhase`, mais o helper de 2.1.

### 2.6 Estilo

- **Decisão:** `style.css` local nos dois componentes novos; nenhum SCSS do tema.
- **Justificativa (V):** o `style.css` local é enfileirado automaticamente (`src/modules/Components/Module.php:270-276`) e tem precedente direto em componentes vizinhos: `ExecutionTerm/components/execution-term-config/style.css`, `OpportunityPhases/components/seal-validator-config/style.css` e `OpportunityAppealPhase/components/panel--appeal-correction-assignments/style.css`. Assim evita o build pnpm do tema e o rebuild da imagem (`AGENTS.md`) e a base do `mc-accordion` fica intocada.
- **Grade dentro do accordion:** o bloco envolve o slot em `grid-12`, para que os `col-*` dos campos sejam itens de grade. A raiz leva `width: 100%`, porque fora de grade `[class*="col-"]` flutua (pegadinha documentada em `execution-term-config/style.css:11-18`). As seções de datas perdem as classes de borda, que dobrariam com a hairline do accordion: `opportunity-data-collection__section` (`src/themes/BaseV2/assets-src/sass/2.components/_opportunity-phase-config-data-collection.scss:4-9`) e `evaluation-step__section` (`…/_mc-stepper-vertical.scss:192-217`). Nenhuma outra regra desses partials depende delas (V). Header e conteúdo ficam em largura total, com sobrescrita com escopo no `style.css` do bloco, espelhando os accordions vizinhos (Selos certificadores, Termo de execução). *(Ajuste de 2026-12-11, vindo da revisão de código da #177: a premissa "limitados a `size(870)`, igual aos vizinhos" não conferia — os quatro accordions vizinhos sobrescrevem a base (`_seals-certifier.scss:107-126`, `execution-term-config/style.css:25-57`, `_mc-stepper-vertical.scss:317-360`, `_opportunity-appeal-phase-config.scss:13-25`); sem sobrescrita, o bloco ficaria com 870px e o rótulo Expandir/Diminuir numa coluna de 30px — desvio 2 de `deviations.md`.)*

## 3. Consequências

**Criar**

1. `src/modules/Opportunities/components/opportunity-phase-dates-block/`: `template.php` (raiz `col-12` com `mc-accordion :open="true" :withText="true"`, `<span>` no `#title`, `grid-12` com `<slot/>` no `#content`), `script.js` sem props, `style.css` e `README.md`.
2. `src/modules/OpportunityAppealPhase/components/opportunity-appeal-phase-dates/`: `template.php`, `script.js`, `style.css` e `README.md`. Fica com a checkbox, a confirmação e os quatro campos de data. O rótulo reaproveita o msgid "Adicionar recurso" (`OAPC/template.php:30`).
3. `src/modules/OpportunityAppealPhase/layouts/parts/appeal-phase-config/delete-confirm-message.php`: a mensagem de confirmação, usada em dois lugares.

**Alterar**

4. `OPC/opportunity-phase-config-data-collection/template.php`: bloco no topo; a publicação entra no bloco e as linhas `:106-113` saem de baixo; a seção de datas perde a classe de borda. *(Ajuste de 2026-12-11: somente a parte de datas entra no bloco; a instância de baixo permanece quando a fase já tem resultado publicado — botão Despublicar, como antes.)*
5. `OPC/opportunity-phase-config-evaluation/template.php` e `script.js`: bloco no topo; `:117` removido; `:126` sem `v-if` e com `ref`; cola `appealBusy`/`createAppeal`/`removeAppeal`.
6. `OPC/opportunity-phase-config-results/template.php` e `script.js`: bloco no topo; o status (`:17`) desce; a mesma cola no script.
7. `OAPC/template.php`: remove "Adicionar recurso" (`:28-36`); `h3` condicionado a `entity` (`:27`); remove os campos de data (`:88-91`, `:134-137`); exclusão passa a usar o partial.
8. `OAPC/script.js`: helper `setAppealPhaseRef` e as três chamadas (2.1, 2.5).
9. `OAPC/README.md`: não existe hoje (V); nasce documentando props, a referência canônica e os dois usos por `tab`.
10. `CHANGELOG.md`: no release, pela regra do `AGENTS.md`.

**Não mudam:** stepper (`opportunity-phases-config`), `mc-accordion`, `opportunity-phase-publish-date-config`, módulo `ExecutionTerm`, backend e a aba "Inscrições e Resultados". *(Ajuste de 2026-12-11: `opportunity-phase-publish-date-config` passa a receber duas props opcionais — ver §2.3.)*

**ADR: não.** O desenho só combina mecanismos já decididos (componentes servidos crus e pipeline de assets, ADR 0013 e 0014; `style.css` locais e accordions já em uso) e é reversível. A única convenção nova, a referência canônica do recurso por tipo de fase, merece uma nota em `docs/reference/arquitetura/conventions/`, não um ADR.

**Não verificado:** a resolução de `$this->part` para um diretório `layouts/parts` **novo** no módulo `OpportunityAppealPhase` (hoje o módulo não tem `layouts/`; o facilitator conferiu) — verificar na implementação; alternativa: criar o partial em `src/modules/Opportunities/layouts/parts/`, que já existe no módulo `Opportunities` (conferido: o diretório abriga `opportunity-tab-results.php`, usado em `Opportunities/views/opportunity/single.php:418`; a resolução continua inferida, por analogia a `OPC/opportunity-phase-config-evaluation/template.php:63`). Também não foram verificados a reatividade da escrita na referência e todo comportamento em tela.

## 4. Análise de impacto e regressão

- **Aba "Inscrições e Resultados" (V):** o caminho é `Opportunities/views/opportunity/edit.php:48` → `OPC/opportunity-subscribe-results/template.php:71` → `OPC/opportunity-phase-list-evaluation/template.php:72`, com `tab="registrations"`. Nada do que o desenho tira ou altera no dono era renderizado ali: botão e exclusão já eram `tab === 'config'` (`OAPC/template.php:28,38`) e os campos de data estavam em `#content v-if="tab === 'config'"` (`:85,131`). Títulos com resumo e conteúdos de lista (`:72-81`, `:117-126`, `:101-103`, `:174-176`) não são tocados.
- **Efeito do helper (V + I):** as duas abas leem o mesmo array `$MAPAS.opportunityPhases` (`OPC/opportunity-phases-config/script.js:24-25`, `OPC/opportunity-subscribe-results/script.js:20-21`), já convertido em instâncias do SDK (`src/modules/Opportunities/assets/js/OpportunitiesAPI.js:102-112`). Na aba registrations o `mounted` grava as mesmas duas referências que grava hoje (`OAPC/script.js:137-142`), só que pelo helper. Resultado (I): criar ou excluir na config reflete no mini-card da outra aba ao alternar, sem recarregar, porque a aba inativa desmonta (`CC/mc-tab/template.php:7`, `script.js:3-6`).
- **Mini-cards do stepper:** template e script ficam como estão (`OPC/opportunity-phases-config/template.php:86-116`, `script.js:111-121`) e passam a reagir a criar e excluir (§2.5).
- **Hooks de extensão:** só `opportunity-data-collection-config:begin/end` (`OPC/opportunity-phase-config-data-collection/template.php:24,48`) muda de contexto: passa a ficar dentro do conteúdo do bloco, oculto quando recolhido. Não tem uso no repo (V). Os demais não mudam de posição: `:before` (`:22`), `:73`, `:84`, `bottom` (`:91`), `evaluation-step-header`, `{método}-config`, `seal-validators-config`, `bottom` da avaliação (`OPC/opportunity-phase-config-evaluation/template.php:131`) e da fase final (`OPC/opportunity-phase-config-results/template.php:25`).
- **Componentes compartilhados:** `opportunity-phase-publish-date-config` passa a ser usado em duas partes — datas dentro do bloco, ações abaixo — por meio de duas props opcionais *(ajuste de 2026-12-11; a versão original previa o componente inteiro dentro do bloco)* — em largura total, com a sobrescrita com escopo da seção 2.6 *(ajuste de 2026-12-11; a versão original previa `max-width: size(870)`, `src/themes/BaseV2/assets-src/sass/2.components/_mc-accordion.scss:29`)*; conferir as colunas `col-4/col-6` (`OPC/opportunity-phase-publish-date-config/template.php:32,34,59,76`). `mc-accordion` fica intocado, e o uso da prop `open` é o primeiro do repo (V: grep de `<mc-accordion`). `entity-field` fica intocado; cada recolher/expandir do bloco remonta os campos e soma listeners `entitySave` que nunca são removidos (`src/modules/Entities/components/entity-field/script.js:240`).

**Riscos — atualização da seção 8 de #169**

| # | Risco de #169 | Neste desenho | Mitigação |
|---|---|---|---|
| 1 | Dono do estado dentro de accordion recolhível | Sai: o dono fica fora do accordion e o componente de datas não tem estado | Passo R3 do QA |
| 2 | Recurso excluído reexibido, referências mortas | Continua; é tratado pela tarefa 1 | Passos R2 e R4 |
| 3 | Listener `entitySave` vazado | Continua (já existe), com gatilho novo e raro: recolher/expandir o bloco | Issue à parte; fora do escopo |
| 4 | Estado perdido ao recolher (cota, comissões) | Sai com o corte do objetivo 3 | — |
| 5 | Cabeçalho duplicado, accordion aninhado | Sai com o corte do objetivo 3 | Título do bloco em `<span>` |
| 6 | Erro de validação invisível | Reduz: só o bloco de datas recolhe | Passo R3; se ocorrer, volta ao Produto |
| 7 | Regressão na aba "Inscrições e Resultados" | Continua, como risco de implementação | Gates já existentes por `tab` + passo R1 |
| 8 | Hooks de extensão deslocados | Reduz a `begin/end` da coleta | Sem uso no repo; registrar em `deviations.md` se alguma instância usar |
| 9 | (novo) `$refs` sem dono montado | Evitado: o dono passa a montar sempre nas duas fases | Passo R2 |
| 10 | (novo) Bloco mais estreito que o cartão | — | Passo R5, em tela larga e estreita |

## 5. Roteiro de QA manual

**Pré-condições:** `cd dev && ./start.sh [-b]` (web em `:80`, Postgres em `:5432`, Mailhog em `:8025`: `AGENTS.md`, `dev/docker-compose.yml:9-10,73-74,95-96`). Não roda build pnpm: a mudança é só template, `script.js` e `style.css` de componente. Acesso como administrador (usuário semeado no dump do dev, `dev/db/dump.sql:2517`; senha não verificada), com o console do navegador aberto.

**Massa de dados** (criada pela UI):
- **A:** coleta → avaliação → publicação final, sem recurso.
- **B** e **C:** A com recurso criado na fase de avaliação (B) e na publicação final (C).
- **D:** fluxo contínuo com data final e três fases. **E:** fluxo contínuo sem data final, só coleta → publicação final. O fluxo é escolhido na criação da oportunidade (`src/modules/Entities/components/create-opportunity/template.php:32`).
- **F:** A com uma fase de prestação de informações (`OPC/opportunity-create-reporting-phase/template.php:14`).
- **G:** só coleta → publicação final. **H:** recurso com resultados publicados (`remove` negado, `src/core/Entities/Opportunity.php:2099-2101`).
- Recurso já existente em fluxo contínuo não é alcançável pela UI (I: o fluxo nasce na criação e o servidor recusa a criação); validar por revisão de código.

| Passo | Resultado esperado | Critério |
|---|---|---|
| A: abrir coleta, avaliação e publicação final | O primeiro conteúdo é o bloco "Datas", aberto (o campo de título da fase, quando existe, fica logo acima); o campo de data/hora da publicação está na mesma linha de "Data e hora de início" e "Data e hora do término", com "Publicar automaticamente" abaixo; a seção "Publicação de Resultados" abaixo mantém botões e opções de detalhes, sem a data *(ajustes de 2026-12-11 e 2026-12-14)* | CA-22 |
| A, coleta seguida de avaliação | Sem publicação na coleta, com publicação na avaliação | CA-22 |
| Coleta seguida de publicação final, com resultado já publicado | No bloco, nada da publicação (a data não se aplica); abaixo, "Publicação de Resultados" com o botão Despublicar, como antes *(ajuste de 2026-12-11)* | CA-22 |
| Em cada fase: Diminuir e Expandir o bloco | Recolhe e reabre sem perder valores; a fase inteira mantém o próprio Expandir/Diminuir | CA-22 |
| A, sem recurso | Nenhuma data de recurso no bloco | CA-23 |
| A: marcar a checkbox na avaliação | Cria o recurso, com mensagem de sucesso; as datas de "Recurso" e "Resposta do recurso" aparecem no bloco | CA-23, CA-24 |
| A: desmarcar e cancelar; depois desmarcar e confirmar | Cancelar não muda nada; confirmar mostra o aviso de exclusão permanente, exclui e tira as datas do bloco | CA-24 |
| C: repetir na publicação final | Mesmo resultado | CA-23, CA-24 |
| B e C: corpo do recurso abaixo | "Etapa de recurso", "Excluir recurso" e os dois accordions com resumo de datas; sem campos de data dentro deles | CA-25 |
| D: avaliação e publicação final | Sem checkbox de recurso | CA-27 |
| E: publicação final | Bloco sem a parte de publicação (a data não se aplica em fluxo contínuo sem data final); as opções de detalhes seguem na seção "Publicação de Resultados" abaixo *(ajuste de 2026-12-11; a versão original previa "só os checkboxes de publicação" no bloco)* | CA-27 |
| F: avaliação da prestação | Bloco com Título, datas e a resposta do proponente | CA-22 |
| R1: aba "Inscrições e Resultados" de B | Igual a hoje: recurso sem título nem botões, resumo de datas, lista de avaliações | Regressão |
| R2: criar e depois excluir o recurso, recolhendo a fase a cada vez | O mini-card "Recurso" aparece e some sem recarregar | Regressão |
| R3: editar uma data do recurso e recolher o bloco em seguida | Valor salvo após uns 3 s, conferido depois de recarregar | Regressão |
| R4: excluir, recolher e reexpandir a fase; depois H | O corpo do recurso não volta e a checkbox está desmarcada; em H a checkbox marcada está desabilitada | Regressão |
| R5: G; console em todos os passos | Nenhuma seção quebrada; nenhum erro ao alternar abas | Regressão |

## 6. Decomposição em tarefas de implementação

**Teste de acoplamento:** tirar o botão "Adicionar recurso", subir a checkbox e tirar os campos de data dos accordions só fazem sentido juntos (sem isso falta como criar, ou sobra data duplicada), então é uma tarefa. O bloco da coleta não depende do recurso, e a sincronização da referência entrega valor sozinha e é pré-requisito da checkbox: cada uma é uma tarefa.

**T1 — Configuração de fases: datas e recurso — sincronização da referência da fase de recurso**
- **CA (PRD):** CA-24, "a checkbox cria e remove o recurso reutilizando os fluxos atuais, com confirmação na remoção". Aqui entra a parte de criar e remover deixando a referência da fase consistente: o mini-card aparece ao criar e some ao excluir, sem recarregar.
- **Fora de escopo:** template, aba "Inscrições e Resultados", componentes novos.
- **Arquivos:** `OAPC/script.js`.
- **Dependência:** nenhuma. **Estimativa:** 0,25–0,5 dia assistido.

**T2 — Configuração de fases: datas e recurso — bloco de datas na fase de coleta**
- **CA (PRD):** CA-22, "em coleta, avaliação e publicação final, ao abrir a fase, as datas — da fase, de publicação e do recurso, se ativo — são o primeiro conteúdo". Fecha aqui só para a coleta; avaliação e publicação final ficam com a T3.
- **Fora de escopo:** as outras fases e o recurso.
- **Arquivos:** novo `OPC/opportunity-phase-dates-block/`; `OPC/opportunity-phase-config-data-collection/template.php`.
- **Dependência:** nenhuma (paralela à T1). **Estimativa:** 0,25–0,5 dia assistido.

**T3 — Configuração de fases: datas e recurso — bloco na avaliação e na publicação final e recurso por checkbox**
- **CA (PRD):** CA-22 (avaliação e publicação final); CA-23, "as datas do recurso só aparecem no topo com o recurso ativo"; CA-24, "a checkbox cria e remove o recurso reutilizando os fluxos atuais, com confirmação na remoção"; CA-25, "o corpo do recurso permanece abaixo, sem datas duplicadas"; CA-27, "em fluxo contínuo, a criação do recurso fica oculta na avaliação e também na publicação final".
- **Fora de escopo:** `OAPC/script.js` (T1), bloco da coleta (T2), objetivo 3, issue #173.
- **Arquivos:** novos `src/modules/OpportunityAppealPhase/components/opportunity-appeal-phase-dates/` e `src/modules/OpportunityAppealPhase/layouts/parts/appeal-phase-config/delete-confirm-message.php`; `OPC/opportunity-phase-config-evaluation/` (`template.php`, `script.js`); `OPC/opportunity-phase-config-results/` (`template.php`, `script.js`); `OAPC/template.php`; `OAPC/README.md`.
- **Dependência:** T1 (sem a limpeza, a checkbox fica marcada após excluir) e T2 (fornece o envoltório). **Estimativa:** 1–1,5 dia assistido.

**Total:** 1,5–2,5 dias assistidos, igual à rodada. Nenhum arquivo é tocado por duas tarefas; a T3 só usa o componente que a T2 cria. A convenção e os documentos vivos do §7 entram na reconciliação, não em tarefa.

## 7. Documentos vivos

**Convenção (V sobre o formato):** os arquivos de `docs/reference/arquitetura/conventions/` têm 7 a 17 linhas, título `# Convenção NN — …`, um parágrafo de abertura e itens com termo em negrito, às vezes uma tabela (modelo: `04-classes-irmas-entidades.md`). Criar `docs/reference/arquitetura/conventions/09-referencia-da-fase-de-recurso-no-frontend.md` com o texto abaixo e acrescentá-lo aos itens de frontend do `INDEX.md` (itens 15 e 16 — componentes Vue e SDK JS, `docs/reference/arquitetura/INDEX.md:22-23`).

```markdown
# Convenção 09 — Referência canônica da fase de recurso (frontend)
A fase de recurso já criada é lida e escrita pela referência `appealPhase` no objeto da fase do stepper. O alvo depende do tipo da fase e é o mesmo do `POST createAppealPhase`.

| Item do stepper | Referência canônica | Enviada em | Lida por |
|---|---|---|---|
| fase de avaliação (`__objectType === 'evaluationmethodconfiguration'`) | `phase.opportunity.appealPhase` | `OpportunityPhases/Module.php:1053-1054` | `opportunity-phases-config/script.js:113` |
| publicação final (`isLastPhase`) | `phase.appealPhase` | `OpportunityPhases/Module.php:1026` | `opportunity-phases-config/script.js:117` |

**Regras:** quem cria, normaliza ou remove o recurso escreve na referência canônica (`setAppealPhaseRef` em `opportunity-appeal-phase-config/script.js`) e a limpa após excluir. A fase de avaliação também carrega `appealPhase` no próprio EMC (`OpportunityPhases/Module.php:1052`): é espelho legado, mantido em sincronia, nunca fonte de verdade. Componentes de exibição só leem a referência e emitem a intenção. A instância canônica é a que está na referência; quem precisa dela a adota, não recria.
```

**Evidências de RF-A37 a atualizar na reconciliação** (hoje "especificado"):
1. `docs/reference/prd.md:236`: trocar `(R10 — especificado, épico #167)` por `(R10 — implementado, épico #167)`, como em `prd.md:216-231`.
2. `docs/reference/prd.md:237`, frase **Evidência:** listar os artefatos reais — os dois componentes novos, o partial, as linhas alteradas nos três templates de fase e o helper em `OAPC/script.js` —, mais o número do PR e o round record `docs/rounds/R10-2026-12-configuracao-fases-datas-recurso/`.
3. `docs/reference/jornadas.md:85` (J8, passo 3): trocar "especificado" por implementado, com o PR, no padrão as-built de J10 (`jornadas.md:96-98`).
4. `docs/rounds/R10-2026-12-configuracao-fases-datas-recurso/deviations.md` (hoje sem desvios): registrar o que divergir do desenho, por exemplo o contexto dos hooks `begin/end`.
5. `CHANGELOG.md`, no release (`AGENTS.md`). `scope.md` e `mini-briefing.md` são imutáveis após o fechamento e não são editados.
