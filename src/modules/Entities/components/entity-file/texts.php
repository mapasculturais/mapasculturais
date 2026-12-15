<?php

use MapasCulturais\App;
use MapasCulturais\i;

$app = App::i();

$texts = [
    // Fallback genérico quando o servidor não informa a causa da falha do
    // upload (ex.: erro de rede). Quando o backend responde errorJson, a
    // mensagem real é exibida (indexada pelo grupo do arquivo).
    'uploadError' => i::__('Não foi possível enviar o arquivo. Tente novamente.'),
];

$app->applyHook('component(entity-file).texts', [&$texts]);

return $texts;
