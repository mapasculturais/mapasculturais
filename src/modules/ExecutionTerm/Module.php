<?php

namespace ExecutionTerm;

use MapasCulturais\App;
use MapasCulturais\Definitions;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\i;

/**
 * Módulo do termo de execução assinado (épico #149).
 *
 * T1 (RF-A31): configuração da exigência do termo na fase final (área de
 * publicação de resultados) — metadados da Opportunity da fase final,
 * documento-modelo em file group público e componente Vue injetado ao
 * lado dos demais componentes de publicação.
 *
 * @see docs/reference/decisions/0020-termo-execucao-modelagem-metadados-file-group.md
 * @see docs/rounds/R08-2026-12-termo-execucao/technical-design.md (T1)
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
