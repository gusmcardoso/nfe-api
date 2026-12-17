<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Produto;
use App\Models\RegraTributaria;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Produto> */
class ProdutoFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'codigo' => fake()->unique()->bothify('P-####'),
            'descricao' => 'PRODUTO DE TESTE',
            'ncm' => '23099010',
            'unidade' => 'UN',
            'preco_centavos' => 1990,
            'regra_tributaria_id' => RegraTributaria::factory()->comVigencia(),
        ];
    }
}
