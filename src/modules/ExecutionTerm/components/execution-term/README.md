# Componente `<execution-term>`

Bloco compacto na **timeline de fases** da aba **Acompanhamento** da tela da
inscrição (BaseV2), renderizado no item da fase final ("Publicação final do
resultado"), que exibe ao proponente selecionado a exigência do termo de
execução assinado (RF-A32 do épico #149, retrabalho QA #155). O bloco traz
**apenas o título e o botão** ("Enviar termo de execução" / "Ver termo de
execução") — mesma estrutura do bloco irmão "Fase de Execução" do
OpportunityExecution. O botão abre uma **modal** (mc-modal) com o
documento-modelo (se anexado na fase final), o prazo vigente (individual com
fallback ao global), o status do envio (mc-alert com link do arquivo atual) e
o upload de um único arquivo (mc-file, padrão da plataforma).

## Uso

O componente é injetado pelo módulo `ExecutionTerm` no hook de componente
`component(opportunity-phases-timeline).item:end` (`Module::renderTermBlock()`)
— o mesmo ponto de injeção do bloco "Fase de Execução" do OpportunityExecution
— **somente quando a exigência se aplica** (`Term::context()` retorna null para
inscrição não selecionada, dispensada ou sem exigência ativa — e o bloco não é
renderizado). O `v-if="item.isLastPhase"` posiciona o bloco no item da fase
final da timeline.

```php
<?php $this->import('execution-term'); ?>
<execution-term v-if="item.isLastPhase"></execution-term>
```

## Dados de entrada

O contexto é injetado pelo servidor em `$MAPAS.executionTerm`
(`jsObject['executionTerm']`), produzido por `ExecutionTerm\Term::context()`:

- `registrationId`: id da inscrição da fase final (alvo do upload);
- `status`: `draft` | `pending` | `missed` (status derivado — ADR-0020);
- `windowOpen` / `deadline`: janela/prazo vigente formatados (`d/m/Y H:i`);
- `windowIsOpen`: janela aberta agora (habilita o upload);
- `isOwner`: o usuário autenticado é o dono da inscrição (habilita o upload);
- `model`: `{url, name}` do documento-modelo (arquivo público da fase final);
- `file`: `{id, name, url}` do termo já anexado (arquivo privado).

## Upload

POST multipart para `registration/upload` com o grupo `executionTerm`
(`Utils.createUrl('registration', 'upload', [registrationId])`), o mesmo
endpoint usado pelos anexos de formulário (`rfc_*`). O seletor de arquivo é o
**mc-file** (padrão da plataforma para anexo único — botão "Escolher arquivo"
+ nome do arquivo + tamanho máximo), que dispara o upload no
`@file-selected`; após um envio bem-sucedido, o componente dispara o evento
global `mcFileClear` para limpar o seletor (permitindo substituir o arquivo
em um novo envio). O grupo é `unique`, então um novo envio substitui o
anterior dentro do prazo. Fora do prazo vigente o servidor responde 403 com
mensagem de prazo encerrado, exibida pelo componente em `errorMessage`.

## Estrutura

- `template.php`: markup do bloco da timeline + modal (mc-modal + mc-alert +
  mc-file, sem SFC);
- `script.js`: registro global via `app.component` (sem import/export);
- `texts.php`: textos i18n (`i::__()`), acessados por `Utils.getTexts`;
- `style.css`: ajustes de escopo da modal (QA #155) — clique restrito ao
  controle do mc-file e espaçamento entre rótulo e valor nas linhas
  "Documento-modelo:" / "Prazo para envio:".
