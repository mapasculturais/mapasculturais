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
 * arquivo no insert e o cartão na aba "Acompanhamento" da inscrição com
 * modelo, prazo vigente, status derivado e upload de um arquivo.
 *
 * T4 (RF-A34): prazo individual e dispensa manual pelo gestor — metadados
 * privados `executionTermDeadline` (datetime) e `executionTermExempt`
 * (checkbox) na Registration, controller próprio com ações que exigem
 * `@control` na fase final (extendDeadline / exempt / removeExemption),
 * coluna "Termo de execução" na lista de inscritos da fase final (slot na
 * opportunity-registrations-table + modal execution-term-actions por
 * evento global). Gravação por Entity::save() → EntityRevision (auditoria).
 *
 * Pontos de plugue declarados para as próximas tarefas:
 * - T5 (bloqueio/liberação de progressão): hook `entity(Registration).save:after`
 *   observando a transição de `executionTermExempt` (e o insert do arquivo,
 *   já coberto em T2) para reimportar a inscrição nas fases destino;
 * - T6 (notificações): mesmo hook observando a mudança de
 *   `executionTermDeadline` para o e-mail de prorrogação.
 *
 * @see docs/reference/decisions/0020-termo-execucao-modelagem-metadados-file-group.md
 * @see docs/reference/decisions/0022-termo-execucao-upload-override-permissao-request-scoped.md
 * @see docs/rounds/R08-2026-12-termo-execucao/technical-design.md (T1 e T2)
 */
class Module extends \MapasCulturais\Module
{
    public function _init()
    {
        $app = App::i();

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

        // Injeta o cartão do termo na aba "Acompanhamento" da tela da
        // inscrição (BaseV2), só quando a exigência se aplica à inscrição da
        // fase final correspondente (Term::context retorna null caso
        // contrário — regra de desseleção e não selecionada).
        $app->hook('template(registration.view.registration-acompanhamento-tab):end,template(registration.single.registration-acompanhamento-tab):end', function ($registration) {
            /** @var \MapasCulturais\Themes\BaseV2\Theme $this */
            Module::renderTermCard($this, $registration);
        });

        // ================= T4 (RF-A34): prazo individual e dispensa manual =================

        // Metadados do termo no @select da lista de inscritos da FASE FINAL:
        // a linha exibe o prazo individual vigente / a dispensa e alimenta o
        // modal de ações (execution-term-actions). Mesmo gate da coluna
        // (exigência ativa + gestor @control — a presença do contexto no
        // $MAPAS.config.executionTermActions é o gate da coluna).
        $app->hook('component(opportunity-registrations-table).additionalHeaders', function (&$default_headers, &$default_select, &$available_fields) {
            /** @var \MapasCulturais\Themes\BaseV2\Theme $this */
            if (Module::isTermActionsContext($this)) {
                $default_select .= ',executionTermDeadline,executionTermExempt';
            }
        });

        // O modal de ações do gestor (execution-term-actions) é renderizado
        // uma única vez na view opportunity/registrations.php e aberto por
        // evento global pela coluna da tabela — mesmo padrão do CA-21 (R06).
        // Não existe hook genérico template(controller.action):before-end,
        // então a view é editada diretamente (precedente R06).
    }

    /**
     * Contexto elegível às ações do gestor sobre o termo (T4): a entidade
     * em contexto é a fase final, com a exigência ativa, e o usuário tem
     * `@control` nela. Usado pelo hook do @select da tabela e pelo init do
     * componente execution-term-actions (gate da coluna e do modal — o
     * servidor recheca `@control` em cada ação do controller).
     */
    public static function isTermActionsContext($theme): bool
    {
        $requested_entity = $theme->controller->requestedEntity ?? null;
        $opportunity = $requested_entity ? $theme->getOpportunityFromEntity($requested_entity) : null;

        return $opportunity instanceof Opportunity
            && $opportunity->isLastPhase
            && (bool) $opportunity->executionTermRequired
            && $opportunity->canUser('@control');
    }

    /**
     * Renderiza o cartão "Termo de execução" na aba Acompanhamento da
     * inscrição (RF-A32). A inscrição exibida na tela é a da primeira fase;
     * o termo é anexado na inscrição da fase final correspondente.
     */
    public static function renderTermCard($theme, Registration $registration): void
    {
        $term_registration = Term::lastPhaseRegistration($registration);

        if (!$term_registration || !($context = Term::context($term_registration))) {
            return;
        }

        $theme->jsObject['executionTerm'] = $context;
        $theme->import('execution-term');
        echo '<execution-term></execution-term>';
    }

    public function register()
    {
        $app = App::i();

        // Documento-modelo do termo: arquivo único e PÚBLICO — o proponente
        // precisa baixá-lo e não possui viewPrivateFiles na oportunidade
        // (ADR-0020, item 4).
        $app->registerFileGroup('opportunity', new Definitions\FileGroup(
            'executionTermModel',
            ['^application/pdf$', '^image/.*$', '^application/.*$'],
            i::__('Tipo de arquivo não suportado'),
            true,   // unique — um novo upload substitui o modelo anterior
            null,
            false   // público
        ));

        // Termo assinado anexado pelo proponente na inscrição: arquivo único
        // e PRIVADO — acesso restrito ao dono da inscrição e a gestores com
        // @control (ADR-0020, item 2). O grupo unique dá a substituição
        // automática do arquivo dentro do prazo (ControllerUploads.php:185-193).
        $app->registerFileGroup('registration', new Definitions\FileGroup(
            Term::GROUP,
            ['^application/pdf$', '^image/.*$', '^application/.*$'],
            i::__('Tipo de arquivo não suportado'),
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
