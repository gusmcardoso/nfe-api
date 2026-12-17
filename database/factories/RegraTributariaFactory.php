<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\RegraTributaria;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RegraTributaria> */
class RegraTributariaFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['nome' => fake()->unique()->bothify('Regra ####')];
    }

    /** @param array<string, mixed> $dados */
    public function comVigencia(string $desde = '2026-01-01', array $dados = []): static
    {
        return $this->afterCreating(function (RegraTributaria $regra) use ($desde, $dados): void {
            $regra->vigencias()->create([
                'valida_desde' => $desde,
                'cfop_interno' => '5102',
                'cfop_interestadual' => '6102',
                'icms_csosn' => '102',
                'pis_cst' => '08',
                'cofins_cst' => '08',
                ...$dados,
            ]);
        });
    }
}
