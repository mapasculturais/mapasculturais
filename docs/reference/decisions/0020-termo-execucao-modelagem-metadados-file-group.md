# 0020. Termo de execução: modelagem por inscrição com metadados EAV na Registration + file group privado, sem entidade nova

**Status:** Current
**Round:** R08 (épica #149; RF-A31..RF-A36 do PRD)

## Contexto

A R08 exige, por inscrição selecionada na fase final: envio de um único arquivo (termo assinado), prazo individual que prevalece sobre o global, dispensa manual, status derivado (Rascunho/Pendente/Perdeu prazo) e bloqueio de progressão. A pergunta de arquitetura: onde vive esse estado — entidade nova (como `RegistrationAppealReview`, criada na R06) ou metadados EAV na Registration + file group?

Os dados necessários por inscrição são três: prazo individual (datetime), dispensa (booleano) e o arquivo (File). Não há FKs adicionais, snapshots de estado nem unicidade parcial a garantir — contraste com `registration_appeal_review`, que só se justificou por 5 FKs + snapshots + unicidade parcial (decisão implícita da R06).

## Decisão

1. **Sem entidade nova.** O estado do termo é modelado como metadados EAV na Registration (`registerRegistrationMetadata`), todos `private: true`:
   - `executionTermDeadline` (datetime) — prazo individual; quando nulo, vigora o prazo global da fase (`executionTermWindowClose` na Opportunity da fase final).
   - `executionTermExempt` (checkbox, default false) — dispensa manual.

   O **status é derivado, não armazenado**: `Rascunho` = sem arquivo no grupo `executionTerm` e prazo vigente aberto; `Pendente` = arquivo presente; `Perdeu prazo` = sem arquivo e prazo vigente fechado. Derivação evita estado redundante que dessincronizaria com o File real.
2. **Arquivo via file group próprio**: `registerFileGroup('registration', new FileGroup('executionTerm', ..., unique: true, private: true))` (precedente zipArchive em `src/mc-updates.php:785`). Grupo `unique` dá **substituição automática** do arquivo dentro do prazo (`Traits/ControllerUploads.php:185-193`) — decisão que resolve a questão adiada do Stage 1: **substituição permitida**, coerente com os anexos de formulário (`rfc_*`).
3. **Renomeação por hook próprio**: `entity(Registration).file(executionTerm).insert:before` define o nome `{number} - {uniqid} - termo-execucao.{ext}`, replicando o padrão `rfc_*` (`Controllers/Registration.php:99-116`), que não cobre grupos fora do prefixo `rfc_`.
4. **Config da fase final** vive em metadados da Opportunity (a fase final é uma Opportunity filha — precedente `isExecutionPhase`, `OpportunityExecution/Module.php:723-739`): `executionTermRequired` (checkbox), `executionTermWindowOpen` / `executionTermWindowClose` (datetime), `executionTermBlocksProgression` (checkbox). O documento-modelo é arquivo da Opportunity da fase final em grupo próprio `executionTermModel` (unique, **público** — o proponente precisa baixá-lo e não possui `viewPrivateFiles` na oportunidade; o modelo não é dado sensível).
5. **Auditoria** das ações do gestor (prorrogação, dispensa) via `EntityRevision` da Registration, que já versiona metadados EAV — sem infraestrutura nova.

## Alternativas consideradas

- **Entidade `RegistrationExecutionTerm`** (1:1 com Registration): descartada — sem FKs, snapshots ou unicidade a garantir; criaria um segundo caminho de escrita/leitura (entity vs. EAV) para três campos, e um join a mais na lista de inscritos sem ganho. O precedente `workplanProxy`/`preliminaryResultSnapshot` mostra que metadados por módulo são o padrão para estado por inscrição.
- **Status persistido em metadado** (`executionTermStatus`): descartado — estado derivável de File + prazo; persistir cria invariante dupla (arquivo apagado com status "Pendente") e exige sincronização em cada transição de prazo/desseleção.

## Consequências

**Positivas:** (+) zero DDL (EAV já existe; schema só muda por db-update quando necessário — aqui não é); (+) leitura do status no `ApiQuery(registration).findResult` sem join extra; (+) substituição e privacidade do arquivo saem de graça do subsistema de file groups; (+) auditoria por EntityRevision sem código adicional.

**Negativas:** (−) status derivado exige lógica compartilhada entre a coluna da lista (RF-A33) e a tela do proponente (RF-A32) — mitigado por um método único `ExecutionTerm\Term::status(Registration)`; (−) desseleção pós-envio deixa o arquivo órfão logicamente (fica como histórico por decisão, não é removido); (−) metadados EAV não têm constraint de banco — a validação de janela obrigatória (RF-A31) fica em hook de save, não em schema.

**Relações:** apoia-se nos ADRs 0002/0008 (EAV por entidade), no ADR 0010 (fases como oportunidades filhas — a config mora na fase final) e no padrão de file groups privados registrado no §10 do architecture.md.
