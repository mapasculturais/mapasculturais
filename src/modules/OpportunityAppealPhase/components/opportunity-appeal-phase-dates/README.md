# Componente `<opportunity-appeal-phase-dates>`

Checkbox "Adicionar recurso" e datas da fase de recurso (RF-A37, épico #167),
exibidos dentro do bloco "Datas" (`<opportunity-phase-dates-block>`) das fases de
avaliação e de publicação final da aba "Configuração de fases".

O componente é **só de exibição**: ele lê a referência canônica da fase de recurso
no objeto da fase e emite a intenção de criar ou remover. Quem cria, exclui e
mantém essa referência é o `<opportunity-appeal-phase-config>` (o "dono"), montado
no corpo da fase, fora do accordion; o template da fase repassa os eventos ao dono
por `ref` (`$refs.appealConfig`).

## Comportamento

- **Com o recurso ativo (`appealPhase`):** a checkbox fica marcada e, logo abaixo,
  aparecem dois grupos de datas, cada um com um subtítulo:
  - **"Recurso"**: `registrationFrom` (sempre) e `registrationTo` (fora do fluxo
    contínuo, ou em fluxo contínuo com a data final habilitada), salvos na própria
    fase de recurso;
  - **"Resposta do recurso"**: `evaluationFrom` (sempre) e `evaluationTo` (fora do
    fluxo contínuo, ou em fluxo contínuo com a data final habilitada), salvos na
    configuração de método avaliativo do recurso.

  Os quatro campos usam os rótulos "Data de início" e "Data de término". Os
  campos mantêm o autosave de 3 s e os limites de data (`fromDateMin`,
  `fromDateMax`, `toDateMin`, `toDateMax`) que tinham quando viviam no corpo.
  - Se o usuário **não pode remover** o recurso (`appealPhase.currentUserPermissions.remove`
    falso), a checkbox fica marcada e desabilitada.
  - Se pode, desmarcar abre a confirmação de exclusão (partial
    `appeal-phase-config/delete-confirm-message`); confirmar emite `remove`.

  Os dois campos "Data de término" seguem a regra `!firstPhase?.isContinuousFlow ||
  firstPhase?.hasEndDate` — a mesma da fase principal
  (`opportunity-phase-config-data-collection`) e do resumo "Data final" dos blocos
  do recurso. No servidor, a fase de recurso não herda `isContinuousFlow`, então
  `registrationTo` sempre é obrigatória e validada
  (`Opportunity::validateRegistrationDates`); a regra acima é só de visibilidade.
  Até a #173 os dois campos ficavam sempre ocultos em fluxo contínuo, embora o
  resumo já mostrasse a data final.
- **Sem recurso, fora do fluxo contínuo (`canCreate`):** a checkbox fica
  desmarcada; marcá-la emite `create`.
- **Sem recurso em fluxo contínuo:** nada é renderizado — o servidor recusa a
  criação do recurso em fluxo contínuo, então a oferta fica oculta.
- **`busy`:** enquanto o pai executa a criação ou a remoção, a checkbox fica
  desabilitada e aparece o aviso "carregando" logo abaixo dela.
- O componente não tem estado próprio: a checkbox espelha a referência, que só o
  dono altera. Ao recolher o bloco "Datas" o componente desmonta e, ao expandir,
  remonta e relê a referência.

## Referência canônica

`appealPhase` = `phase.appealPhase ?? phase.opportunity?.appealPhase`, considerada
somente quando é uma instância de `Entity` (caso contrário, `null`).

| Fase aberta | Referência lida |
|---|---|
| avaliação (`phase.__objectType === 'evaluationmethodconfiguration'`) | `phase.appealPhase` (espelho legado, que carrega a instância) ou `phase.opportunity.appealPhase` |
| publicação final (`phase.isLastPhase`) | `phase.appealPhase` |

A instância usada pelos campos é a que está na referência: o componente não cria
nem busca outra.

## Propriedades

- *Entity **phase*** — a fase aberta: a configuração de método avaliativo na fase de
  avaliação, a oportunidade na publicação final;
- *Array **phases*** — lista de fases da oportunidade; `phases[0]` (`firstPhase`)
  define se o fluxo é contínuo e se a data final está habilitada (`hasEndDate`),
  usados na regra de visibilidade dos campos "Data de término" (#173);
- *Boolean **busy** = false* — desabilita a checkbox enquanto a criação ou a remoção
  está em andamento.

## Eventos

- **create** — a checkbox desmarcada foi marcada;
- **remove** — a confirmação de exclusão foi confirmada.

## Importando componente

```PHP
<?php $this->import('opportunity-appeal-phase-dates'); ?>
```

## Exemplo de uso

No template da fase, dentro do bloco de datas:

```HTML
<opportunity-phase-dates-block>
    <opportunity-appeal-phase-dates
        :phase="phase"
        :phases="phases"
        :busy="appealBusy"
        @create="createAppeal"
        @remove="removeAppeal">
    </opportunity-appeal-phase-dates>
</opportunity-phase-dates-block>

<!-- o dono da lógica fica no corpo da fase, fora do accordion -->
<opportunity-appeal-phase-config ref="appealConfig" :phase="phase" :phases="phases" :tab="tab"></opportunity-appeal-phase-config>
```

E no `script.js` da fase, a cola que repassa a intenção ao dono:

```JS
data() {
    return { appealBusy: false };
},

methods: {
    async createAppeal() {
        this.appealBusy = true;
        try {
            await this.$refs.appealConfig?.createAppealPhase();
        } finally {
            this.appealBusy = false;
        }
    },

    async removeAppeal() {
        this.appealBusy = true;
        try {
            await this.$refs.appealConfig?.deleteAppealPhase();
        } finally {
            this.appealBusy = false;
        }
    },
}
```
