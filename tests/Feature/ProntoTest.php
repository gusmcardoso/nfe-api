<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Redis;

it('responde 200 em /pronto com banco e fila no ar', function () {
    $this->get('/pronto')->assertOk()->assertJson(['pronto' => true]);
});

it('responde 503 em /pronto com a fila fora, sem expor o motivo', function () {
    Redis::shouldReceive('connection')->andThrow(new RedisException('detalhe interno'));

    $this->get('/pronto')
        ->assertServiceUnavailable()
        ->assertJson(['pronto' => false, 'servicos' => ['banco' => 'ok', 'fila' => 'indisponível']])
        ->assertDontSee('detalhe interno');
});
