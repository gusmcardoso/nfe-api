<?php

declare(strict_types=1);

function esperaDaFila(string $valor): mixed
{
    $_SERVER['REDIS_QUEUE_BLOCK_FOR'] = $valor;

    try {
        return (require config_path('queue.php'))['connections']['redis']['block_for'];
    } finally {
        unset($_SERVER['REDIS_QUEUE_BLOCK_FOR']);
    }
}

it('não espera no Redis quando a opção está vazia', function () {
    expect(esperaDaFila(''))->toBeNull();
});

it('espera no Redis pelos segundos configurados', function () {
    expect(esperaDaFila('1'))->toBe(1);
});
