<?php

declare(strict_types=1);

use App\Models\ClienteApi;
use App\Models\Produto;
use Laravel\Sanctum\Sanctum;

// TODO (Gustavo): estes testes são seus. O primeiro está pronto, como modelo.
//
// Dicas:
// - Produto::factory()->create() grava um produto; ->raw() devolve só os dados, sem gravar.
//   Na ->raw(), a regra_tributaria_id já vem criada.
// - Troque o ->todo() por uma função e rode com: php artisan test --filter=Produto
// - Depois de passar, quebre a regra em ProdutoRequest e veja o teste falhar.

beforeEach(fn () => Sanctum::actingAs(ClienteApi::factory()->create()));

it('mostra um produto', function () {
    $produto = Produto::factory()->create(['preco_centavos' => 8990]);

    $this->getJson("/api/v1/produtos/{$produto->id}")
        ->assertOk()
        ->assertJsonPath('data.preco_centavos', 8990);
});

// Espere 201, o header Location e o produto no banco (assertDatabaseHas).
it('cria um produto')->todo();

// Dois produtos com o mesmo código: o segundo recebe 422 com erro em "codigo".
it('recusa código repetido')->todo();

// Um PUT com o próprio código não pode cair na regra de código repetido.
it('atualiza um produto mantendo o código')->todo();

// Use ->with([...]) com vários NCM: vazio, com 7 dígitos, com pontos, com letras.
it('recusa NCM inválido')->todo();

// 19.90, "1990", 0 e negativo. Por que o preço é inteiro, e não decimal?
it('recusa preço que não seja um inteiro positivo em centavos')->todo();
