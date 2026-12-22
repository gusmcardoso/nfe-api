<?php

declare(strict_types=1);

use function Hyperf\Support\env;

return [
    'default' => [
        'host' => env('REDIS_HOST', 'redis'),
        'auth' => env('REDIS_PASSWORD'),
        'port' => (int) env('REDIS_PORT', 6379),
        'db' => 0,
        'pool' => ['min_connections' => 1, 'max_connections' => 5, 'connect_timeout' => 3.0, 'wait_timeout' => 3.0, 'max_idle_time' => 60.0],
    ],
];
