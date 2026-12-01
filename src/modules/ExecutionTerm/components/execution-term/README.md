# Componente `<execution-term>`

Cartão da aba **Acompanhamento** da tela da inscrição (BaseV2) que exibe ao
proponente selecionado a exigência do termo de execução assinado (RF-A32 do
épico #149): documento-modelo (se anexado na fase final), prazo vigente
(individual com fallback ao global), status derivado do envio e upload de um
único arquivo.

## Uso

O componente é injetado pelo módulo `ExecutionTerm` no hook de template
`template(registration.view.registration-acompanhamento-tab):end`
(`Module::renderTermCard()`), **somente quando a exigência se aplica**
(`Term::context()` retorna null para inscrição não selecionada, dispensada ou
sem exigência ativa — e o cartão não é renderizado).

```php
<?php $this->import('execution-term'); ?>
<execution-term></execution-term>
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
endpoint usado pelos anexos de formulário (`rfc_*`). O grupo é `unique`, então
um novo envio substitui o anterior dentro do prazo. Fora do prazo vigente o
servidor responde 403 com mensagem de prazo encerrado, exibida pelo
componente em `errorMessage`.

## Estrutura

- `template.php`: markup do cartão (mc-card + mc-alert, sem SFC);
- `script.js`: registro global via `app.component` (sem import/export);
- `texts.php`: textos i18n (`i::__()`), acessados por `Utils.getTexts`.
