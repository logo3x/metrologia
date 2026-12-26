<?php

namespace Database\Seeders;

use App\Enums\TipoCliente;
use App\Models\Cliente;
use Illuminate\Database\Seeder;

/** Confipetrol como cliente interno: dueño de los contratos y campos propios. Idempotente. */
class ClienteInternoSeeder extends Seeder
{
    public function run(): void
    {
        if (Cliente::where('tipo', TipoCliente::Interno)->exists()) {
            return;
        }

        Cliente::create([
            'tipo' => TipoCliente::Interno,
            'nombre' => 'Confipetrol',
            'ciudad' => 'Barrancabermeja',
            'activo' => true,
        ]);
    }
}
