<?php

declare(strict_types=1);

use App\Models\ClienteApi;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

it('responde 404 em JSON mesmo quando o cliente não envia o header Accept', function () {
    // get(), e não getJson(): o getJson() enviaria o Accept e esconderia o problema.
    $this->get('/api/v1/nao-existe')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson(['title' => 'Not Found', 'status' => 404, 'instance' => '/api/v1/nao-existe']);
});

it('diz qual campo está errado, em português', function () {
    Sanctum::actingAs(ClienteApi::factory()->create());

    $this->post('/api/v1/produtos', ['codigo' => 'X'])
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('errors.ncm.0', 'O campo ncm é obrigatório.');
});

it('não mostra o motivo de um erro interno, nem com APP_DEBUG ligado', function () {
    config(['app.debug' => true]);
    Route::get('/api/v1/quebra', fn () => throw new RuntimeException('senha=123'));

    $this->get('/api/v1/quebra')
        ->assertInternalServerError()
        ->assertJson(['status' => 500])
        ->assertDontSee('senha=123');
});

it('informa no 405 quais métodos são aceitos', function () {
    $this->delete('/api/v1/produtos')->assertMethodNotAllowed()->assertHeader('Allow');
});

it('responde 409 quando o banco recusa um registro repetido', function () {
    Route::get('/api/v1/corrida', function () {
        ClienteApi::create(['nome' => 'igual']);
        ClienteApi::create(['nome' => 'igual']);
    });

    $this->get('/api/v1/corrida')->assertConflict();
});
