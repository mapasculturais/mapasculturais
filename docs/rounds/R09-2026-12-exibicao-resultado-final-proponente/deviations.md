# Deviations of round R09 — Exibir resultado final publicado ao proponente
<!-- Every divergence between what was planned and what was implemented.
     An undeclared deviation is the embryo of contradictory documentation. -->

## Deviation 1 — Hipótese de inversão de props descartada pela evidência
- **Planned:** corrigir a suposta inversão das props `:visible-columns`/`:avaliable-columns` em `opportunity-results-table/template.php` (plano de execução da #165, derivado do diagnóstico de exploração).
- **Implemented:** props mantidas intocadas — o histórico do código prova que a atribuição é deliberada (commit `823b175cc2`): `visibleColumns` espera **slugs** e `avaliableColumns` filtra headers por `item.value`. Corrigidos apenas o identifier (`registrationsList`) e o `owner.name` → `owner?.name`.
- **Reason:** o diagnóstico de exploração era hipótese; o especialista verificou o histórico antes de tocar e encontrou a intenção deliberada — os bugs reais eram o identifier e o slug da coluna de agente.
- **Decision registered at:** relatório da implementação da #165 (2026-12-07).
- **Reference document updated:** `scope.md` §Frente B; comentário no próprio `init.php`/`template.php` documentando o vocabulário das duas listas; PRD `docs/reference/prd.md` RF-A19 (nota da aba Resultados).

## Deviation 2 — Branch explícita `isLastPhase` no gate da timeline
- **Planned:** correção concentrada no gate do box (`registration-status/template.php`).
- **Implemented:** adicionalmente, branch explícita `if (item.isLastPhase) return isTruthyFlag(item.publishedRegistrations)` em `opportunity-phases-timeline/script.js` (gate `shouldShowResults`).
- **Reason:** robustez contra valores falsy serializados no payload da fase e documentação explícita da intenção (comportamento equivalente ao caminho genérico já alcançável).
- **Decision registered at:** relatório da implementação da #165 (2026-12-07).
- **Reference document updated:** `scope.md` §Frente A.

## Deviation 3 — Chave de localStorage compartilhada entre gestor e aba pública
- **Planned:** a aba Resultados consumir a configuração global de colunas salva pelo gestor.
- **Implemented:** com o identifier alinhado (`registrationsList`), a chave de localStorage do entity-table (`opportunity:findRegistrations:<phaseId>:registrationsList`) passa a ser compartilhada entre a tela de inscritos do gestor e a aba pública **no mesmo navegador** — a config local (userDefined) tem precedência sobre a global.
- **Reason:** consequência direta do alinhamento de chaves, igual ao comportamento padrão da plataforma nas demais tabelas do entity-table; aceito na implementação por consistência com o critério de aceite. *(Ratificação do humano pendente no aceite da #165.)*
- **Decision registered at:** aceite da #165 (pendente).
- **Reference document updated:** PRD `docs/reference/prd.md` RF-A19 (nota de precedência local > global).
