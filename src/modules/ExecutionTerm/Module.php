<?php

namespace ExecutionTerm;

use MapasCulturais\App;
use MapasCulturais\Definitions;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\i;

/**
 * Módulo do termo de execução assinado (épico #149).
 *
 * T1 (RF-A31): configuração da exigência do termo na fase final (área de
 * publicação de resultados) — metadados da Opportunity da fase final,
 * documento-modelo em file group público e componente Vue injetado ao
 * lado dos demais componentes de publicação.
 *
 * T2 (RF-A32 + regra de desseleção): envio do termo pelo proponente —
 * file group privado `executionTerm` na Registration, override de
 * permissão request-scoped para o upload (grant gated por rota), bloqueio
 * de prazo no hook de rota (403 com mensagem de domínio), renomeação do
 * arquivo no insert e o bloco na timeline de fases da aba "Acompanhamento"
 * da inscrição (item da fase final — retrabalho QA #155), com status,
 * prazo vigente e botão que abre a modal com modelo, arquivo atual e
 * upload de um arquivo.
 *
 * T3 (RF-A33): status derivado e downloads na lista de inscritos da fase
 * final — chaves virtuais `executionTermStatus`/`executionTermFile` no
 * @select da opportunity-registrations-table, computadas em lote no hook
 * `ApiQuery(registration).findResult` (sem N+1); download individual pela
 * rota nativa `file/privateFile` e download em lote pelo endpoint
 * `GET_executionTermsZip` do controller executionTerm (ZIP só com as
 * inscrições que têm termo presente — as ausentes não bloqueiam).
 *
 * T4 (RF-A34): prazo individual e dispensa manual pelo gestor — metadados
 * privados `executionTermDeadline` (datetime) e `executionTermExempt`
 * (checkbox) na Registration, controller próprio com ações que exigem
 * `@control` na fase final (extendDeadline / exempt / removeExemption),
 * coluna "Termo de execução" na lista de inscritos da fase final (slot na
 * opportunity-registrations-table + modal execution-term-actions por
 * evento global). Gravação por Entity::save() → EntityRevision (auditoria).
 *
 * T5 (RF-A35): bloqueio de progressão por termo pendente — com
 * `executionTermBlocksProgression` ligado na fase final, a inscrição
 * selecionada sem termo e sem dispensa (a) é removida dos candidatos das
 * importações entre fases (hook
 * `OpportunityPhases.importPreviousPhaseRegistrations.candidates`), (b) tem
 * o pedido de execução recusado com 403 (guarda de alta prioridade em
 * `POST(opportunity.createExecutionRequest)`) e (c) é reimportada
 * automaticamente nas fases de destino já existentes quando o termo é
 * enviado ou a dispensa é concedida (fila request-scoped drenada no
 * postFlush do Doctrine — ver PostFlushReleaseListener).
 *
 * T6 (RF-A36): notificações do termo (TermNotifier) — notificação interna
 * sempre + e-mail gated pela config `sendMailNotification.executionTerm`
 * (env SEND_MAIL_EXECUTION_TERM, default false), nos 3 eventos: (1)
 * ABERTURA do prazo — par save:before/save:after na Opportunity detecta a
 * TRANSIÇÃO para configuração completa (exigência ativa + janela) ou a
 * alteração da janela, com snapshot dos valores persistidos (idempotente:
 * re-salvar sem mudança não re-notifica); (2) PRORROGAÇÃO individual —
 * mesmo padrão de snapshot sobre `executionTermDeadline` na Registration
 * (criado ou alterado; remoção não notifica); (3) LEMBRETE de vencimento —
 * job diário recorrente `ExecutionTermReminder` (Jobs\TermReminder),
 * idempotente pelo metadado privado `executionTermReminderSent`, que guarda
 * o prazo vigente já lembrado (prorrogação re-habilita o lembrete).
 *
 * Pontos de plugue declarados para as próximas tarefas:
 * - T6 (notificações): hook `entity(Registration).save:after` observando a
 *   mudança de `executionTermDeadline` para o e-mail de prorrogação.
 *   [IMPLEMENTADO nesta T6 — ver notifyDeadlineExtension]
 *
 * @see docs/reference/decisions/0020-termo-execucao-modelagem-metadados-file-group.md
 * @see docs/reference/decisions/0021-termo-execucao-bloqueio-progressao-hook-candidatos.md
 * @see docs/reference/decisions/0022-termo-execucao-upload-override-permissao-request-scoped.md
 * @see docs/rounds/R08-2026-12-termo-execucao/technical-design.md (T1, T2 e T5)
 */
class Module extends \MapasCulturais\Module
{
    /**
     * Snapshot dos metadados do termo PERSISTIDOS da Opportunity (fase
     * final), capturado no save:before para detectar, no save:after, a
     * transição que dispara a notificação de ABERTURA do prazo (T6): a
     * gravação dos metadados ocorre depois do save:after (Entity::save).
     *
     * @var array<int,array{required:bool,open:?string,close:?string}>
     */
    private static array $termConfigSnapshot = [];

    /**
     * Snapshot do executionTermDeadline PERSISTIDO, capturado no
     * save:before para detectar, no save:after, a criação/alteração que
     * dispara a notificação de PRORROGAÇÃO (T6). Mesmo padrão do snapshot
     * de dispensa da T5.
     *
     * @var array<int,?string>
     */
    private static array $deadlineSnapshot = [];

    /**
     * Snapshot do executionTermExempt PERSISTIDO, capturado no save:before
     * para detectar a transição false→true no save:after (a gravação dos
     * metadados ocorre depois do save:after — Entity::save).
     *
     * @var array<int,bool>
     */
    private static array $exemptSnapshot = [];

    /**
     * Ids das inscrições da fase final a reimportar nas fases de destino,
     * enfileirados pelos gatilhos de liberação e drenados no postFlush.
     *
     * @var array<int,int>
     */
    private static array $pendingRelease = [];

    /**
     * Arquivos do termo inseridos neste request, por id de inscrição.
     * Guardados para reanexar o owner após a reimportação: o em->clear()
     * da rotina de importação destaca TODAS as entidades do request, e o
     * jsonSerialize da resposta do upload faz refresh no owner do arquivo
     * (File::getChildren), que precisa estar managed.
     *
     * @var array<int,\MapasCulturais\Entities\File>
     */
    private static array $pendingReleaseFiles = [];

    function __construct($config = [])
    {
        $config += [
            // Gate de envio de E-MAIL do termo (T6 — RF-A36): cobre somente
            // o e-mail; a notificação interna é sempre criada (mesmo recorte
            // do precedente OpportunityAppealPhase).
            'sendMailNotification.executionTerm' => env('SEND_MAIL_EXECUTION_TERM', false),
            // Antecedência do lembrete de vencimento, em dias.
            'executionTermReminderDaysBefore' => (int) env('EXECUTION_TERM_REMINDER_DAYS_BEFORE', 3),
        ];

        parent::__construct($config);
    }

    public function _init()
    {
        $app = App::i();

        // ================= T6 (RF-A36): job diário de lembrete de vencimento =================

        // Agenda o job diário para executar à meia-noite (precedente
        // Seals\Module:17-32). Em ambientes onde a tabela job ainda não
        // existe (bootstrap de migração), o agendamento é ignorado e será
        // feito automaticamente em uma próxima inicialização.
        $app->registerJobType(new Jobs\TermReminder(Jobs\TermReminder::SLUG));
        try {
            $app->enqueueJob(
                Jobs\TermReminder::SLUG,
                [],
                'tomorrow 00:00:00',
                '1 day',
                Jobs\TermReminder::DAILY_ITERATIONS
            );
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException $e) {
            // tabela job ainda não criada (migração em andamento)
        }

        // Expõe a configuração do termo nos dados simplificados das fases
        // ($MAPAS.opportunityPhases e endpoint opportunity/phases), usados
        // pela aba "Configuração de fases" da edição da oportunidade.
        $app->hook('module(OpportunityPhases).dataCollectionPhaseData', function (&$mout_simplify) {
            $mout_simplify .= ',executionTermRequired,executionTermWindowOpen,executionTermWindowClose,executionTermBlocksProgression';
        });

        // Injeta o componente de configuração do termo na área de publicação
        // de resultados da fase final. O opportunity-phase-config-results só
        // é usado na edição da oportunidade (gestores com @control) e só é
        // renderizado para a fase final (isLastPhase).
        $app->hook('component(opportunity-phase-config-results):bottom', function () {
            /** @var \MapasCulturais\Themes\BaseV2\Theme $this */
            $this->import('execution-term-config');
            echo '<execution-term-config :phase="phase" :phases="phases"></execution-term-config>';
        });

        // Validação server-side (RF-A31): com a exigência ativa, a janela de
        // envio (abertura e fechamento) é obrigatória. Os erros dos campos de
        // data são gerados pelo should_validate dos metadados; aqui o erro é
        // anexado também ao executionTermRequired porque o PATCH_single só
        // bloqueia o salvamento por erros nos campos presentes na requisição
        // — sem isso, o autosave do toggle salvaria uma configuração inválida.
        $app->hook('entity(Opportunity).validationErrors', function (&$errors) {
            /** @var Opportunity $this */
            if (!$this->executionTermRequired) {
                return;
            }

            if (!$this->executionTermWindowOpen || !$this->executionTermWindowClose) {
                $errors['executionTermRequired'][] = i::__('Para exigir o termo de execução é obrigatório informar a abertura e o fechamento da janela de envio.');
            }
        });

        // Desativar a exigência limpa a configuração salva (RF-A31). A
        // limpeza vive no save para valer para qualquer caminho de escrita
        // (componente, API, sync de fases), não apenas para o componente Vue.
        $app->hook('entity(Opportunity).save:before', function () {
            /** @var Opportunity $this */
            if ($this->executionTermRequired) {
                return;
            }

            if ($this->executionTermWindowOpen !== null) {
                $this->executionTermWindowOpen = null;
            }

            if ($this->executionTermWindowClose !== null) {
                $this->executionTermWindowClose = null;
            }

            if ($this->executionTermBlocksProgression) {
                $this->executionTermBlocksProgression = false;
            }
        });

        // ================= QA #154/#156: a config sobrevive à recriação da fase final =================

        // A migração da plataforma "criando fases de resultado final para
        // as oportunidades existentes sem fase final" (src/mc-updates.php)
        // cria uma NOVA fase final quando o tail da cadeia não é
        // isLastPhase — ex.: cadeia estendida com fase de execução
        // (OpportunityExecution) ou prestação final (ProjectMonitoring)
        // DEPOIS da "Publicação final do resultado". A migração NÃO
        // desmarca a final anterior: ficam duas fases com isLastPhase=1
        // (bug da plataforma, mesmo recorte do #162 — registrado como
        // product-feedback, sem reescrita da mecânica de fases do core).
        // Nesse estado o getter allPhases (OpportunityPhases/Module.php)
        // descarta uma das finais (a variável $last_phase é sobrescrita a
        // cada fase com a flag) e a UI passa a exibir a final nova, vazia
        // — "a configuração do termo sumiu" para o gestor.
        //
        // Contorno no escopo da feature: ao ser INSERIDA uma nova fase
        // final numa cadeia cuja final anterior tem a exigência ativa, a
        // configuração executionTerm* (e o documento-modelo) é COPIADA
        // para a nova fase. Cópia, não movimentação: as inscrições da fase
        // anterior continuam governadas pela config dela (Term::applies
        // lê a oportunidade da própria inscrição).
        $app->hook('entity(Opportunity).insert:after', function () {
            /** @var Opportunity $this */
            Module::carryTermConfigToNewLastPhase($this);
        });

        // ================= T2 (RF-A32): envio do termo pelo proponente =================

        // Renomeação do arquivo anexado (ADR-0020, item 3): o padrão
        // `{number} - {uniqid} - {título}.{ext}` de rfc_* (core
        // Controllers/Registration.php:99-116) só cobre grupos com o prefixo
        // rfc_, então o grupo executionTerm ganha hook próprio.
        $app->hook('entity(Registration).file(executionTerm).insert:before', function () {
            /** @var \MapasCulturais\Entities\File $this */
            $finfo = pathinfo($this->name);
            $hash = uniqid();

            $this->name = "{$this->owner->number} - {$hash} - termo-execucao.{$finfo['extension']}";
            $tmp_file = $this->tmpFile;
            $tmp_file['name'] = $this->name;
            $this->tmpFile = $tmp_file;
        });

        // Override de permissão MÍNIMO e request-scoped (ADR-0022, item 2):
        // retorna true exclusivamente quando existe grant ativo para esta
        // inscrição e este usuário — setado pelo hook de rota abaixo, só
        // durante o request de upload já validado. Fora dele, o resultado
        // nativo (false para inscrição fora de rascunho) é preservado.
        $app->hook('entity(Registration).canUser(modify)', function ($user, &$result) {
            /** @var Registration $this */
            if ($result) {
                return;
            }

            if (UploadGrant::isAllowed($this->id, $user)) {
                $result = true;
            }
        });

        // Guarda de rota do upload (ADR-0022, item 1) — prioridade 0 (alta),
        // antes do hook default do controller que registra os grupos rfc_*.
        // Valida, nesta ordem: (a) grupo executionTerm; (b) exigência ativa +
        // selecionada; (c) usuário é o dono SEM permissão nativa (gestores com
        // @control seguem o caminho normal); (d) prazo vigente aberto.
        $app->hook('POST(registration.upload):before', function () use ($app) {
            /** @var \MapasCulturais\Controllers\Registration $this */

            // (a) O grupo do upload é o do termo (a chave do $_FILES é o grupo)
            if (empty($_FILES) || !isset($_FILES[Term::GROUP])) {
                return;
            }

            $registration = $this->getRequestedEntity();
            if (!$registration || !$registration->id) {
                return;
            }

            // (b) Sem exigência ativa ou não selecionada, o fluxo nativo
            // responde (grupo não registrado na inscrição é ignorado / 403 genérico)
            if (!Term::applies($registration)) {
                return;
            }

            $user = $app->user;
            if ($user->is('guest')) {
                return; // o requireAuthentication do POST_upload responde 401
            }

            // (c) Com permissão nativa de modify (gestor com @control etc.), o
            // caminho é o padrão do subsistema, sem override.
            if ($registration->canUser('modify', $user)) {
                return;
            }

            // O grant só é concedido ao dono da inscrição; demais usuários
            // seguem para a negação nativa (403 genérico do core).
            $owner = $registration->owner;
            $profile = $user->profile;
            if (!$owner || !$profile || $owner->id !== $profile->id) {
                return;
            }

            // (d) Bloqueio por prazo no hook de rota (ADR-0022, item 3): aqui
            // é possível responder 403 com a mensagem de domínio — uma exceção
            // no insert:before cairia dentro do $file->save() como erro 500.
            if (!Term::isWindowOpen($registration)) {
                $open = Term::windowOpen($registration);
                $deadline = Term::deadline($registration);

                if ($open && new \DateTime() < $open) {
                    $message = sprintf(i::__('A janela de envio do termo de execução ainda não abriu. O envio poderá ser feito a partir de %s.'), $open->format('d/m/Y H:i'));
                } else {
                    $message = sprintf(i::__('O prazo para envio do termo de execução encerrou em %s.'), $deadline ? $deadline->format('d/m/Y H:i') : '');
                }

                $this->errorJson($message, 403);
            }

            // Com CACHE_PERMISSIONS ativo, um "false" cacheado de canUser(modify)
            // impediria o hook acima de rodar durante o $file->save(); e o "true"
            // resultante não pode permanecer cacheado além deste request (vazaria
            // para PUT/edição). Limpa antes de conceder e de novo ao fim do request.
            $registration->clearPermissionCache();
            register_shutdown_function(fn () => $registration->clearPermissionCache());

            UploadGrant::allow($registration->id, $user->id);
        }, 0);

        // Injeta o bloco do termo na TIMELINE de fases da aba
        // "Acompanhamento" da inscrição (BaseV2), dentro do item da fase
        // final ("Publicação final do resultado") — mesmo ponto de injeção
        // do bloco "Fase de Execução: Abrir novo pedido" do
        // OpportunityExecution (component(opportunity-phases-timeline).item:end).
        // O v-if="item.isLastPhase" posiciona o bloco no item da fase final;
        // o gate server-side (Term::context retorna null) garante que o bloco
        // só exista quando a exigência se aplica à inscrição da fase final
        // correspondente (regra de desseleção, dispensa e não selecionada).
        $app->hook('component(opportunity-phases-timeline).item:end', function () {
            /** @var \MapasCulturais\Themes\BaseV2\Theme $this */
            Module::renderTermBlock($this);
        });

        // ================= T4 (RF-A34): prazo individual e dispensa manual =================

        // Metadados do termo no @select da lista de inscritos da FASE FINAL:
        // a linha exibe o prazo individual vigente / a dispensa e alimenta o
        // modal de ações (execution-term-actions). Mesmo gate da coluna
        // (exigência ativa + gestor @control — a presença do contexto no
        // $MAPAS.config.executionTermActions é o gate da coluna).
        //
        // T3 (RF-A33): a mesma checagem expõe as chaves VIRTUAIS
        // executionTermStatus / executionTermFile — o parse do @select aceita
        // chaves desconhecidas (o processEntities as preenche com null) e o
        // hook ApiQuery(registration).findResult abaixo as computa em lote
        // (precedente OpportunityAppealPhase\Module.php:141-144).
        //
        // QA (#156/#157): o init.php da tabela aplica este hook com
        // $app->applyHook — SEM binding (Hooks::apply não religa o callback):
        // aqui $this é a instância do Module (não o tema) e
        // Module->controller é sempre null, então isTermActionsContext($this)
        // nunca era verdadeiro e as chaves virtuais nunca entravam no
        // @select — o findResult saía sem o enrich e a coluna caía no
        // fallback amarelo para TODAS as linhas. O tema corrente é resolvido
        // por $app->view (precedente OpportunityPhases/Module.php:69).
        $app->hook('component(opportunity-registrations-table).additionalHeaders', function (&$default_headers, &$default_select, &$available_fields) use ($app) {
            if (Module::isTermActionsContext($app->view)) {
                $default_select .= ',executionTermDeadline,executionTermExempt,executionTermStatus,executionTermFile';
            }
        });

        // T3 (RF-A33): status derivado do termo + dados do arquivo para
        // download individual, computados na lista de inscritos. Só atua
        // quando o @select pede as chaves virtuais (a tabela da fase final
        // com exigência ativa + gestor @control — mesma defesa do padrão F4).
        $app->hook('ApiQuery(registration).findResult', function (&$result) {
            Module::enrichExecutionTermColumns($result);
        });

        // O modal de ações do gestor (execution-term-actions) é renderizado
        // uma única vez na view opportunity/registrations.php e aberto por
        // evento global pela coluna da tabela — mesmo padrão do CA-21 (R06).
        // Não existe hook genérico template(controller.action):before-end,
        // então a view é editada diretamente (precedente R06).

        // ================= T5 (RF-A35): bloqueio de progressão (ADR-0021) =================

        // (1-2) Filtro de candidatos à importação entre fases: remove as
        // inscrições bloqueadas (selecionada na fase final + exigência e
        // bloqueio ativos + sem arquivo + sem dispensa). A consulta é em
        // lote (Term::filterBlockedCandidates); com o checkbox de bloqueio
        // desligado, a lista passa intacta e o fluxo atual fica 100% intacto.
        // R3: removeOrphanRegistrations NÃO é tocado — inscrições já
        // importadas antes da exigência permanecem nas fases de destino.
        $app->hook('OpportunityPhases.importPreviousPhaseRegistrations.candidates', function (&$candidates, $target_phase, $previous_phase) {
            $candidates = Term::filterBlockedCandidates($candidates, $previous_phase);
        });

        // (4) Guarda do pedido de execução — prioridade 0 (alta), antes do
        // handler do OpportunityExecution (registrado com a prioridade
        // default 10). Só responde quando a inscrição está bloqueada; caso
        // contrário devolve o fluxo ao handler nativo sem nenhuma mudança.
        $app->hook('POST(opportunity.createExecutionRequest)', function () use ($app) {
            /** @var \MapasCulturais\Controllers\Opportunity $this */
            if ($app->user->is('guest')) {
                return;
            }

            $registration_id = (int) ($this->data['registration_id'] ?? 0);
            if (!$registration_id) {
                return;
            }

            $registration = $app->repo('Registration')->find($registration_id);
            if (!$registration) {
                return;
            }

            if (Term::isBlocked($registration)) {
                $this->errorJson(i::__('Esta inscrição está com o termo de execução pendente. Envie o termo assinado (ou aguarde a dispensa do gestor) para dar entrada no pedido de execução.'), 403);
            }
        }, 0);

        // (5) Liberação automática — envio do termo: o insert do arquivo
        // acontece no meio do flush do Doctrine (File::_postPersist), então
        // a reimportação é apenas enfileirada aqui e executada no postFlush
        // (PostFlushReleaseListener) — em->clear() da importação não pode
        // rodar durante o commit.
        $app->hook('entity(Registration).file(executionTerm).insert:after', function () {
            /** @var \MapasCulturais\Entities\File $this */
            if ($this->owner instanceof Registration) {
                Module::queueRelease($this->owner, $this);
            }
        });

        // (5) Liberação automática — dispensa manual: o save:before captura
        // o valor PERSISTIDO de executionTermExempt e o save:after detecta a
        // transição false→true (a gravação dos metadados ocorre depois do
        // save:after, então a comparação usa o snapshot, não o banco).
        $app->hook('entity(Registration).save:before', function () {
            /** @var Registration $this */
            Module::captureExemptionSnapshot($this);
        });

        $app->hook('entity(Registration).save:after', function () {
            /** @var Registration $this */
            Module::releaseOnExemption($this);
        });

        // ================= T6 (RF-A36): gatilhos de notificação =================

        // (1) ABERTURA do prazo: par save:before/save:after na Opportunity
        // da fase final. O snapshot dos valores PERSISTIDOS (a gravação dos
        // metadados ocorre depois do save:after) permite notificar só na
        // TRANSIÇÃO — configuração completada ou janela alterada — sem spam
        // nos salvamentos seguintes com os mesmos valores (idempotência).
        $app->hook('entity(Opportunity).save:before', function () {
            /** @var Opportunity $this */
            Module::captureTermConfigSnapshot($this);
        });

        $app->hook('entity(Opportunity).save:after', function () {
            /** @var Opportunity $this */
            Module::notifyOpeningOnTransition($this);
        });

        // (2) PRORROGAÇÃO individual: par save:before/save:after na
        // Registration observando o executionTermDeadline — criado ou
        // alterado notifica; removido não (mesmo padrão de snapshot da T5).
        $app->hook('entity(Registration).save:before', function () {
            /** @var Registration $this */
            Module::captureDeadlineSnapshot($this);
        });

        $app->hook('entity(Registration).save:after', function () {
            /** @var Registration $this */
            Module::notifyDeadlineExtension($this);
        });

        // (3) LEMBRETE de vencimento: job diário Jobs\TermReminder,
        // registrado e agendado no início do _init.
    }

    /**
     * Enrich da lista de inscritos (T3 — RF-A33): preenche as chaves
     * virtuais `executionTermStatus` (draft/pending/missed — ADR-0020, item
     * 1: derivado, não persistido) e `executionTermFile` (download
     * individual por file/privateFile), computadas EM LOTE por
     * Term::listData (sem N+1). Não-op quando o @select não pede as chaves.
     *
     * @param array<int, array<string, mixed>> $result
     */
    public static function enrichExecutionTermColumns(array &$result): void
    {
        if (!$result) {
            return;
        }

        $first = reset($result);
        if (!is_array($first) || (!array_key_exists('executionTermStatus', $first) && !array_key_exists('executionTermFile', $first))) {
            return;
        }

        $registration_ids = [];
        foreach ($result as $row) {
            if (!empty($row['id'])) {
                $registration_ids[] = (int) $row['id'];
            }
        }

        $list_data = Term::listData($registration_ids);

        foreach ($result as &$row) {
            $id = (int) ($row['id'] ?? 0);
            $data = $list_data[$id] ?? ['status' => null, 'file' => null];

            $row['executionTermStatus'] = $data['status'];
            $row['executionTermFile'] = $data['file'];
        }
    }

    /**
     * Contexto elegível às ações do gestor sobre o termo (T4): a entidade
     * em contexto é a fase final, com a exigência ativa, e o usuário tem
     * `@control` nela. Usado pelo hook do @select da tabela e pelo init do
     * componente execution-term-actions (gate da coluna e do modal — o
     * servidor recheca `@control` em cada ação do controller).
     *
     * O tema pode ser informado explicitamente (init.php de componentes,
     * onde $this é o tema); sem parâmetro, resolve o tema corrente por
     * App::i()->view — o hook additionalHeaders é aplicado SEM binding
     * (ver o hook no _init).
     */
    public static function isTermActionsContext($theme = null): bool
    {
        $theme = $theme ?: App::i()->view;

        $requested_entity = $theme?->controller->requestedEntity ?? null;
        $opportunity = $requested_entity ? $theme->getOpportunityFromEntity($requested_entity) : null;

        return $opportunity instanceof Opportunity
            && $opportunity->isLastPhase
            && (bool) $opportunity->executionTermRequired
            && $opportunity->canUser('@control');
    }

    // ================= QA #154/#156: cópia da config para a nova fase final =================

    /**
     * Copia a configuração do termo (metadados executionTerm* + documento-
     * modelo) da fase final anterior para uma NOVA fase final inserida na
     * mesma cadeia — contorno do isLastPhase duplo gerado pela migração da
     * plataforma (ver o hook entity(Opportunity).insert:after no _init).
     *
     * Não-op quando:
     * - a entidade inserida não é uma fase (sem parent) ou não é final;
     * - a nova fase já tem config própria (ex.: importação de oportunidade
     *   com os metadados no payload);
     * - a cadeia não tem final anterior com a exigência ativa (fluxo normal
     *   de criação de oportunidade: a final auto-criada nasce sem config).
     */
    public static function carryTermConfigToNewLastPhase(Opportunity $new_phase): void
    {
        if (!$new_phase->id || !$new_phase->parent || !$new_phase->isLastPhase) {
            return;
        }

        if ($new_phase->executionTermRequired || $new_phase->executionTermWindowOpen || $new_phase->executionTermWindowClose) {
            return;
        }

        $app = App::i();
        $first_phase = $new_phase->firstPhase;

        if (!$first_phase || !$first_phase->id) {
            return;
        }

        // Fase final anterior da cadeia com a exigência ativa (a mais
        // recente). Consulta direta ao banco: o getter allPhases DESCARTA
        // fases no estado de isLastPhase duplo (a variável $last_phase é
        // sobrescrita a cada fase com a flag), então não pode ser usado
        // para localizar a origem da configuração.
        $source_id = $app->conn->fetchOne(
            "SELECT m.object_id
               FROM opportunity_meta m
               JOIN opportunity o ON o.id = m.object_id
              WHERE m.key = 'executionTermRequired' AND m.value = '1'
                AND o.parent_id = :parent AND o.id <> :current AND o.status > -10
              ORDER BY m.object_id DESC
              LIMIT 1",
            ['parent' => $first_phase->id, 'current' => $new_phase->id]
        );

        if (!$source_id || !($source = $app->repo('Opportunity')->find((int) $source_id))) {
            return;
        }

        $new_phase->executionTermRequired = true;
        $new_phase->executionTermWindowOpen = $source->executionTermWindowOpen;
        $new_phase->executionTermWindowClose = $source->executionTermWindowClose;
        $new_phase->executionTermBlocksProgression = (bool) $source->executionTermBlocksProgression;

        self::carryModelFile($source, $new_phase);

        // save() (não saveMetadata): a gravação passa pelo ciclo de domínio
        // — revisão de auditoria e os gatilhos de notificação da T6, que
        // são no-op aqui (a fase recém-criada não tem inscrições).
        $new_phase->save(true);

        $app->log->info("ExecutionTerm: configuração do termo copiada da fase {$source->id} para a nova fase final {$new_phase->id} (oportunidade {$first_phase->id}).");
    }

    /**
     * Copia o documento-modelo (file group executionTermModel) da fase de
     * origem para o destino. O storage faz rename() do tmp_name no save,
     * então a cópia passa por um arquivo temporário — o original da fase de
     * origem é preservado.
     */
    private static function carryModelFile(Opportunity $source, Opportunity $target): void
    {
        // Consulta direta ao repositório (não $source->getFile()): quando a
        // origem já está no identity map com a coleção __files inicializada
        // (ex.: acabou de ser salva no mesmo processo), o getFile itera a
        // coleção em memória e não enxerga arquivos anexados depois.
        $model = App::i()->repo($source->getFileClassName())->findOneBy([
            'owner' => $source,
            'group' => 'executionTermModel',
        ]);

        if (!$model) {
            return;
        }

        $path = $model->path;

        if (!$path || !is_file($path)) {
            return;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'execution-term-model_');

        if ($tmp === false || !copy($path, $tmp)) {
            return;
        }

        // Preserva a extensão no tmp: o tipo/validação do arquivo derivam
        // do nome no storage.
        $extension = pathinfo($model->name, PATHINFO_EXTENSION);
        if ($extension) {
            $tmp_with_extension = "{$tmp}.{$extension}";
            rename($tmp, $tmp_with_extension);
            $tmp = $tmp_with_extension;
        }

        $file_class = $target->getFileClassName();
        $file = new $file_class([
            'error' => UPLOAD_ERR_OK,
            'name' => $model->name,
            'type' => $model->mimeType,
            'tmp_name' => $tmp,
            'size' => filesize($tmp) ?: 0,
        ]);

        $file->owner = $target;
        $file->group = 'executionTermModel';
        $file->description = $model->description;
        $file->save(true);
    }

    /**
     * Renderiza o bloco "Termo de execução" na timeline de fases da aba
     * Acompanhamento da inscrição (RF-A32 + retrabalho QA #155), no item da
     * fase final. A inscrição exibida na tela é a da primeira fase; o termo
     * é anexado na inscrição da fase final correspondente.
     *
     * O componente só é emitido quando a exigência se aplica (Term::context
     * não nulo) e a página em contexto é a da inscrição — nas demais telas
     * que usam a timeline (ex.: single da oportunidade), o hook é não-op.
     */
    public static function renderTermBlock($theme): void
    {
        $registration = $theme->controller->requestedEntity ?? null;

        if (!$registration instanceof Registration) {
            return;
        }

        $term_registration = Term::lastPhaseRegistration($registration);

        if (!$term_registration || !($context = Term::context($term_registration))) {
            return;
        }

        $theme->jsObject['executionTerm'] = $context;
        $theme->import('execution-term');
        echo '<execution-term v-if="item.isLastPhase"></execution-term>';
    }

    // ================= T5 (RF-A35): liberação automática (ADR-0021, item 5) =================

    /**
     * Captura, no save:before, o valor PERSISTIDO de executionTermExempt
     * para a detecção da transição false→true no save:after. Só consulta o
     * banco quando o valor NOVO é "dispensado" — nos demais salvamentos
     * (caminho quente) não há transição possível e nada é consultado.
     */
    public static function captureExemptionSnapshot(Registration $registration): void
    {
        $id = (int) $registration->id;
        if (!$id || !$registration->executionTermExempt) {
            return;
        }

        $value = App::i()->conn->fetchOne(
            "SELECT value FROM registration_meta WHERE object_id = :id AND key = 'executionTermExempt'",
            ['id' => $id]
        );

        self::$exemptSnapshot[$id] = $value === '1';
    }

    /**
     * No save:after, detecta a transição executionTermExempt false→true
     * (dispensa manual) e enfileira a reimportação da inscrição nas fases
     * de destino.
     */
    public static function releaseOnExemption(Registration $registration): void
    {
        $id = (int) $registration->id;
        if (!$id || !array_key_exists($id, self::$exemptSnapshot)) {
            return;
        }

        $was_exempt = self::$exemptSnapshot[$id];
        unset(self::$exemptSnapshot[$id]);

        if ($was_exempt || !$registration->executionTermExempt) {
            return; // não é transição false→true
        }

        self::queueRelease($registration);
    }

    /**
     * Enfileira a inscrição (da fase final) para reimportação no postFlush.
     * Não-op quando o bloqueio de progressão não está ativo na fase final
     * (checkbox desligado → comportamento atual 100% intacto).
     */
    public static function queueRelease(Registration $registration, ?\MapasCulturais\Entities\File $file = null): void
    {
        if (!Term::blocksProgression($registration->opportunity)) {
            return;
        }

        $id = (int) $registration->id;
        self::$pendingRelease[$id] = $id;

        if ($file) {
            self::$pendingReleaseFiles[$id] = $file;
        }

        self::ensurePostFlushListener();
    }

    /**
     * Registra o ouvinte de postFlush no EntityManager corrente (uma vez
     * por EntityManager — o App::reset() dos testes pode recriá-lo).
     */
    private static function ensurePostFlushListener(): void
    {
        $event_manager = App::i()->em->getEventManager();

        foreach ($event_manager->getListeners('postFlush') as $listener) {
            if ($listener instanceof PostFlushReleaseListener) {
                return;
            }
        }

        $event_manager->addEventListener(['postFlush'], new PostFlushReleaseListener());
    }

    /**
     * Drena a fila de liberações no postFlush (chamado pelo
     * PostFlushReleaseListener). A fila é esvaziada ANTES de processar: o
     * flush disparado pela reimportação dispara um novo postFlush, que
     * encontraria a fila ainda cheia (reentrância).
     */
    public static function processPendingReleases(): void
    {
        if (!self::$pendingRelease) {
            return;
        }

        $registration_ids = self::$pendingRelease;
        self::$pendingRelease = [];

        $app = App::i();

        // A liberação pode ser disparada pelo proponente (upload) — sem
        // @control na fase. A importação exige checkPermission('@control'),
        // então o access control é desligado apenas para a reimportação
        // (mesmo padrão da rotina de sync e de TermActions::saveRegistration).
        $app->disableAccessControl();
        try {
            foreach ($registration_ids as $registration_id) {
                $registration = $app->repo('Registration')->find($registration_id);

                if ($registration) {
                    self::releaseRegistration($registration);
                }

                // Reanexa o owner do arquivo recém-enviado, destacado pelo
                // em->clear() da importação (ver $pendingReleaseFiles).
                $file = self::$pendingReleaseFiles[$registration_id] ?? null;
                unset(self::$pendingReleaseFiles[$registration_id]);

                if ($file && ($owner = $file->owner) && !$app->em->contains($owner)) {
                    $file->owner = $app->repo('Registration')->find($owner->id);
                }
            }
        } finally {
            $app->enableAccessControl();
        }
    }

    /**
     * Reimporta a inscrição recém-liberada em cada fase de destino
     * aplicável JÁ existente (prestação final / fases de acompanhamento
     * posteriores à fase final). A importação é idempotente (dedup por
     * número). Para a fase de execução não há o que reimportar — a entrada
     * é por pedido e a guarda do createExecutionRequest deixa de rejeitar.
     *
     * Falhas por fase são logadas sem abortar a ação de origem (o upload
     * do termo ou a dispensa não podem falhar por causa da reimportação).
     */
    public static function releaseRegistration(Registration $registration): void
    {
        $app = App::i();
        $last_phase = $registration->opportunity;

        if (!$last_phase || !$last_phase->isLastPhase) {
            return;
        }

        foreach (self::getDownstreamReportingPhases($last_phase) as $phase) {
            try {
                $phase->importPreviousPhaseRegistrations(false, [$registration]);
            } catch (\Throwable $e) {
                $app->log->warning("ExecutionTerm: falha na reimportação automática da inscrição {$registration->number} na fase '{$phase->name}' ({$phase->id}): {$e->getMessage()}");
            }
        }
    }

    /**
     * Fases de acompanhamento/prestação posteriores à fase final
     * (isReportingPhase = '1' — cobre também a prestação final, pois
     * isFinalReportingPhase é sempre gravado junto com isReportingPhase,
     * ProjectMonitoring/Controller.php:23-24).
     *
     * Consulta própria em vez de OpportunityPhases\Module::getDownstreamMainPhases:
     * o encadeamento nextPhase NÃO alcança as fases de prestação a partir da
     * fase final — o getter entity(Opportunity).get(lastPhase) usa
     * `return $this` (OpportunityPhases/Module.php:1115-1117) em vez de
     * atribuir $value, e o retorno é descartado pelo sistema de hooks (o
     * valor trafega por referência). Com o $last_phase interno null, a
     * condição `o.id <> :lastPhase` do getter nextPhase zera o resultado.
     * Comportamento pré-existente, fora do escopo da T5 (corrigir
     * alteraria a cascata de sync entre fases).
     *
     * @return Opportunity[]
     */
    private static function getDownstreamReportingPhases(Opportunity $last_phase): array
    {
        $app = App::i();

        return $app->em->createQuery("
                SELECT o FROM MapasCulturais\Entities\Opportunity o
                JOIN o.__metadata mr WITH mr.key = 'isReportingPhase' AND mr.value = '1'
                WHERE o.parent = :parent AND o.id > :last_phase AND o.status > -10
                ORDER BY o.id ASC")
            ->setParameters([
                'parent' => $last_phase->firstPhase,
                'last_phase' => $last_phase,
            ])
            ->getResult();
    }

    // ================= T6 (RF-A36): gatilhos de notificação =================

    /**
     * Captura, no save:before, os valores PERSISTIDOS dos metadados de
     * configuração do termo na fase final, para a detecção da transição de
     * abertura no save:after. Só consulta o banco quando a exigência está
     * ativa NO VALOR NOVO — nos demais salvamentos (caminho quente) não há
     * abertura possível e nada é consultado.
     */
    public static function captureTermConfigSnapshot(Opportunity $opportunity): void
    {
        $id = (int) $opportunity->id;
        if (!$id || !$opportunity->executionTermRequired) {
            return;
        }

        $rows = App::i()->conn->fetchAllKeyValue(
            "SELECT key, value FROM opportunity_meta WHERE object_id = :id AND key IN ('executionTermRequired', 'executionTermWindowOpen', 'executionTermWindowClose')",
            ['id' => $id]
        );

        self::$termConfigSnapshot[$id] = [
            'required' => ($rows['executionTermRequired'] ?? null) === '1',
            'open' => $rows['executionTermWindowOpen'] ?? null,
            'close' => $rows['executionTermWindowClose'] ?? null,
        ];
    }

    /**
     * No save:after, dispara a notificação de ABERTURA do prazo (T6) só na
     * TRANSIÇÃO: a configuração ficou completa neste salvamento (exigência
     * ativa + janela com abertura e fechamento) e o estado persistido era
     * incompleto ou tinha janela diferente. Re-salvar com os mesmos valores
     * não re-notifica (idempotência obrigatória — anti-spam).
     */
    public static function notifyOpeningOnTransition(Opportunity $opportunity): void
    {
        $id = (int) $opportunity->id;
        if (!$id || !array_key_exists($id, self::$termConfigSnapshot)) {
            return;
        }

        $old = self::$termConfigSnapshot[$id];
        unset(self::$termConfigSnapshot[$id]);

        if (!$opportunity->isLastPhase || !$opportunity->executionTermRequired) {
            return;
        }

        $new_open = $opportunity->executionTermWindowOpen;
        $new_close = $opportunity->executionTermWindowClose;

        // Configuração incompleta (sem janela): nada a notificar — a T1 já
        // impede a gravação inválida pela validação, mas o save direto pode
        // passar; a abertura será notificada no salvamento que completar.
        if (!$new_open || !$new_close) {
            return;
        }

        $new_open_string = self::dateTimeString($new_open);
        $new_close_string = self::dateTimeString($new_close);

        $was_configured = $old['required'] && $old['open'] && $old['close'];
        $same_window = $was_configured
            && $old['open'] === $new_open_string
            && $old['close'] === $new_close_string;

        if ($same_window) {
            return;
        }

        TermNotifier::notifyOpening($opportunity);
    }

    /**
     * Captura, no save:before, o valor PERSISTIDO de executionTermDeadline
     * para detectar a criação/alteração no save:after. Só consulta o banco
     * quando o valor NOVO é preenchido — a remoção não notifica e os demais
     * salvamentos (caminho quente) não consultam nada.
     */
    public static function captureDeadlineSnapshot(Registration $registration): void
    {
        $id = (int) $registration->id;
        if (!$id || !$registration->executionTermDeadline) {
            return;
        }

        $value = App::i()->conn->fetchOne(
            "SELECT value FROM registration_meta WHERE object_id = :id AND key = 'executionTermDeadline'",
            ['id' => $id]
        );

        self::$deadlineSnapshot[$id] = $value === false ? null : (string) $value;
    }

    /**
     * No save:after, detecta a criação/alteração do executionTermDeadline
     * (prorrogação individual — T6) e notifica o proponente. Remoção (valor
     * novo nulo) e regravação do mesmo valor não notificam.
     */
    public static function notifyDeadlineExtension(Registration $registration): void
    {
        $id = (int) $registration->id;
        if (!$id || !array_key_exists($id, self::$deadlineSnapshot)) {
            return;
        }

        $old = self::$deadlineSnapshot[$id];
        unset(self::$deadlineSnapshot[$id]);

        $new = $registration->executionTermDeadline;
        if (!$new) {
            return; // remoção do prazo individual não notifica
        }

        if ($old === self::dateTimeString($new)) {
            return; // sem mudança efetiva
        }

        TermNotifier::notifyExtension($registration);
    }

    /**
     * Normaliza um valor de data/hora para a comparação com o persistido
     * (os metadados datetime do módulo são gravados como 'Y-m-d H:i:s').
     */
    private static function dateTimeString($value): ?string
    {
        if ($value instanceof \DateTime) {
            return $value->format('Y-m-d H:i:s');
        }

        return $value ? (new \DateTime((string) $value))->format('Y-m-d H:i:s') : null;
    }

    public function register()
    {
        $app = App::i();

        // Documento-modelo do termo: arquivo único e PÚBLICO — o proponente
        // precisa baixá-lo e não possui viewPrivateFiles na oportunidade
        // (ADR-0020, item 4). Apenas PDF (QA #154/#155).
        $app->registerFileGroup('opportunity', new Definitions\FileGroup(
            'executionTermModel',
            ['^application/pdf$'],
            i::__('Tipo de arquivo não suportado. Envie apenas arquivo em PDF.'),
            true,   // unique — um novo upload substitui o modelo anterior
            null,
            false   // público
        ));

        // Termo assinado anexado pelo proponente na inscrição: arquivo único
        // e PRIVADO — acesso restrito ao dono da inscrição e a gestores com
        // @control (ADR-0020, item 2). O grupo unique dá a substituição
        // automática do arquivo dentro do prazo (ControllerUploads.php:185-193).
        // Apenas PDF (QA #154/#155).
        $app->registerFileGroup('registration', new Definitions\FileGroup(
            Term::GROUP,
            ['^application/pdf$'],
            i::__('Tipo de arquivo não suportado. Envie apenas arquivo em PDF.'),
            true,   // unique — um novo upload substitui o termo anterior
            null,
            true    // privado
        ));

        $this->registerOpportunityMetadata('executionTermRequired', [
            'label' => i::__('Exigir termo de execução assinado'),
            'type' => 'checkbox',
            'default' => false,
            'private' => false,
            'serialize' => [self::class, 'serializeCheckbox'],
            'unserialize' => [self::class, 'unserializeCheckbox'],
        ]);

        $this->registerOpportunityMetadata('executionTermWindowOpen', [
            'label' => i::__('Abertura da janela de envio do termo'),
            'type' => 'datetime',
            'private' => false,
            'serialize' => [self::class, 'serializeDateTime'],
            'unserialize' => [self::class, 'unserializeDateTime'],
            'should_validate' => function ($entity, $value) {
                if ($entity->executionTermRequired) {
                    return i::__('Informe a data e hora de abertura da janela de envio do termo.');
                }

                return false;
            },
        ]);

        $this->registerOpportunityMetadata('executionTermWindowClose', [
            'label' => i::__('Fechamento da janela de envio do termo'),
            'type' => 'datetime',
            'private' => false,
            'serialize' => [self::class, 'serializeDateTime'],
            'unserialize' => [self::class, 'unserializeDateTime'],
            'should_validate' => function ($entity, $value) {
                if ($entity->executionTermRequired) {
                    return i::__('Informe a data e hora de fechamento da janela de envio do termo.');
                }

                return false;
            },
        ]);

        $this->registerOpportunityMetadata('executionTermBlocksProgression', [
            'label' => i::__('Impedir que a inscrição sem termo siga para a execução/prestação final'),
            'type' => 'checkbox',
            'default' => false,
            'private' => false,
            'serialize' => [self::class, 'serializeCheckbox'],
            'unserialize' => [self::class, 'unserializeCheckbox'],
        ]);

        // ================= T4 (RF-A34): prazo individual e dispensa manual =================

        // Ações do gestor (prorrogar prazo / dispensar / remover dispensa),
        // com @control checado server-side em cada ação — decisão de endpoint
        // documentada no docblock do controller (o PATCH genérico da API de
        // registration abriria a escrita desses metadados ao proponente).
        $app->registerController('executionTerm', Controllers\TermActions::class);

        // Prazo INDIVIDUAL de envio do termo (ADR-0020): prevalece sobre o
        // global da fase (executionTermWindowClose) na leitura de
        // Term::deadline(). Privado: visível na API somente ao dono da
        // inscrição e a gestores com @control (viewPrivateData).
        $this->registerRegistrationMetadata('executionTermDeadline', [
            'label' => i::__('Prazo individual de envio do termo de execução'),
            'type' => 'datetime',
            'private' => true,
            'serialize' => [self::class, 'serializeDateTime'],
            'unserialize' => [self::class, 'unserializeDateTime'],
        ]);

        // Dispensa manual da exigência (ADR-0020): remove a pendência e
        // libera a progressão (Term::applies() retorna false). Privado.
        $this->registerRegistrationMetadata('executionTermExempt', [
            'label' => i::__('Dispensado da exigência do termo de execução'),
            'type' => 'checkbox',
            'private' => true,
            'serialize' => [self::class, 'serializeCheckbox'],
            'unserialize' => [self::class, 'unserializeCheckbox'],
        ]);

        // ================= T6 (RF-A36): flag de idempotência do lembrete =================

        // Guarda O PRAZO VIGENTE para o qual o lembrete de vencimento já foi
        // enviado (não um booleano): uma prorrogação posterior muda o prazo
        // vigente e re-habilita o lembrete, sem reset de flag. Gravado pelo
        // job Jobs\TermReminder via saveMetadata (sem ciclo de domínio).
        $this->registerRegistrationMetadata('executionTermReminderSent', [
            'label' => i::__('Lembrete do prazo do termo de execução enviado para o prazo'),
            'type' => 'datetime',
            'private' => true,
            'serialize' => [self::class, 'serializeDateTime'],
            'unserialize' => [self::class, 'unserializeDateTime'],
        ]);
    }

    /**
     * Armazena checkbox como '1'/'0' (o tipo checkbox não tem serializador
     * padrão e o false viraria string vazia, indistinguível de ausência).
     */
    public static function serializeCheckbox($value)
    {
        if (is_null($value)) {
            return null;
        }

        return $value ? '1' : '0';
    }

    public static function unserializeCheckbox($value)
    {
        if (is_null($value) || $value === '') {
            return null;
        }

        return $value === true || $value === 1 || $value === '1';
    }

    /**
     * O tipo é registrado como 'datetime' (minúsculo) para o round-trip do
     * SDK JS (McDate no populate e no data()); os serializadores garantem
     * DateTime no lado PHP e string 'Y-m-d H:i:s' no banco.
     */
    public static function serializeDateTime($value)
    {
        if (is_null($value) || $value === '') {
            return null;
        }

        if ($value instanceof \DateTime) {
            return $value->format('Y-m-d H:i:s');
        }

        return (new \DateTime((string) $value))->format('Y-m-d H:i:s');
    }

    public static function unserializeDateTime($value)
    {
        return $value ? new \DateTime($value) : null;
    }
}
