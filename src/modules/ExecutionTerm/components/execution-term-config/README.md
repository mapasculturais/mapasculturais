# Componente `<execution-term-config>`

Configuração da exigência do termo de execução assinado na fase final da
oportunidade (RF-A31, épico #149). Renderizado na área de publicação de
resultados da fase final (aba "Configuração de fases" da edição da
oportunidade), injetado pelo módulo `ExecutionTerm` via hook
`component(opportunity-phase-config-results):bottom`.

## Comportamento

- A seção é colapsável (componente `mc-accordion` com link "Expandir", mesmo
  padrão da seção "Selos certificadores" da mesma página) e fica FECHADA por
  padrão a cada carregamento — o estado é local ao componente, sem
  persistência. Ao expandir, aparecem o toggle e os campos, inclusive os
  valores salvos quando a exigência já está ativa (QA #154).
- Toggle "Exigir termo de execução assinado": ao ativar, revela os campos de
  configuração e tenta salvar; com a janela incompleta o servidor rejeita o
  salvamento com validação por campo (o erro é exibido junto ao toggle).
- Janela de envio (`executionTermWindowOpen` / `executionTermWindowClose`):
  data e hora, obrigatórias quando a exigência está ativa (autosave via
  `entity-field`).
- Documento-modelo (file group `executionTermModel`, opcional): upload de
  arquivo único e público via `entity-file`.
- Checkbox `executionTermBlocksProgression`: impede que a inscrição sem
  termo siga para a execução/prestação final.
- Desativar o toggle abre um `mc-confirm-button` que exibe o aviso do que
  será removido (janela de envio, documento-modelo e bloqueio de progressão);
  ao confirmar, os metadados são limpos e o documento-modelo é removido (a
  limpeza dos metadados também é garantida no servidor pelo hook
  `entity(Opportunity).save:before`).

## Propriedades

- *Entity **phase*** — a fase final (Opportunity com `isLastPhase`)
- *Array **phases*** — lista de fases da oportunidade

## Importando componente

```PHP
<?php $this->import('execution-term-config'); ?>
```

## Exemplo de uso

```HTML
<execution-term-config :phase="phase" :phases="phases"></execution-term-config>
```
