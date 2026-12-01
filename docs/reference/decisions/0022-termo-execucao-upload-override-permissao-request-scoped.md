# 0022. Upload do termo fora do status DRAFT: override de permissão request-scoped gated por rota, com bloqueio de prazo no hook de rota

**Status:** Current
**Round:** R08 (épica #149; RF-A32 do PRD)

## Contexto

O proponente selecionado (status 10) precisa anexar o termo na própria inscrição, mas a cadeia de permissão do upload bloqueia: `File::canUserCreate` (`Entities/File.php:201-205`) delega a `owner->canUser('modify')`, e `Registration::canUserModify` (`Controllers/Registration.php:2004-2019`) exige status DRAFT para o owner. O gancho natural é `entity(Registration).canUser(modify)` com `&$result` (precedente `OpportunityAppealPhase/Module.php:35-42`) — mas esse hook **não sabe o grupo de arquivo nem a ação**: responder `true` incondicionalmente concederia `modify` pleno ao owner sobre uma inscrição enviada (edição de campos via PUT /registration, mudanças de status etc.) — raio de explosão inaceitável.

## Decisão

1. **Grant request-scoped, nunca global**: o módulo registra `POST(registration.upload):before` com prioridade 0 (alta) e valida, nesta ordem: (a) o grupo do upload é `executionTerm`; (b) a inscrição está sob exigência ativa e selecionada; (c) o usuário é o owner da inscrição **sem** permissão nativa (gestores com `@control` passam por `canUserModify` normal e não precisam do override); (d) o **prazo vigente** (individual `executionTermDeadline` se houver, senão o global `executionTermWindowClose`) está aberto. Se (a)-(d) ok, seta um flag estático request-scoped (`ExecutionTerm\UploadGrant::allow($registration->id)`).
2. **Hook de permissão mínimo**: `entity(Registration).canUser(modify)` só retorna `true` quando `UploadGrant::isAllowed($this->id, $user)` — ou seja, o grant existe exclusivamente durante o request de upload já validado. Fora dele, o resultado nativo é preservado. O flag é resetado no fim do request (PHP-FPM stateless por request; estático não vaza entre requests).
3. **O bloqueio por prazo vive no hook de rota (item 1d), não no `insert:before`**: o CA exige "recusado com mensagem de prazo encerrado" — no hook de rota respondemos `errorJson` 403 com a mensagem; uma exceção em `entity(Registration).file(executionTerm).insert:before` cairia dentro do `$file->save()` (`Traits/ControllerUploads.php:176-178`) como erro 500 sem mensagem de domínio. O `insert:before` fica reservado à renomeação (ADR-0020.3).
4. **Privacidade do arquivo** segue o subsistema: grupo `private: true` faz `File::canUserView` (`File.php:217-223`) exigir `viewPrivateFiles` no owner — que o proponente dono e os gestores com `@control` já possuem na Registration. Nenhum override adicional no read-path.

## Alternativas consideradas

- **Grant direto no canUser(modify) com checagens de domínio** (status=10, exigência ativa, prazo): descartado — o hook não conhece o grupo/arquivo, e o grant de `modify` vazaria para edição de campos e ações da inscrição enviada.
- **Endpoint próprio de upload do termo** (POST registration.uploadExecutionTerm): descartado — duplicaria o fluxo de upload (multipart, validação de mime, unique replace) que o subsistema já resolve; e criaria um segundo caminho a proteger.
- **Bloqueio de prazo no canUser**: descartado — `canUser` retorna booleano, sem canal de mensagem; o usuário veria "sem permissão" genérico em vez de "prazo encerrado em dd/mm/aaaa".

## Consequências

**Positivas:** (+) zero alargamento de superfície de permissão — o grant existe por milissegundos e só no request já validado; (+) mensagem de prazo encerrado com i18n e HTTP 403 correto; (+) gestor com `@control` segue o caminho nativo, sem override; (+) padrão reutilizável para futuros anexos pós-envio.

**Negativas:** (−) acoplamento do hook de permissão a um estado estático do módulo (mitigado pelo escopo de request); (−) se o frontend chamar o upload com grupo errado, o erro é 403 genérico do core (aceito); (−) testes precisam simular o request de upload completo (route hook + canUser + save), não só o canUser.

**Relações:** apoia-se no ADR 0003 (permissões/pcache — o override é pontual e não escreve pcache) e no ADR 0020 (file group e prazo vigente).
