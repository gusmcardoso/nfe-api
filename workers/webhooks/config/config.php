<?php

declare(strict_types=1);

use Hyperf\Contract\StdoutLoggerInterface;
use Psr\Log\LogLevel;

use function Hyperf\Support\env;

return [
    'app_name' => 'nfe-api-webhooks',
    'app_env' => env('APP_ENV', 'local'),
    'scan_cacheable' => false,

    // A mesma do Laravel: é ela que abre o segredo do webhook, cifrado no banco.
    'app_key' => env('APP_KEY'),
    'rede_interna' => (bool) env('WEBHOOK_REDE_INTERNA', false),

    StdoutLoggerInterface::class => [
        'log_level' => [LogLevel::ALERT, LogLevel::CRITICAL, LogLevel::EMERGENCY, LogLevel::ERROR, LogLevel::WARNING, LogLevel::INFO],
    ],
];
