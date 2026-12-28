<?php

namespace Database\Factories;

use App\Models\Magnitud;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Magnitud> */
class MagnitudFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => 'Magnitud '.fake()->unique()->word(),
            'unidad' => fake()->randomElement(['psi', '°C', 'g', 'mm']),
            'activo' => true,
        ];
    }
}
