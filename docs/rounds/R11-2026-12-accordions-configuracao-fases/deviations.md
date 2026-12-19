# Deviations — R11: Accordions nas seções da configuração de fases

> Registro de desvios da rodada. Cada entrada: tripla factual (planejado → implementado → motivo nas palavras de quem decidiu) + link do documento de referência atualizado. Criado em 2026-12-16; fechado na reconciliação em 2026-12-16.

## 1. Etapa de recurso como seção recolhível (teste final da pessoa autora)

- **Planned:** os dois blocos da etapa de recurso ("Recurso" e "Resposta do recurso") já são accordion e "continuam como estão"; o componente do recurso ficou fora da fronteira de implementação (comentário de classificação da #172 e briefing da tarefa).
- **Implemented:** a etapa inteira passa a ser uma seção recolhível na aba de configuração de fases (título "Etapa de recurso", recolhida por padrão, no padrão das demais seções), com os dois blocos dentro — que passam a exibir Expandir/Diminuir (o slot de ícone vazio, presente desde a criação do componente, foi removido). Os blocos foram para o partial `appeal-phase-config/blocks` (fonte única, incluída nos dois ramos do componente); nas demais abas nada muda.
- **Reason:** palavras da pessoa autora, no teste final: "falta colocar o expandir também na seção de etapa de recurso (quando ela estiver ativa)"; "a etapa de recurso continua sem o expandir/diminuir"; escolha confirmada entre as opções apresentadas: "Seção inteira recolhível".
- **Decision registered at:** teste final da pessoa autora (2026-12-16), commits `2f25f7c09c` e `2772751cbf` do PR #188.
- **Reference document updated:** `docs/reference/prd.md` (RF-A37) — 2026-12-16.
