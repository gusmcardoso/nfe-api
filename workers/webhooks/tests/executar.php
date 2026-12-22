<?php

declare(strict_types=1);

// Roda o PHPUnit dentro de uma corrotina: fora dela, o HyperF não usa o pool nem a rede não bloqueante.

use Hyperf\Contract\ApplicationInterface;
use Hyperf\Coordinator\Constants;
use Hyperf\Coordinator\CoordinatorManager;
use Hyperf\Di\ClassLoader;
use Hyperf\Di\ScanHandler\ProcScanHandler;
use Hyperf\Engine\DefaultOption;
use PHPUnit\TextUI\Application;
use Swoole\Runtime;
use Swoole\Timer;

use function Swoole\Coroutine\run;

error_reporting(E_ALL);
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH.'/vendor/autoload.php';

// Os testes esvaziam as tabelas e a fila: só rodam em um banco e em um Redis separados.
if (! str_ends_with((string) getenv('DB_DATABASE'), '_testes') || (int) getenv('REDIS_DB') === 0) {
    fwrite(STDERR, "Use workers/webhooks/testar.sh, que prepara um banco só para os testes.\n");
    exit(1);
}

$codigo = 1;
Runtime::enableCoroutine(DefaultOption::hookFlags());

run(function () use (&$codigo): void {
    ClassLoader::init(handler: new ProcScanHandler);
    $container = require BASE_PATH.'/config/container.php';
    $container->get(ApplicationInterface::class);

    $codigo = (new Application)->run(['phpunit', '--configuration', BASE_PATH.'/phpunit.xml', ...array_slice($_SERVER['argv'], 1)]);
    Timer::clearAll();
    CoordinatorManager::until(Constants::WORKER_EXIT)->resume();
});

exit($codigo);
