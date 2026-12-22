<?php

declare(strict_types=1);

use App\Models\ClienteApi;
use App\Models\Produto;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => Sanctum::actingAs(ClienteApi::factory()->create()));

it('mostra um produto', function () {
    $produto = Produto::factory()->create(['preco_centavos' => 8990]);

    $this->getJson("/api/v1/produtos/{$produto->id}")
        ->assertOk()
        ->assertJsonPath('data.preco_centavos', 8990);
});

it('cria um produto', function () {
    $dados = Produto::factory()->raw(['codigo' => 'RACAO-25', 'preco_centavos' => 8990]);

    $resposta = $this->postJson('/api/v1/produtos', $dados)
        ->assertCreated()
        ->assertJsonPath('data.codigo', 'RACAO-25');

    $resposta->assertHeader('Location', "/api/v1/produtos/{$resposta->json('data.id')}");
    $this->assertDatabaseHas('produtos', $dados);
});

it('recusa código repetido', function () {
    Produto::factory()->create(['codigo' => 'RACAO-25']);

    $this->postJson('/api/v1/produtos', Produto::factory()->raw(['codigo' => 'RACAO-25']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('codigo');

    $this->assertDatabaseCount('produtos', 1);
});

it('atualiza um produto mantendo o código', function () {
    $produto = Produto::factory()->create(['codigo' => 'RACAO-25', 'preco_centavos' => 8990]);
    $dados = Produto::factory()->raw(['codigo' => 'RACAO-25', 'preco_centavos' => 9490]);

    $this->putJson("/api/v1/produtos/{$produto->id}", $dados)
        ->assertOk()
        ->assertJsonPath('data.preco_centavos', 9490);

    expect($produto->refresh()->preco_centavos)->toBe(9490);
});

it('recusa NCM inválido', function (string $ncm) {
    $this->postJson('/api/v1/produtos', Produto::factory()->raw(['ncm' => $ncm]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('ncm');

    $this->assertDatabaseCount('produtos', 0);
})->with([
    'vazio' => [''],
    'com 7 dígitos' => ['2309901'],
    'com 9 dígitos' => ['230990100'],
    'com pontos' => ['2309.90.10'],
    'com letras' => ['2309901A'],
]);

// Centavos em inteiro: 0.1 + 0.2 não dá 0.3 em float, e numa nota a soma tem de fechar.
it('recusa preço que não seja um inteiro positivo em centavos', function (mixed $preco) {
    $this->postJson('/api/v1/produtos', Produto::factory()->raw(['preco_centavos' => $preco]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('preco_centavos');

    $this->assertDatabaseCount('produtos', 0);
})->with([
    'decimal' => [19.90],
    'texto' => ['1990'],
    'zero' => [0],
    'negativo' => [-1990],
]);
