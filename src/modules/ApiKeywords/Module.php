<?php

namespace ApiKeywords;

use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;

class Module extends \MapasCulturais\Module {
    public function register() {
    }

    public function _init() {
        $app = App::i();
        $self = $this;

        $format_doc = function ($documento) {
            $documento = preg_replace('#[^\d]*#', '', $documento);
            $formatted = false;
            if (strlen($documento) == 11) {
                $b1 = substr($documento, 0, 3);
                $b2 = substr($documento, 3, 3);
                $b3 = substr($documento, 6, 3);
                $dv = substr($documento, -2);
                $formatted = "$b1.$b2.$b3-$dv";
            } else if (strlen($documento) == 14) {
                $b1 = substr($documento, 0, 2);
                $b2 = substr($documento, 2, 3);
                $b3 = substr($documento, 5, 3);
                $b4 = substr($documento, 8, 4);
                $dv = substr($documento, -2);
                $formatted = "$b1.$b2.$b3/$b4-$dv";
            }

            return $formatted;
        };

        // faz a keyword buscar pelo documento do owner nas inscrições
        $app->hook('repo(Registration).getIdsByKeywordDQL.join', function (&$joins, $keyword, $alias) use ($format_doc) {
            $joins .= "\n LEFT JOIN e.__agentRelations coletivo_relation WITH coletivo_relation.group = 'coletivo'";
            $joins .= "\n LEFT JOIN coletivo_relation.agent agent_coletivo";
            $joins .= "\n LEFT JOIN o.__metadata owner_nome WITH owner_nome.key = 'nomeCompleto'";
            $joins .= "\n LEFT JOIN agent_coletivo.__metadata coletivo_nome WITH coletivo_nome.key = 'nomeCompleto'";

            if ($format_doc($keyword)) {
                $joins .= "\n LEFT JOIN o.__metadata doc WITH doc.key IN('documento','cnpj','cpf')";
                $joins .= "\n LEFT JOIN agent_coletivo.__metadata coletivo_doc WITH coletivo_doc.key = 'cnpj'";
            }

            if (str_contains($keyword, '@')) {
                $joins .= "\n LEFT JOIN o.__metadata owner_email WITH owner_email.key IN ('emailPublico', 'emailPrivado')";
                $joins .= "\n LEFT JOIN agent_coletivo.__metadata coletivo_email WITH coletivo_email.key IN ('emailPublico', 'emailPrivado')";
            }
        });

        $app->hook('repo(Registration).getIdsByKeywordDQL.where', function (&$where, $keyword, $alias) use ($format_doc, $self) {
            $where .= "\n OR unaccent(lower(agent_coletivo.name)) LIKE unaccent(lower(:$alias))";

            $private_where = "unaccent(lower(owner_nome.value)) LIKE unaccent(lower(:$alias))";
            $private_where .= "\n OR unaccent(lower(coletivo_nome.value)) LIKE unaccent(lower(:$alias))";

            if ($doc = $format_doc($keyword)) {
                $doc2 = preg_replace('#[^\d]#', '', $keyword);
                $private_where .= "\n OR doc.value = '$doc' OR doc.value = '$doc2'";
                $private_where .= "\n OR coletivo_doc.value = '$doc' OR coletivo_doc.value = '$doc2'";
            }

            if (str_contains($keyword, '@')) {
                $private_where .= "\n OR lower(owner_email.value) LIKE lower(:$alias)";
                $private_where .= "\n OR lower(coletivo_email.value) LIKE lower(:$alias)";
            }

            // sem isso a busca confirmaria dados privados que o usuário não pode ver
            if ($condition = $self->getRegistrationPrivateDataCondition()) {
                $private_where = "($private_where) AND ($condition)";
            }

            $where .= "\n OR ($private_where)";
        });

        // faz a keyword buscar pelos termos das taxonomias
        $app->hook('repo(<<agent|space|event|project|opportunity>>).getIdsByKeywordDQL.join', function (&$joins, $keyword, $alias) {
            /** @var \MapasCulturais\Repository $this */
            $taxonomy = App::i()->getRegisteredTaxonomyBySlug('tag');

            $joins .= "LEFT JOIN e.__termRelations tr
                LEFT JOIN
                        tr.term
                            t
                        WITH
                            t.taxonomy = '{$taxonomy->slug}'";
        });

        //faz a keyword buscar pelo CNPJ, Razão Social,nome da organização
        $app->hook('repo(agent).getIdsByKeywordDQL.join', function (&$joins, $keyword, $alias) use($app) {
            if($app->user->is('admin')){
                $joins .= "\n LEFT JOIN e.__metadata cnpj_meta WITH cnpj_meta.key = 'cnpj'";
                $joins .= "\n LEFT JOIN e.__metadata nomeCompleto_meta WITH nomeCompleto_meta.key = 'nomeCompleto'";
            }
        });
        
          //faz a keyword buscar pelo CNPJ, Razão Social,nome da organização
        $app->hook('repo(agent).getIdsByKeywordDQL.where', function (&$where, $keyword, $alias) use ($format_doc,$app) {
            if($app->user->is('admin')){
                if ($doc = $format_doc($keyword)) {
                    $unformattedDoc = preg_replace('#[^\d]#', '', $keyword);
                    $where .= "\n OR cnpj_meta.value = '{$doc}' OR cnpj_meta.value = '{$unformattedDoc}'";
                }
    
                $where .= "\n OR unaccent(lower(nomeCompleto_meta.value)) LIKE unaccent(lower(:$alias))";
            }
            
        });

        $app->hook('repo(<<agent|space|event|project|opportunity>>).getIdsByKeywordDQL.where', function (&$where, $keyword, $alias) {
            $where .= " OR unaccent(lower(t.term)) LIKE unaccent(lower(:{$alias})) ";
        });

        $app->hook('repo(Event).getIdsByKeywordDQL.join', function (&$joins, $keyword, $alias) {
            $joins .= " LEFT JOIN e.project p
                    LEFT JOIN e.__metadata m
                    WITH
                        m.key = 'subTitle'
                     JOIN e.occurrences oc
                     JOIN oc.space sp
                ";
        });

        $app->hook('repo(Event).getIdsByKeywordDQL.where', function (&$where, $keyword, $alias) use ($app) {
            $projects = $app->repo('Project')->findByKeyword($keyword);
            $project_ids = [];
            foreach ($projects as $project) {
                $project_ids = array_merge($project_ids, [$project->id], $project->getChildrenIds());
            }
            if ($project_ids) {
                $where .= " OR p.id IN ( " . implode(',', $project_ids) . ")";
            }
            $where .= " OR unaccent(lower(m.value)) LIKE unaccent(lower(:{$alias}))";
            $where .= " OR unaccent(lower(sp.name)) LIKE unaccent(lower(:{$alias}))";
        });
    }

    /**
     * Condição DQL das inscrições cujos dados privados dos agentes o usuário logado pode ver
     *
     * Usa os aliases da busca por palavra-chave das inscrições: `e` (inscrição) e `o` (agente responsável).
     *
     * @return string|null null quando não há restrição
     */
    public function getRegistrationPrivateDataCondition(): ?string {
        $app = App::i();
        $user = $app->user;

        if ($user->is('saasAdmin')) {
            return null;
        }

        if ($user->is('guest')) {
            return '1 = 0';
        }

        $user_id = (int) $user->id;

        // responsável pela inscrição e quem controla a inscrição, o agente responsável ou um agente relacionado
        $conditions = [
            "IDENTITY(o.user) = {$user_id}",
            "EXISTS (
                SELECT kw_rpc.id FROM MapasCulturais\\Entities\\RegistrationPermissionCache kw_rpc
                WHERE IDENTITY(kw_rpc.owner) = e.id AND kw_rpc.userId = {$user_id} AND kw_rpc.action = '@control'
            )",
            "EXISTS (
                SELECT kw_apc.id FROM MapasCulturais\\Entities\\AgentPermissionCache kw_apc
                WHERE IDENTITY(kw_apc.owner) = o.id AND kw_apc.userId = {$user_id} AND kw_apc.action = '@control'
            )",
            "EXISTS (
                SELECT kw_rel.id FROM MapasCulturais\\Entities\\RegistrationAgentRelation kw_rel
                JOIN kw_rel.agent kw_agent
                WHERE IDENTITY(kw_rel.owner) = e.id AND (
                    IDENTITY(kw_agent.user) = {$user_id} OR
                    EXISTS (
                        SELECT kw_rapc.id FROM MapasCulturais\\Entities\\AgentPermissionCache kw_rapc
                        WHERE IDENTITY(kw_rapc.owner) = kw_agent.id AND kw_rapc.userId = {$user_id} AND kw_rapc.action = '@control'
                    )
                )
            )",
        ];

        // administradores não dependem do cache de permissões: controlam as inscrições dos seus subsites
        foreach ($user->roles as $role) {
            if (in_array($role->name, ['admin', 'superAdmin'])) {
                $conditions[] = $role->subsiteId ? 'e._subsiteId = ' . (int) $role->subsiteId : 'e._subsiteId IS NULL';
            }
        }

        if ($opportunity_ids = $this->getOpportunityIdsWithVisiblePrivateData()) {
            $conditions[] = 'IDENTITY(e.opportunity) IN (' . implode(',', $opportunity_ids) . ')';
        }

        return implode("\n OR ", $conditions);
    }

    /**
     * Ids das oportunidades em que o usuário logado pode ver os dados privados dos agentes inscritos: as que ele
     * controla ou dá suporte e as que exibem o resumo dos agentes aos avaliadores
     *
     * @return int[]
     */
    protected function getOpportunityIdsWithVisiblePrivateData(): array {
        $app = App::i();

        $ids = $app->em->getConnection()->fetchFirstColumn("
            SELECT DISTINCT r.opportunity_id
            FROM registration r
                JOIN pcache p ON p.object_type = :type AND p.object_id = r.id
            WHERE p.user_id = :user AND p.action IN ('view', 'viewUserEvaluation')
            UNION
            SELECT DISTINCT ar.object_id
            FROM agent_relation ar
                JOIN agent a ON a.id = ar.agent_id
            WHERE ar.object_type = :opp_type
                AND a.user_id = :user
                AND (ar.has_control = true OR ar.type = 'support')", [
                'type' => Registration::class,
                'opp_type' => Opportunity::class,
                'user' => $app->user->id,
            ]);

        // a listagem de avaliações faz a consulta com o controle de acesso desligado, quando o canUser sempre permite
        $disabled_count = 0;
        while (!$app->isAccessControlEnabled()) {
            $app->enableAccessControl();
            $disabled_count++;
        }

        try {
            return array_values(array_filter(array_map('intval', $ids), function ($id) use ($app) {
                $opportunity = $app->repo('Opportunity')->find($id);

                return $opportunity && (
                    $this->isAgentsSummaryVisible($opportunity) ||
                    $opportunity->canUser('@control') ||
                    $opportunity->canUser('support')
                );
            }));
        } finally {
            while ($disabled_count-- > 0) {
                $app->disableAccessControl();
            }
        }
    }

    /**
     * Mesma regra de Registration::canSee('agentsSummary')
     */
    protected function isAgentsSummaryVisible(Opportunity $opportunity): bool {
        $fields = (array) $opportunity->avaliableEvaluationFields;

        return in_array($fields['agentsSummary'] ?? false, [true, 'true'], true);
    }
}
