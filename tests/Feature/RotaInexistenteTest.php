<?php

declare(strict_types=1);

it('responde 404 em JSON mesmo quando o cliente não envia o header Accept', function () {
    // get(), e não getJson(): o getJson() enviaria o Accept e esconderia o problema.
    $resposta = $this->get('/api/nao-existe');

    $resposta->assertNotFound()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonStructure(['message']);
});
