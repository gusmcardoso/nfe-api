<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ClienteApi;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ClienteApi> */
class ClienteApiFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['nome' => fake()->unique()->bothify('Sistema ####')];
    }
}
