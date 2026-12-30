<?php

/**
 * Máscaras dos campos de documentos, telefone e CEP (formato do maska: # = dígito).
 * O padrão é o brasileiro. Para outros países, redefina só as chaves necessárias na
 * variável FIELD_MASKS (JSON); uma máscara vazia deixa o campo sem máscara.
 * Ex.: FIELD_MASKS='{"cpf":"","cnpj":"","cep":"#####"}'
 *
 * Atenção ao mudar uma máscara numa instalação com dados: um valor já salvo em outro
 * formato aparece cortado e pode ser gravado assim ao salvar o formulário. Com a
 * máscara vazia, o valor é mantido como está.
 *
 * A configuração altera só as máscaras; as validações no servidor continuam as mesmas.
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
