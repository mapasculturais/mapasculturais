<?php

use MapasCulturais\i;
use MapasCulturais\Entities\Registration;
use OpportunityAppealPhase\AppealReview\ResultFormatter;

$opportunity = $this->controller->requestedEntity;
$data = [];

$evaluation_method_configuration = $opportunity->evaluationMethodConfiguration;
$statuses_names = $opportunity->statusLabels
    ?: $evaluation_method_configuration?->defaultStatuses
    ?: $opportunity->defaultStatuses;

$data['evaluationStatusDict'] = [
    'simple' => [
        '0'  => i::__('Não avaliada'),
        '2'  => i::__('Inválida'),
        '3'  => i::__('Não selecionada'),
        '8'  => i::__('Suplente'),
        '10' => i::__('Selecionada')
    ],
    'documentary' => [
        '0'  => i::__('Não avaliada'),
        '1' => i::__('Válida'),
        '-1' => i::__('Inválida'),
    ],
    'qualification' => [
        '0'  => i::__('Não avaliada'),
        // Chaves canônicas do consolidado (desde a 7.6 o resultado da
        // habilitação é 'valid'/'invalid' — EvaluationMethodQualification\
        // Module::_getConsolidatedResult), com rótulos da fonte única do
        // método (ResultFormatter → valueToString, mesma fonte das colunas
        // de correção #131). QA 2026-11-23 (#134): sem elas o modal de
        // autoaplicação em lote exibia o valor cru ("invalid").
        'valid' => ResultFormatter::formatValue('qualification', 'valid'),
        'invalid' => ResultFormatter::formatValue('qualification', 'invalid'),
        // Chaves legadas localizadas (consolidados anteriores à 7.6).
        'Habilitado' => i::__('Habilitado'),
        'Inabilitado' => i::__('Inabilitado'),
    ],
    'continuous' => [
        '0'  => i::__('Não avaliada'),
        '2'  => i::__('Inválida'),
        '3'  => i::__('Não selecionada'),
        '8'  => i::__('Suplente'),
        '9'  => i::__('Deferido parcialmente'),
        '10' => i::__('Selecionada')
    ]
];

$phase = $this->controller->requestedEntity;

$skipFields = [
    "previousPhaseRegistrationId",
    "nextPhaseRegistrationId",
    "id",
    // preliminaryResultSnapshot: metadado interno da publicação em dois estágios
    // (exibido no acompanhamento do proponente). Não entra como coluna da lista —
    // o valor costuma coincidir com "Média original" e confunde o gestor.
    "preliminaryResultSnapshot",
    // Dados internos de distribuição; não exibir na tabela nem na planilha
    "valuersIncludeList",
    "valuersExcludeList",
    "valuers",
];
$default_select = "agentsData,number,singleUrl,consolidatedResult,appliedPointReward,score,status,sentTimestamp,createTimestamp,files,owner.{name,geoMesorregiao,geoEstado,geoMicrorregiao,geoMunicipio,geoPais},editSentTimestamp,editableUntil,editableFields";
$default_headers = [
    [
        'text' => i::__('inscrição'),
        'value' => 'number',
        'sticky' => true,
        'width' => '160px',
    ],
    [
        'text' => i::__('Link da inscrição'),
        'value' => 'singleUrl',
        'sticky' => true,
        'width' => '160px',
    ],
    [
        'text' => i::__('agente'),
        'value' => 'owner?.name',
        'slug' => 'agent',
    ],
    [
        'text' => i::__('anexos'),
        'value' => 'attachments',
    ],
    [
        'text' => i::__('data de criação'),
        'value' => 'createTimestamp',
    ],
    [
        'text' => i::__('data de envio'),
        'value' => 'sentTimestamp',
    ],
    [
        'text' => i::__('Divisão geográfica do responsável – Mesorregião'),
        'value' => 'owner?.geoMesorregiao',
    ],
    [
        'text' => i::__('Divisão geográfica do responsável – Estado'),
        'value' => 'owner?.geoEstado',
    ],
    [
        'text' => i::__('Divisão geográfica do responsável – Microrregião'),
        'value' => 'owner?.geoMicrorregiao',
    ],
    [
        'text' => i::__('Divisão geográfica do responsável – Município'),
        'value' => 'owner?.geoMunicipio',
    ],
    [
        'text' => i::__('Divisão geográfica do responsável – País'),
        'value' => 'owner?.geoPais',
    ],
];

// F4 (#20) — CA-11 / R06 (#131) — CA-18: colunas de correção por inscrição
// (computadas pelo módulo OpportunityAppealPhase no findResult da ApiQuery;
// o slug entra no default_select pelo merge de headers abaixo). Rótulos e
// presença da coluna "Diferença" vêm do método da fase que origina as
// notas — na fase de recurso, o método da fase PRINCIPAL (ResultFormatter).
$score_method = ResultFormatter::methodForOpportunity($phase);
$score_labels = ResultFormatter::headerLabels($score_method, 'registration');
$has_appeal_reviews = ResultFormatter::opportunityHasAppealReviews($phase);

// Colunas de correção só entram na lista quando a fase já tem designação.
if ($has_appeal_reviews) {
    $default_headers[] = [
        'text' => $score_labels['original'],
        'value' => 'averageOriginalScore',
        'slug' => 'averageOriginalScore',
    ];
    $default_headers[] = [
        'text' => $score_labels['corrected'],
        'value' => 'averageCorrectedScore',
        'slug' => 'averageCorrectedScore',
    ];

    // CA-18: "Diferença" somente no método técnico.
    if ($score_labels['difference'] !== null) {
        $default_headers[] = [
            'text' => $score_labels['difference'],
            'value' => 'scoreDifference',
            'slug' => 'scoreDifference',
        ];
    }
}

if($phase->isReportingPhase || $phase->isFinalReportingPhase) {
    $default_select .= ',goalStatuses';

    $default_headers[] = [
        'text' => i::__('Metas'),
        'value' => 'goalStatuses',
    ];
}

$default_headers[] = [
    'text' => i::__('Editavel para o proponente'),
    'slug' => 'editable',
];

// Carrega metadados
$definitions = Registration::getPropertiesMetadata();
$can_see = function ($def) use ($app, $opportunity) {
    return ($app->user->is('admin') || $opportunity->canUser('@control')) ? true : !(isset($def['private']) && $def['private']);
};

$bank_fields_sub_columns = [
    'account_type' => i::__('Tipo de conta'),
    'number' => i::__('Banco'),
    'branch' => i::__('Agência'),
    'dv_branch' => i::__('Dígito verificador da agência'),
    'account_number' => i::__('Número da conta'),
    'dv_account_number' => i::__('Dígito verificador da conta'),
];

foreach ($definitions as $field => $def) {
    if (in_array($field, $skipFields) || str_starts_with($field, "_") || !$can_see($def) || !$def['label']) {
        continue;
    }

    // bankFields: uma coluna por subcampo (evita [object Object] na lista)
    if (($def['type'] ?? null) === 'bankFields') {
        foreach ($bank_fields_sub_columns as $sub => $label) {
            $default_headers[] = [
                'text' => $label,
                'value' => "{$field}.{$sub}",
                'slug' => "{$field}.{$sub}",
                // Export pede o objeto inteiro; o job da planilha expande em colunas.
                'exportField' => $field,
            ];
        }
        continue;
    }

    $header = [
        'text' => str_starts_with($field, 'geo') ? $def['label'] . " - Divisão geográfica" : $def['label'],
        'value' => $field,
        'slug' => $field
    ];
    $default_headers[] = $header;

    if(isset($def['type']) && $def['type'] == 'location') {
        $field_id = str_replace('field_', '', $field);

        $level_labels = $app->config['address.defaultLevelsLabels'];
        $state_label = $level_labels[2];
        $city_label = $level_labels[4];

        $header_state = [
            'text' => "#{$field_id} - {$state_label}",
            'value' => "{$field}.address_level2",
            'slug' => $field
        ];
        $default_headers[] = $header_state;

        $header_city = [
            'text' => "#{$field_id} - {$city_label}",
            'value' => "{$field}.address_level4",
            'slug' => $field
        ];
        $default_headers[] = $header_city;
    }
}

// Função para separar campos no select
function splitSelectFields($str) {
    $len = strlen($str);
    $fields = [];
    $current = '';
    $depth = 0;
    for ($i = 0; $i < $len; $i++) {
        $char = $str[$i];
        if ($char === ',' && $depth === 0) {
            $fields[] = trim($current);
            $current = '';
        } else {
            if ($char === '{') $depth++;
            elseif ($char === '}') $depth--;
            $current .= $char;
        }
    }
    if ($current !== '') $fields[] = trim($current);
    return $fields;
}

// Processa campo para parent/children
function parseField($field) {
    $parent = $field;
    $children = [];
    if (strpos($field, '.{') !== false) {
        [$parentPart, $childrenPart] = explode('.{', $field, 2);
        $childrenPart = rtrim($childrenPart, '}');
        $parent = rtrim($parentPart, '?');
        $children = array_map('trim', explode(',', $childrenPart));
    } elseif (strpos($field, '.') !== false) {
        [$parentPart, $child] = explode('.', $field, 2);
        $parent = rtrim($parentPart, '?');
        $children = [trim($child)];
    } else {
        $parent = rtrim($field, '?');
    }
    return ['parent' => $parent, 'children' => $children];
}

// Processa o default_select original
$original_fields = splitSelectFields($default_select);
$merged = [];
$parentOrder = [];
foreach ($original_fields as $field) {
    $parsed = parseField($field);
    $parent = $parsed['parent'];
    $children = $parsed['children'];
    if (!isset($merged[$parent])) {
        $merged[$parent] = [];
        $parentOrder[] = $parent;
    }
    $merged[$parent] = array_unique(array_merge($merged[$parent], $children));
}

// Processa headers para adicionar ao select
foreach ($default_headers as $header) {
    // bankFields (e similares): exportField pede o objeto inteiro; value/slug
    // com "field_N.sub" não funciona no @select da API de metadados JSON.
    $field = $header['exportField'] ?? $header['slug'] ?? $header['value'];
    $parsed = parseField($field);
    $parent = $parsed['parent'];
    $children = $parsed['children'];
    if (!isset($merged[$parent])) {
        $merged[$parent] = [];
        $parentOrder[] = $parent;
    }
    $merged[$parent] = array_unique(array_merge($merged[$parent], $children));
}

// Reconstrói o select final
$final_select = [];
foreach ($parentOrder as $parent) {
    $children = $merged[$parent];
    if ($children) {
        $final_select[] = $parent . '.{' . implode(',', $children) . '}';
    } else {
        $final_select[] = $parent;
    }
}
$default_select = implode(',', $final_select);

// Adiciona campos de categorias, proponentes e faixas
$DESC = $this->jsObject['EntitiesDescription'];
$available_fields = [];

if (count($phase->registrationCategories) > 0) {
    $available_fields[] = [
        'title' => $DESC['registration']['category']['label'],
        'fieldName' => 'category',
        'fieldOptions' => $phase->registrationCategories,
    ];
}

if (count($phase->registrationProponentTypes) > 0) {
    $available_fields[] = [
        'title' => $DESC['registration']['proponentType']['label'],
        'fieldName' => 'proponentType',
        'fieldOptions' => $phase->registrationProponentTypes,
    ];
}

if (count($phase->registrationRanges) > 0) {
    $available_fields[] = [
        'title' => $DESC['registration']['range']['label'],
        'fieldName' => 'range',
        'fieldOptions' => array_filter(array_map(fn($item) => $item['label'], $phase->registrationRanges)),
    ];
}

$app->applyHook('component(opportunity-registrations-table).additionalHeaders', [&$default_headers, &$default_select, &$available_fields]);

$data['defaultSelect'] = $default_select;
$data['defaultHeaders'] = $default_headers;
$data['defaultAvailable'] = $available_fields;
$data['bankFieldsDict'] = [
    'accountTypes' => $app->config['module.registrationFieldTypes']['account_types'] ?? [],
    'bankTypes' => $app->config['module.registrationFieldTypes']['bank_types'] ?? [],
];

foreach ($statuses_names as $status => $status_name) {
    if (in_array($status, [0, 1, 2, 3, 8, 9, 10])) {
        $data["registrationStatusDict"][] = ["label" => $status_name, "value" => $status];
    }
}

$data['isAffirmativePoliciesActive'] = $phase->isAffirmativePoliciesActive();
$data['hadTechnicalEvaluationPhase'] = $phase->hadTechnicalEvaluationPhase();
$data['isTechnicalEvaluationPhase'] = ($phase->evaluationMethodConfiguration && $phase->evaluationMethodConfiguration->type->id == 'technical');

// Classificação com cotas gravada (quotaRank) nas fases posteriores à técnica, por fase do edital.
// A posição é pública (ordena a lista); o motivo (quotaRankingData) só vai para quem controla ou avalia a fase.
$quota_ranking_phases = [];

if (class_exists(\EvaluationMethodTechnical\QuotaRanking::class)) {
    foreach (\EvaluationMethodTechnical\QuotaRankingHooks::technicalPhaseIds($phase) as $technical_phase_id) {
        $technical_phase = $app->repo('Opportunity')->find($technical_phase_id);

        foreach (\EvaluationMethodTechnical\QuotaRanking::followingPhases($technical_phase) as $following_phase) {
            $quota_ranking_phases[$following_phase->id] = [
                'canViewData' => $following_phase->canUser('@control') || $following_phase->canUser('viewEvaluations'),
                'canManage' => $following_phase->canUser('@control'),
            ];
        }
    }
}

$data['quotaRankingPhases'] = (object) $quota_ranking_phases;

// R06 (#131) — CA-18: método que dá formato às colunas de correção (na fase
// de recurso, o da fase principal) e presença da coluna "Diferença".
$data['appealScoreMethod'] = $score_method;
$data['appealScoreShowDifference'] = $has_appeal_reviews && ResultFormatter::showDifference($score_method);
$data['appealScoreColumnsVisible'] = $has_appeal_reviews;

$this->jsObject['config']['opportunityRegistrationTable'] = $data;
