<?php

namespace Database\Factories;

use App\Enums\EstadoCotizacion;
use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOrden;
use App\Models\Cliente;
use App\Models\OrdenTrabajo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Solo para datos de apoyo en pruebas. Una OT de verdad se crea con
 * RecibirOrden (código consecutivo, historial y aviso al cliente).
 *
 * @extends Factory<OrdenTrabajo>
 */
class OrdenTrabajoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'codigo' => 'MET-'.now()->year.'-'.fake()->unique()->numerify('9####'),
            'cliente_id' => Cliente::factory(),
            'estado' => EstadoOrden::Recibido,
            'recibido_at' => now(),
            'estado_cotizacion' => EstadoCotizacion::Pendiente,
            'estado_facturacion' => EstadoFacturacion::Pendiente,
        ];
    }
}
