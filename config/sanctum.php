<?php

declare(strict_types=1);

return [

    // Sem cookie nem sessão: só token no header Authorization.
    'stateful' => [],
    'guard' => [],

    // Sem a rota de cookie, que só serve para login em navegador.
    'routes' => false,

    // A validade é definida em cada token, na criação.
    'expiration' => null,

    // Com prefixo, um token vazado é reconhecido por scanners de segredo.
    'token_prefix' => 'nfeapi_',

];
