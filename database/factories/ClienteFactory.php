<?php

namespace Database\Factories;

use App\Enums\TipoCliente;
use App\Enums\TipoDocumento;
use App\Models\Cliente;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Cliente> */
class ClienteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tipo' => TipoCliente::Empresa,
            'nombre' => fake()->company(),
            'tipo_documento' => TipoDocumento::Nit,
            'numero_documento' => (string) fake()->unique()->numberBetween(800000000, 999999999),
            'email' => fake()->companyEmail(),
            'telefono' => fake()->numerify('3#########'),
            'ciudad' => 'Barrancabermeja',
            'activo' => true,
        ];
    }

    public function persona(): static
    {
        return $this->state(fn () => [
            'tipo' => TipoCliente::Persona,
            'nombre' => fake()->name(),
            'tipo_documento' => TipoDocumento::Cedula,
            'numero_documento' => (string) fake()->unique()->numberBetween(10000000, 1999999999),
        ]);
    }

    public function interno(): static
    {
        return $this->state(fn () => [
            'tipo' => TipoCliente::Interno,
            'nombre' => 'Confipetrol',
            'tipo_documento' => null,
            'numero_documento' => null,
        ]);
    }

    public function inactivo(): static
    {
        return $this->state(fn () => ['activo' => false]);
    }
}
