# Convenção 09 — Referência canônica da fase de recurso (frontend)

A fase de recurso já criada é lida e escrita pela referência `appealPhase` no objeto da fase do stepper. O alvo depende do tipo da fase e é o mesmo do `POST createAppealPhase`.

| Item do stepper | Referência canônica | Enviada em | Lida por |
|---|---|---|---|
| fase de avaliação (`__objectType === 'evaluationmethodconfiguration'`) | `phase.opportunity.appealPhase` | `OpportunityPhases/Module.php:1054` | `opportunity-phases-config/script.js:111-121` (`appealPhaseOf`) |
| publicação final (`isLastPhase`) | `phase.appealPhase` | `OpportunityPhases/Module.php:1026` | `opportunity-phases-config/script.js:111-121` (`appealPhaseOf`) |

**Regras:** quem cria, normaliza ou remove o recurso escreve na referência canônica (`setAppealPhaseRef` em `opportunity-appeal-phase-config/script.js`) e a limpa com `undefined` após excluir. A fase de avaliação também carrega `appealPhase` no próprio EMC (`OpportunityPhases/Module.php:1052`): é espelho legado, mantido em sincronia, nunca fonte de verdade. Componentes de exibição (ex.: `opportunity-appeal-phase-dates`) só leem a referência e emitem a intenção. A instância canônica é a que está na referência; quem precisa dela a adota, não recria.

A limpeza persistida é do servidor: a remoção definitiva da fase de recurso também apaga o metadado `appealPhase` da oportunidade que a referenciava (hook `entity(Opportunity).remove:before` em `OpportunityAppealPhase/Module.php`), então o `undefined` do frontend é só o espelho em memória e um recarregamento não encontra referência órfã (#193).
