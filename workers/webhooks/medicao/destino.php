<?php

declare(strict_types=1);

// O servidor do cliente: demora o combinado em ?ms=, confere a assinatura e anota quando cada aviso chegou.

use Swoole\Coroutine;
use Swoole\Http\Request;
use Swoole\Http\Response;
use Swoole\Http\Server;

const SEGREDO = 'segredo-da-medicao';

$avisos = [];
$servidor = new Server('0.0.0.0', 9000, SWOOLE_BASE);
$servidor->set(['worker_num' => 1, 'max_coroutine' => 100_000, 'backlog' => 4096, 'log_level' => SWOOLE_LOG_ERROR]);

$servidor->on('request', function (Request $pedido, Response $resposta) use (&$avisos): void {
    $caminho = $pedido->server['request_uri'];

    if ($caminho === '/zerar') {
        $avisos = [];
        $resposta->end();

        return;
    }

    if ($caminho === '/avisos') {
        $resposta->end(json_encode($avisos));

        return;
    }

    $chegou = microtime(true);
    $data = $pedido->header['x-nfe-data'] ?? '';
    $valida = hash_equals('v1='.hash_hmac('sha256', "{$data}.{$pedido->getContent()}", SEGREDO), $pedido->header['x-nfe-assinatura'] ?? '');
    $espera = (int) ($pedido->get['ms'] ?? 0);

    if ($espera > 0) {
        Coroutine::sleep($espera / 1000);
    }

    $resposta->status($valida ? 204 : 401);
    $resposta->end();
    $avisos[] = [$pedido->header['x-nfe-evento'] ?? '', $chegou, microtime(true), $valida];
});

$servidor->start();
