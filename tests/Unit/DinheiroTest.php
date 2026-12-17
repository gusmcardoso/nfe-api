<?php

declare(strict_types=1);

use App\Nfe\RateioDesconto;
use App\Support\Dinheiro;

it('multiplica quantidade por preço sem usar float', function (string $quantidade, int $preco, int $total) {
    expect(Dinheiro::totalDoItem($quantidade, $preco))->toBe($total);
})->with([
    ['1', 1990, 1990],
    ['2.5', 1990, 4975],
    ['0.333', 1000, 333],
    ['0.0005', 1000, 1],      // meio centavo sobe
    ['1.005', 100, 101],      // com float daria 100
    ['99999.9999', 999999999, 99999999800000], // o maior pedido aceito ainda cabe no inteiro
]);

it('calcula percentual com arredondamento', function () {
    expect(Dinheiro::percentual(10_000, '18.0000'))->toBe(1800)
        ->and(Dinheiro::percentual(333, '1.6500'))->toBe(5)
        ->and(Dinheiro::percentual(10_000, '0.0000'))->toBe(0);
});

it('formata para o XML', function (int $centavos, string $texto) {
    expect(Dinheiro::paraXml($centavos))->toBe($texto);
})->with([[0, '0.00'], [5, '0.05'], [1990, '19.90'], [100000, '1000.00']]);

it('recusa número fora do formato', fn () => Dinheiro::totalDoItem('1,5', 100))->throws(InvalidArgumentException::class);

it('rateia o desconto sem perder nem criar centavos', function (int $desconto, array $totais, array $esperado) {
    expect(RateioDesconto::ratear($desconto, $totais))->toBe($esperado);
})->with([
    'divisão exata' => [100, [500, 500], [50, 50]],
    'sobra de 1 centavo' => [100, [100, 100, 100], [34, 33, 33]],
    'sem desconto' => [0, [100, 200], [0, 0]],
    'item de 1 centavo não fica negativo' => [200, [100, 100, 1], [100, 99, 1]],
]);

it('rateio: a soma fecha e nenhum item fica negativo, em 2 mil casos sorteados', function () {
    mt_srand(2026);

    foreach (range(1, 2000) as $_) {
        $totais = array_map(fn () => mt_rand(1, 5000), range(1, mt_rand(1, 12)));
        $desconto = mt_rand(0, array_sum($totais));
        $partes = RateioDesconto::ratear($desconto, $totais);

        expect(array_sum($partes))->toBe($desconto);

        foreach ($partes as $i => $parte) {
            expect($parte)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual($totais[$i]);
        }
    }
});
