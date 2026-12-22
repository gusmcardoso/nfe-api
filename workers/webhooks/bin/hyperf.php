#!/usr/bin/env php
<?php

declare(strict_types=1);

use Hyperf\Contract\ApplicationInterface;
use Hyperf\Di\ClassLoader;
use Hyperf\Di\ScanHandler\ProcScanHandler;
use Hyperf\Engine\DefaultOption;

error_reporting(E_ALL);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH.'/vendor/autoload.php';

// Liga as versões não bloqueantes de rede, banco e cURL.
define('SWOOLE_HOOK_FLAGS', DefaultOption::hookFlags());

(function (): void {
    ClassLoader::init(handler: new ProcScanHandler); // o padrão pede a extensão pcntl, que a imagem não traz
    $container = require BASE_PATH.'/config/container.php';
    $container->get(ApplicationInterface::class)->run();
})();
