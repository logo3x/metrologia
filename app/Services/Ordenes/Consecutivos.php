<?php

namespace App\Services\Ordenes;

use Illuminate\Support\Facades\DB;

/**
 * Números consecutivos por serie y año, sin huecos por concurrencia: la
 * fila se bloquea hasta que termina la transacción que la pidió. Si esa
 * transacción falla, el número no se gasta.
 */
class Consecutivos
{
    public function siguiente(string $serie, ?int $anio = null): int
    {
        $anio ??= now()->year;

        return DB::transaction(function () use ($serie, $anio) {
            DB::table('consecutivos')->insertOrIgnore([
                'serie' => $serie,
                'anio' => $anio,
                'ultimo' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $fila = DB::table('consecutivos')
                ->where('serie', $serie)
                ->where('anio', $anio)
                ->lockForUpdate()
                ->first();

            $numero = $fila->ultimo + 1;

            DB::table('consecutivos')->where('id', $fila->id)->update(['ultimo' => $numero, 'updated_at' => now()]);

            return $numero;
        });
    }

    /** MET-2026-00001 */
    public function codigoDeOrden(): string
    {
        $anio = now()->year;

        return sprintf('MET-%d-%05d', $anio, $this->siguiente('MET', $anio));
    }
}
