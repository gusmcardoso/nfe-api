<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\RegimeTributario;
use App\Models\Emitente;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Emitente> */
class EmitenteFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'cnpj' => '11222333000181', // CNPJ de exemplo, com dígitos válidos
            'inscricao_estadual' => '123456789',
            'razao_social' => 'LOJA EXEMPLO LTDA',
            'nome_fantasia' => 'LOJA EXEMPLO',
            'crt' => RegimeTributario::SimplesNacional,
            'logradouro' => 'RUA DE EXEMPLO',
            'numero' => '100',
            'bairro' => 'CENTRO',
            'municipio' => 'PALMAS',
            'codigo_municipio' => '1721000',
            'uf' => 'TO',
            'cep' => '77000000',
        ];
    }

    public function regimeNormal(): static
    {
        return $this->state(['crt' => RegimeTributario::RegimeNormal]);
    }
}
