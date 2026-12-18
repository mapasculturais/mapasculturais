# Scope — R15: Referência órfã de recurso ao excluir a fase

> Registro da rodada (record) — variante Minimal, issue única #193 (a issue é o briefing). Criado em 2026-12-18; selado na reconciliação.

## Requisitos alterados

- **CA-24** (`docs/reference/prd.md`) — exclusão da fase de recurso: além de excluir a fase, a remoção definitiva apaga, no servidor, o metadado `appealPhase` da fase que referenciava o recurso, sem deixar referência órfã após recarregar. O CA cita como evidência o hook em `src/modules/OpportunityAppealPhase/Module.php`, o mc-update `'remove orphan appealPhase references'` e os testes em `tests/src/AppealPhaseReferenceCleanupTest.php`.
- Convenção `docs/reference/arquitetura/conventions/09-referencia-da-fase-de-recurso-no-frontend.md` — a limpeza persistida é do servidor; o `undefined` do frontend é só o espelho em memória.

## Requisitos introduzidos

- Nenhum requisito novo de produto: a correção elimina um estado inválido (referência a uma fase que não existe mais).

## Descontinuados

- Nenhum.

## Fora de escopo da rodada

1. Lixeira e arquivo da fase de recurso (a fase continua existindo).
2. O espelho legado em `evaluation_method_configuration_meta`, que mantém o valor bruto antigo depois da remoção — inerte na leitura; sinal registrado na retrospectiva.
3. Outros metadados de fases.

## Critérios de aceite

Os quatro critérios da issue #193, na redação confirmada na triagem de 2026-12-18:

1. Excluir a fase de recurso pela tela remove, no servidor, o metadado `appealPhase` da fase principal; depois de recarregar, a oportunidade aparece sem recurso e a fase de recurso pode ser criada de novo pelo caminho normal.
2. Teste automatizado cobre o caminho: ao destruir uma fase de recurso, o metadado some da fase principal.
3. O db-update repara as referências órfãs: depois de aplicado, nenhuma linha `appealPhase` aponta para uma fase inexistente; reaplicar não muda nada.
4. Nada mais muda: criar recurso, excluir outras fases e o restante da configuração de fases seguem iguais; o que documenta a exclusão de recurso é atualizado.
