<?php

declare(strict_types=1);

use App\Actions\CriarNota;
use App\Actions\ReservarNumero;
use App\Models\ClienteApi;
use App\Models\Nota;
use App\Models\Numeracao;
use App\Models\Produto;
use Illuminate\Support\Facades\Queue;
use Tests\Support\EmParalelo;

beforeEach(function () {
    Queue::fake();
    emitente();
    $this->cliente = ClienteApi::factory()->create();
    $this->pedido = pedido(Produto::factory()->create());
});

it('dá números diferentes e sem buraco para 8 workers ao mesmo tempo', function () {
    $notas = collect(range(1, 40))->map(fn (int $i) => app(CriarNota::class)->executar($this->cliente, "venda-{$i}", $this->pedido)->id);

    $numeros = EmParalelo::rodar(8, fn (int $worker) => $notas->forPage($worker, 5)->map(function (string $id) {
        $nota = Nota::findOrFail($id);
        app(ReservarNumero::class)->executar($nota);

        return $nota->numero;
    })->values()->all());

    expect(collect($numeros)->flatten()->sort()->values()->all())->toBe(range(1, 40))
        ->and(Numeracao::sole()->proximo_numero)->toBe(41);
});

it('cria uma nota só quando o mesmo pedido chega 8 vezes ao mesmo tempo', function () {
    $ids = EmParalelo::rodar(8, fn () => app(CriarNota::class)->executar($this->cliente, 'mesma-venda', $this->pedido)->id);

    expect(array_unique($ids))->toHaveCount(1)
        ->and(Nota::count())->toBe(1);
});
