<?php

/**
 * Máscaras dos campos de documentos, telefone e CEP (formato do maska: # = dígito).
 * O padrão é o brasileiro. Para outros países, redefina só as chaves necessárias na
 * variável FIELD_MASKS (JSON); uma máscara vazia deixa o campo sem máscara.
 * Ex.: FIELD_MASKS='{"cpf":"","cnpj":"","cep":"#####"}'
 */
$defaults = [
    'cpf' => '###.###.###-##',
    'cnpj' => '##.###.###/####-##',
    'cep' => '#####-###',
    'rgNumero' => '########',
    'cnhNumero' => '###########',
    'brPhone' => "['(##) #####-####','(##) ####-####']",
    'personTelephone' => '(##) #####-####',
];

return [
    'app.fieldMasks' => array_merge($defaults, (array) json_decode((string) env('FIELD_MASKS', '{}'), true)),
];
