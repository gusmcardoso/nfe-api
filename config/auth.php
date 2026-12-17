<?php

declare(strict_types=1);

// A API não tem login nem sessão: a única entrada é o token do Sanctum.
return [

    'defaults' => ['guard' => 'sanctum', 'passwords' => null],

    'guards' => [
        'sanctum' => ['driver' => 'sanctum', 'provider' => null],
    ],

    'providers' => [],

    'passwords' => [],

];
