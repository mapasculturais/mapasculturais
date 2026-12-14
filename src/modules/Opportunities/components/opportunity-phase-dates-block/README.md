# Componente `<opportunity-phase-dates-block>`

Bloco "Datas da fase" da configuração de uma fase (RF-A37, épico #167): um
`mc-accordion` aberto por padrão e recolhível, com o conteúdo do slot padrão
dentro de uma grade `grid-12`. Ao abrir a fase, as datas são o primeiro
conteúdo.

O componente é apenas um envoltório: não tem prop, não tem estado próprio e não é
dono de nenhum campo. Os campos continuam no template da fase que o usa, dentro
do slot, e por isso enxergam as props, os computed e os methods do componente pai.

## Comportamento

- **Aberto por padrão:** o `mc-accordion` só lê a prop `open` na criação, então o
  bloco nasce expandido a cada montagem; o estado aberto/recolhido é local ao
  accordion e não é persistido.
- **O conteúdo desmonta ao recolher:** o `mc-accordion` renderiza o slot `content`
  com `v-if="active"`. Recolher desmonta os campos do slot; expandir remonta os
  campos, que leem os valores da entidade. Por isso, nada que precise sobreviver
  ao recolhimento deve ter o bloco como dono: o dono do estado fica fora dele.
- **O que se perde ao recolher:** estado local dos filhos. Hoje, o aviso "Esse
  horário já passou" da configuração de publicação
  (`opportunity-phase-publish-date-config`): ao reexpandir, o valor do campo
  continua coerente (o componente já o devolveu), só o aviso não volta.
- **Título:** o texto ("Datas da fase") vai em `<span>`, não em um título de
  seção, porque o `mc-accordion` já embrulha o slot `title` em um `h3` (via
  `mc-title`). O tamanho é o dos títulos das outras seções da fase (h3 do tema,
  `$font-size-md` = 1,5 rem): a base do `mc-accordion` limita o título a 14 px
  e não é alterada — a sobrescrita com escopo fica no `style.css` local
  (`.opportunity-phase-dates-block .mc-accordion__title`).
- **Estilo:** fica no `style.css` local do componente (enfileirado automaticamente
  pelo mecanismo de componentes). A base do `mc-accordion` não é alterada; o
  `style.css` local contém sobrescritas com escopo (largura total, tamanho do
  título, linha fina no cabeçalho, coluna do rótulo Expandir/Diminuir),
  espelhando os accordions vizinhos.

## Propriedades

Nenhuma.

## Slots

- **default**: conteúdo do bloco. É renderizado dentro de
  `<div class="grid-12 opportunity-phase-dates-block__content">`; cada filho deve
  trazer a própria classe de coluna (`col-12`, `col-6 sm:col-12` etc.).

## Importando componente

```PHP
<?php $this->import('opportunity-phase-dates-block'); ?>
```

## Exemplo de uso

```HTML
<opportunity-phase-dates-block>
    <entity-field :entity="phase" prop="registrationFrom" :autosave="3000" classes="col-6 sm:col-12"></entity-field>
    <entity-field :entity="phase" prop="registrationTo" :autosave="3000" classes="col-6 sm:col-12"></entity-field>
</opportunity-phase-dates-block>
```
