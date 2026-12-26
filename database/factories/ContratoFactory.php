<?php

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\Contrato;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Contrato> */
class ContratoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'cliente_id' => Cliente::factory(),
            'codigo' => 'CTR-'.fake()->unique()->numerify('#####'),
            'nombre' => 'Contrato '.fake()->words(2, true),
            'zona' => fake()->randomElement(['Magdalena Medio', 'Llanos', 'Sur']),
            'activo' => true,
        ];
    }
}
