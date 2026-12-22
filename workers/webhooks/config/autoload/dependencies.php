<?php

declare(strict_types=1);

use App\Webhooks\DestinoSeguro;
use Entrega\Segredo;
use Hyperf\Contract\ConfigInterface;
use Psr\Container\ContainerInterface;
use Swoole\Coroutine\System;

return [
    // A mesma proteção contra SSRF do Laravel, com outra consulta ao DNS: gethostbynamel()
    // não vira corrotina e pararia todas as entregas enquanto espera.
    DestinoSeguro::class => fn (ContainerInterface $c) => new DestinoSeguro(
        $c->get(ConfigInterface::class)->get('rede_interna'),
        fn (string $host): array => System::getaddrinfo($host, AF_INET, SOCK_STREAM, SOL_TCP, '', 5.0) ?: [],
    ),
    Segredo::class => fn (ContainerInterface $c) => new Segredo((string) $c->get(ConfigInterface::class)->get('app_key')),
];
