<?php

namespace Database\Factories;

use App\Enums\EstadoCalibracion;
use App\Enums\EstadoOrden;
use App\Models\Calibracion;
use App\Models\Instrumento;
use App\Models\OrdenTrabajo;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Solo como dato de apoyo; una calibración de verdad se inicia con el
 * servicio Calibraciones (mueve el instrumento en la OT).
 *
 * @extends Factory<Calibracion>
 */
class CalibracionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'item_orden_id' => function (): int {
                $orden = OrdenTrabajo::factory()->create();

                return $orden->items()->create([
                    'instrumento_id' => Instrumento::factory()->create(['cliente_id' => $orden->cliente_id])->id,
                    'estado' => EstadoOrden::EnCalibracion,
                ])->id;
            },
            'metrologo_id' => User::factory(),
            'estado' => EstadoCalibracion::Borrador,
            'fecha_calibracion' => now(),
        ];
    }
}
