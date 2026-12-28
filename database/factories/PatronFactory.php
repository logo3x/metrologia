<?php

namespace Database\Factories;

use App\Models\Magnitud;
use App\Models\Patron;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Patron> */
class PatronFactory extends Factory
{
    public function definition(): array
    {
        return [
            'codigo' => 'PAT-'.fake()->unique()->numerify('###'),
            'nombre' => fake()->randomElement(['Manómetro patrón', 'Termómetro de referencia', 'Juego de pesas E2']),
            'magnitud_id' => Magnitud::factory(),
            'marca' => 'Fluke',
            'numero_serie' => fake()->bothify('PS-#####'),
            'numero_certificado' => fake()->bothify('CAL-####'),
            'fecha_calibracion' => now()->subMonths(6),
            'fecha_vencimiento' => now()->addMonths(6),
            'activo' => true,
        ];
    }

    public function vencido(): static
    {
        return $this->state(['fecha_vencimiento' => now()->subDay()]);
    }

    public function porVencer(): static
    {
        return $this->state(['fecha_vencimiento' => now()->addDays(10)]);
    }
}
