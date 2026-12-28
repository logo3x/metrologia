<?php

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\Instrumento;
use App\Models\Magnitud;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Instrumento> */
class InstrumentoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'cliente_id' => Cliente::factory(),
            'magnitud_id' => Magnitud::factory(),
            'descripcion' => fake()->randomElement(['Manómetro', 'Termómetro digital', 'Balanza', 'Calibrador pie de rey', 'Multímetro']),
            'marca' => fake()->randomElement(['WIKA', 'Fluke', 'Mitutoyo', 'Ashcroft']),
            'modelo' => fake()->bothify('??-###'),
            'numero_serie' => fake()->unique()->bothify('SN-#######'),
            'tag' => fake()->optional()->bothify('PI-####'),
            'rango' => '0 a 100',
            'resolucion' => '0,1',
            'activo' => true,
        ];
    }

    public function inactivo(): static
    {
        return $this->state(['activo' => false]);
    }
}
