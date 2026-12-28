<?php

namespace Database\Factories;

use App\Models\EnlaceCorto;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EnlaceCorto> */
class EnlaceCortoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'codigo' => strtoupper(fake()->unique()->bothify('??##??')),
            'destino' => fake()->url(),
            'titulo' => fake()->sentence(3),
            'activo' => true,
        ];
    }
}
