# Componente `<opportunity-appeal-phase-config>`

Corpo da fase de recurso (RF-A15), usado na configuração e na lista de fases da
oportunidade. É o **dono da lógica do recurso**: cria, exclui e normaliza a fase de
recurso e mantém a **referência canônica** que o restante da tela lê.

A checkbox "Adicionar recurso" e os campos de data do recurso **não ficam aqui**:
desde a RF-A37 eles vivem no `<opportunity-appeal-phase-dates>`, no bloco "Datas"
no topo da fase. Este componente só é chamado pelo template da fase, que repassa a
intenção vinda daquele bloco.

## Comportamento

- **`initializeAppealPhase()`** (`mounted`): lê a referência canônica da fase; se
  houver recurso, adota a instância que está na referência (ou cria uma a partir dos
  dados recebidos), completa os metadados de exibição pela API e grava a instância de
  volta na referência.
- **`createAppealPhase()`**: chama `POST(opportunity.createAppealPhase)` no alvo da
  fase (abaixo), guarda a entidade criada em `entity` e na referência canônica.
- **`deleteAppealPhase()`**: exclui a entidade e, só depois do sucesso, limpa a
  referência (`undefined`, para não enviar `appealPhase: null` no próximo
  salvamento da fase). Em erro, a entidade local é restaurada e a referência fica
  como está.
  A limpeza persistida é do servidor: a remoção definitiva da fase também apaga o metadado
  `appealPhase` da oportunidade que a referenciava (hook `entity(Opportunity).remove:before`
  em `Module.php`), sem deixar referência órfã após recarregar (#193).
- **Erros ao criar/excluir**: o usuário vê exatamente **um** aviso de erro legível — o da
  camada genérica de requisições (`Entity.js`) quando ele trata o status; caso contrário, o texto
  devolvido pelo servidor; na falta deste, um texto de fallback do dicionário do componente.
- **`setAppealPhaseRef(valor)`**: único ponto de escrita da referência; usado pelos
  três métodos acima.

As promessas de criar e excluir só resolvem depois do tratamento de sucesso/erro,
então o chamador pode ligar e desligar um estado de "ocupado" em torno delas.

## Referência canônica

`alvo = phase.__objectType === 'evaluationmethodconfiguration' ? phase.opportunity : phase`
→ **`alvo.appealPhase`**. É a mesma regra que decide para onde vai o POST de criação.

| Uso | Referência canônica | Também gravada |
|---|---|---|
| fase de avaliação (`phase.__objectType === 'evaluationmethodconfiguration'`) | `phase.opportunity.appealPhase` | `phase.appealPhase` — espelho legado que o servidor também envia, mantido em sincronia, nunca fonte de verdade |
| fase de publicação final (`phase.isLastPhase`) | `phase.appealPhase` | — |

Quem cria, normaliza ou remove o recurso escreve nessa referência. Componentes de
exibição (`opportunity-appeal-phase-dates`, mini-card do stepper) só a leem.

## Os dois usos, por `tab`

- **`tab="config"`** — templates `opportunity-phase-config-evaluation` e
  `opportunity-phase-config-results`, sempre montado e com `ref="appealConfig"`:
  - sem recurso: a raiz fica oculta (`v-show`), para não deixar uma linha vazia
    na fase; a oferta de criação é a checkbox do bloco "Datas";
  - com recurso: título "Etapa de recurso" e dois accordions — **"Recurso"**
    (botão "Configurar formulário") e **"Resposta do recurso"** (permissões de
    resposta, comissões, campos visíveis, status, publicação e autoaplicação).
    Os títulos dos accordions mantêm o resumo das datas do recurso. Não há mais
    botão "Excluir recurso" no corpo: a exclusão é pela checkbox do bloco "Datas
    da fase", com a mesma confirmação do partial
    `appeal-phase-config/delete-confirm-message`.
- **`tab="registrations"`** — template `opportunity-phase-list-evaluation`: os dois
  accordions trazem a lista de status e a lista de avaliações do recurso; sem
  título, sem botões e sem datas. A raiz segue sendo renderizada como antes, com
  ou sem recurso.

O conteúdo dos accordions é que depende de `tab`; os títulos deles aparecem em
qualquer caso em que há recurso.

## Propriedades

- *Entity **phase*** — a fase à qual o recurso está vinculado: a configuração de
  método avaliativo na fase de avaliação, a oportunidade na publicação final;
- *Array **phases*** — lista de fases da oportunidade;
- *String **tab*** — `"config"` ou `"registrations"`; sem valor, os accordions
  aparecem sem conteúdo (os dois usos existentes sempre informam a aba).

## Métodos chamados pelo template da fase

Por `$refs.appealConfig`, a partir dos eventos do `<opportunity-appeal-phase-dates>`:

- `createAppealPhase()` — `@create`;
- `deleteAppealPhase()` — `@remove`.

## Importando componente

```PHP
<?php $this->import('opportunity-appeal-phase-config'); ?>
```

## Exemplo de uso

```HTML
<!-- bloco "Datas" no topo da fase: checkbox e datas do recurso -->
<opportunity-appeal-phase-dates
    :phase="phase"
    :phases="phases"
    :busy="appealBusy"
    @create="createAppeal"
    @remove="removeAppeal">
</opportunity-appeal-phase-dates>

<!-- corpo da fase: fica sempre montado, porque é o dono da lógica -->
<opportunity-appeal-phase-config ref="appealConfig" :phase="phase" :phases="phases" :tab="tab"></opportunity-appeal-phase-config>
```
