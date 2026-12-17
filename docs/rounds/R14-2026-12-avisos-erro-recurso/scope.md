# Scope — R14: Avisos de erro ao criar ou excluir recurso

> Registro da rodada (record) — variante Minimal, issue única #185 (a issue é o briefing). Criado em 2026-12-17; selado na reconciliação.

## Requisitos introduzidos

- Nenhum requisito novo de produto. A correção restabelece o comportamento esperado dos avisos na configuração de fases: ao criar ou excluir a fase de recurso com erro do servidor, o usuário vê exatamente **um** aviso de erro legível. Até aqui via dois avisos (criação) ou um aviso vazio (exclusão), porque o componente entregava à fila de mensagens o objeto do erro e a camada genérica de requisições já exibia o erro do servidor. A checkbox de recurso da rodada R10 usa esses mesmos caminhos.

## Requisitos alterados

- Nenhum requisito do PRD. Nenhum documento em `docs/reference/` descreve o comportamento dos avisos deste componente; a regra do aviso único passou a constar no README do componente (`src/modules/OpportunityAppealPhase/components/opportunity-appeal-phase-config/README.md`).

## Descontinuados

- Nenhum.

## Fora de escopo da rodada

1. O metadado `appealPhase` órfão no servidor — #193, separado na triagem desta issue.
2. #186 — estilos órfãos da configuração de fases.
3. Outros componentes com padrão parecido de tratamento de erro, e os formatos de erro que a camada genérica de requisições não lê (exceções não capturadas do servidor chegam como `{error: true, message}` no topo; o usuário vê "erro inesperado").

## Critérios de aceite

Os quatro critérios da issue #185 — o critério 4 com a redação confirmada pela pessoa autora em 2026-12-17:

1. Criar a fase de recurso com o servidor devolvendo erro (ex.: "Já existe uma fase de recurso…"): um único aviso de erro, com o texto do servidor.
2. Excluir a fase de recurso com o servidor devolvendo erro: um único aviso de erro, com texto — nenhum aviso vazio.
3. Criação e exclusão bem-sucedidas seguem mostrando o aviso de sucesso atual.
4. A correção se limita ao componente `opportunity-appeal-phase-config`: tratamento de erro de `createAppealPhase` e `deleteAppealPhase` em `script.js`, mais os textos de fallback e a linha do README.
