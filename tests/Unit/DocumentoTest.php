<?php

declare(strict_types=1);

use App\Support\Documento;

it('aceita CNPJ com dígitos verificadores corretos', function (string $cnpj) {
    expect(Documento::cnpjValido($cnpj))->toBeTrue();
})->with([
    'só números' => '11222333000181',
    'com letras (exemplo da Receita Federal)' => '12ABC34501DE35',
]);

it('recusa CNPJ inválido', function (string $cnpj) {
    expect(Documento::cnpjValido($cnpj))->toBeFalse();
})->with([
    'dígito errado' => '11222333000182',
    'com pontuação' => '11.222.333/0001-81',
    'todos iguais' => '00000000000000',
    'letra minúscula' => '12abc34501de35',
    'letra no dígito verificador' => '12ABC34501DE3A',
    'quebra de linha no fim' => "11222333000181\n",
    'vazio' => '',
]);

it('valida CPF', function (string $cpf, bool $valido) {
    expect(Documento::cpfValido($cpf))->toBe($valido);
})->with([
    'correto' => ['52998224725', true],
    'dígito errado' => ['52998224724', false],
    'todos iguais' => ['11111111111', false],
    'curto' => ['5299822472', false],
]);
