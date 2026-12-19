# Componente `<execution-term-actions>`

Modal de **ações do gestor** sobre a exigência do termo de execução (RF-A34
do épico #149), aberto pela coluna "Termo de execução" da lista de
inscritos da fase final (`opportunity-registrations-table`):

- **Prorrogar prazo**: define o prazo individual de envio
  (`executionTermDeadline`, metadado privado da inscrição), que prevalece
  sobre o prazo global da fase (`ExecutionTerm\Term::deadline()`);
- **Dispensar**: dispensa a inscrição da exigência (`executionTermExempt`),
  com confirmação — remove a pendência e libera a progressão;
- **Remover dispensa**: desfaz a dispensa.

## Uso

Renderizado uma única vez na view `opportunity/registrations.php`
(import + tag), aberto por evento global:

```js
window.dispatchEvent(new CustomEvent('execution-term-actions:open', {
    detail: {
        registration: { id, number },
        phaseId: <id da fase final>,
        mode: 'extend' | 'exempt' | 'removeExemption',
        onSaved: (payload) => { /* refresh da linha/lista */ },
    }
}));
```

## Gates

- O init injeta `$MAPAS.config.executionTermActions.contexts[phaseId]`
  somente quando a fase em contexto é a final, com a exigência ativa, e o
  usuário tem `@control` (`ExecutionTerm\Module::isTermActionsContext()`);
  a tabela usa a presença da chave para exibir a coluna.
- O servidor recheca `@control` em cada ação do controller
  `executionTerm` (`ExecutionTerm\Controllers\TermActions`) e
  grava por `Entity::save()` — a mudança fica registrada no histórico da
  inscrição (EntityRevision).

## Estrutura

- `init.php`: injeção do contexto da fase final no `$MAPAS.config`;
- `template.php`: mc-modal com mc-datepicker (data/hora) ou confirmação;
- `script.js`: registro global via `app.component` (sem import/export);
- `texts.php`: textos i18n (`i::__()`), acessados por `Utils.getTexts`;
- `style.css`: layout do modal com escopo (QA #157) — largura estável da
  modal, coluna de conteúdo e a correção do datetime (data flexível + hora
  com largura fixa lado a lado), que sobrescreve as proporções 70%/30% do
  `_mc-datepicker.scss` somente neste modal.
