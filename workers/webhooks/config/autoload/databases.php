<?php

declare(strict_types=1);

use function Hyperf\Support\env;

return [
    'default' => [
        'driver' => 'pgsql',
        'host' => env('DB_HOST', 'postgres'),
        'port' => (int) env('DB_PORT', 5432),
        'database' => env('DB_DATABASE', 'nfe'),
        'username' => env('DB_USERNAME', 'nfe'),
        'password' => env('DB_PASSWORD'),
        'charset' => 'utf8',
        'timezone' => 'UTC',
        // Uma conexão só atende uma corrotina por vez; o pool é o limite real de uso do banco.
        'pool' => ['min_connections' => 1, 'max_connections' => (int) env('DB_POOL', 10), 'connect_timeout' => 3.0, 'wait_timeout' => 10.0, 'max_idle_time' => 60.0],
    ],
];
