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
- **Implemented:** com o identifier alinhado (`registrationsList`), a chave de localStorage do entity-table (`opportunity:findRegistrations:<phaseId>:registrationsList`) passa a ser compartilhada entre a tela de inscritos do gestor e a aba pública **no mesmo navegador** — a config local (userDefined) tinha precedência sobre a global.
- **Reason:** consequência direta do alinhamento de chaves, igual ao comportamento padrão da plataforma nas demais tabelas do entity-table.
- **Decision registered at:** aceite da #165 (2026-12-08) — **NÃO ratificada**: o humano rejeitou a precedência local > global; resolvida pelo Deviation 4 (gate `disableColumnsConfig` — a aba pública ignora a config local).
- **Reference document updated:** `scope.md` §Frente B; PRD `docs/reference/prd.md` RF-A19 (nota reescrita).

## Deviation 4 — Escopo ampliado no aceite: gate `disableColumnsConfig` na aba Resultados
- **Planned:** Frente B restrita ao identifier (`registrationsList`) e ao slug do agente (`owner?.name`), mantendo o comportamento padrão do entity-table (popover "Configurar colunas" + config local com precedência sobre a global).
- **Implemented:** no QA o humano reprovou — para o deslogado, o popover oferecia todas as colunas (Resultado final, Tipo de proponente, Faixa…), inclusive as que o gestor NÃO selecionou. Novo prop `disableColumnsConfig` no entity-table: oculta o popover, ignora a config local (localStorage) e bloqueia a persistência local; repassado por `opportunity-registrations-table` e ativado na aba Resultados (`disable-columns-config`). A tabela do gestor permanece intocada (regressão verificada: popover abre em `/lista-de-inscricoes/4`).
- **Reason:** decisão do aceite (2026-12-08) — a escolha de colunas é exclusiva do gestor; o visitante consome exclusivamente o padrão global, sem escolha e sem interferência da config local do navegador.
- **Decision registered at:** aceite da #165 (2026-12-08).
- **Reference document updated:** `scope.md` §Frente B; PRD `docs/reference/prd.md` RF-A19.

## Findings do aceite (registro de ambiente/pré-existentes — sem divergência de implementação)

### Finding 1 — Aba em branco no QA (dados de teste com datas futuras)
- **Planned:** validar a aba Resultados sobre os dados semeados como estavam.
- **Implemented:** a tabela vinha em branco — dados semeados com `registration_to` futuro ativavam o gate pré-existente `isFuture()` do `opportunity-registrations-table`. Corrigido nos **dados** (opp 3 e 6 → `registration_from` 01/11/2026, `registration_to` 20/11/2026); nenhum código alterado.
- **Reason:** no fluxo real o estado é inalcançável — publicar exige fase encerrada (PRD CA-15); era artefato do seed.
- **Decision registered at:** aceite da #165 (2026-12-08).
- **Reference document updated:** este arquivo (Findings); `scope.md` §Verificação.

### Finding 2 — Redirect para edição de agente no QA (dados incompletos)
- **Planned:** navegar nas telas de QA com os usuários semeados.
- **Implemented:** os agentes semeados sem `short_description` e sem área de atuação geravam `validationErrors` e a plataforma força redirect para a edição do perfil (`Theme.php:225-248`), mascarando as telas. Completados os dados (descrição curta + área); nenhum código alterado.
- **Reason:** mecanismo padrão da plataforma para perfis inválidos, não relacionado à #165.
- **Decision registered at:** aceite da #165 (2026-12-08).
- **Reference document updated:** este arquivo (Findings).

### Finding 3 — Console `TRADUÇÃO FALTANDO "Resultado final"` (pré-existente)
- **Planned:** N/A — nada na #165 tocava os textos desse componente.
- **Implemented:** nada; registrado. O erro vem do header adicionado ao `opportunity-registrations-table` para a lastPhase, anterior à rodada.
- **Reason:** pré-existente no upstream; candidato a correção própria futura.
- **Decision registered at:** aceite da #165 (2026-12-08) — fora do escopo.
- **Reference document updated:** este arquivo (Findings).

### Finding 4 — Header de status como "Status" na fase final (pré-existente)
- **Planned:** N/A — fora do escopo da #165 (conteúdo da tabela é #78).
- **Implemented:** nada; registrado. O dedupe de headers da tabela mantém "Status" em vez de "Resultado final" na fase final.
- **Reason:** comportamento pré-existente, tangente à #78 (conteúdo do box/tabela).
- **Decision registered at:** aceite da #165 (2026-12-08) — fora do escopo.
- **Reference document updated:** este arquivo (Findings).

## 2ª rodada de aceite (2026-12-08, rejeição: colunas do gestor não aparecem no deslogado)

- **Decision registered at:** aceite da #165, 2ª rodada (2026-12-08) — rejeição "marquei as colunas resultado final, data de envio, media original e media corrigida e não esta aparecendo na tabela do usuario deslogado na aba resultados"; resolvida pelos Findings 5–7 (5 = fluxo, sem código; 6 e 7 = correções de código).

### Finding 5 — Marcações do gestor não viraram padrão global (fluxo, não bug)
- **Planned:** o gestor marca as colunas e elas chegam à aba pública.
- **Implemented:** na reprodução, o arquivo global (`entity-table-columns/opportunity-findRegistrations-4-registrationsList.json`) continuava com a seleção antiga — as marcações do popover ficam na config **local** (localStorage), que a aba pública ignora por design (Deviation 4). Viram padrão global somente após clicar em **"Salvar padrão global"** (`canManageColumnsGlobal`, `POST opportunity/saveTableColumnsConfig`) — fluxo verificado funcionando ("Padrão global salvo").
- **Reason:** a escolha de colunas é exclusiva do gestor e a persistência global é uma ação explícita; não é bug da #165.
- **Decision registered at:** 2ª rodada de aceite (2026-12-08).
- **Reference document updated:** `scope.md` §Verificação.

### Finding 6 — Whitelist da aba Resultados descartava silenciosamente colunas do gestor (corrigido)
- **Planned:** qualquer coluna que o gestor marcar na fase final chega à aba pública.
- **Implemented:** `avaliableColumns` (prop `visibleColumns` do results-table, init.php) era whitelist fechada (`category, number, owner?.name, proponentType, range, score, status`) e o filtro por `item.value` descartava `sentTimestamp`, `averageOriginalScore`, `averageCorrectedScore` e `consolidatedResult` — exatamente as colunas pedidas no aceite. Ampliada a whitelist para incluir os quatro valores.
- **Reason:** mesma classe do bug do `owner?.name`: vocabulário de slugs/values desalinhado descarta coluna sem erro.
- **Decision registered at:** 2ª rodada de aceite (2026-12-08).
- **Reference document updated:** `scope.md` §Frente B; PRD RF-A19 (sem mudança de texto — critério já cobre).

### Finding 7 — "Resultado final" duplicado: a instância rotula `score` como "Resultado final" (corrigido)
- **Planned:** na fase final, o header de status virava "Resultado final" incondicionalmente (1ª tentativa de correção do Finding 4).
- **Implemented:** descoberto no browser que a config da instância rotula a propriedade `score` como **"Resultado final"** (`config/entities.php:69`, consumido via `Entity::_getConfiguredPropertyLabel` → loop de metadados do init) — o re-rotulo incondicional do status produzia **duas** colunas com o mesmo rótulo. Corrigido com guarda: se a coluna `score` existe, o status mantém "Status"; sem score, o status assume o papel de resultado final (sticky right, chave lowercase `__('resultado final')` — mata também o warning do Finding 3 neste caminho).
- **Reason:** o push original do upstream pressupunha instância sem rótulo configurado para `score` (aí o loop de metadados nem emite a coluna).
- **Decision registered at:** 2ª rodada de aceite (2026-12-08).
- **Reference document updated:** `scope.md` §Frente B; este arquivo (Findings 3/4 permanecem registrados como contexto).

**Validação da 2ª rodada (2026-12-08): aprovada pelo humano ("Validado")** — critérios 1–3 da #165 atendidos; issue encerrada com comentário por critério; card → Done e remoção do worktree condicionados ao merge do PR #166.
