<?php

namespace Database\Factories;

use App\Models\Campo;
use App\Models\Contrato;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Campo> */
class CampoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'contrato_id' => Contrato::factory(),
            'nombre' => 'Campo '.fake()->unique()->lastName(),
            'codigo' => fake()->unique()->bothify('C-###'),
            'ubicacion' => fake()->city(),
            'activo' => true,
        ];
    }
}
