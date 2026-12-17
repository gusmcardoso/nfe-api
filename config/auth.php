<?php

declare(strict_types=1);

use App\Models\ClienteApi;

// A API não tem login nem sessão: a única entrada é o token do Sanctum.
return [

    'defaults' => ['guard' => 'sanctum', 'passwords' => null],

    'guards' => [
        'sanctum' => ['driver' => 'sanctum', 'provider' => 'clientes_api'],
    ],

    'providers' => [
        'clientes_api' => ['driver' => 'eloquent', 'model' => ClienteApi::class],
    ],

    'passwords' => [],

];
