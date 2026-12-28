<?php

namespace Database\Seeders;

use App\Enums\TipoHojaCalculo;
use App\Models\Magnitud;
use App\Models\PuntoInspeccion;
use Illuminate\Database\Seeder;

/**
 * Magnitudes y puntos de inspección de partida. Idempotente: crea los que
 * falten y no toca los que el laboratorio ya editó o desactivó. Las
 * magnitudes definitivas las confirma el laboratorio.
 */
class CatalogosLaboratorioSeeder extends Seeder
{
    public const MAGNITUDES = [
        'Presión' => 'psi',
        'Temperatura' => '°C',
        'Masa' => 'g',
        'Dimensional' => 'mm',
        'Eléctrica' => 'V',
        'Flujo' => 'L/min',
        'Volumen' => 'L',
        'Par torsional' => 'N·m',
    ];

    /** Las que se miden subiendo y bajando (histéresis), con 2 lecturas por sentido. */
    public const CON_HISTERESIS = ['Presión', 'Par torsional'];

    public const PUNTOS = [
        'Golpes o abolladuras',
        'Pantalla o carátula',
        'Cables y conectores',
        'Enciende y funciona',
        'Estuche',
        'Sellos o etiquetas anteriores',
        'Limpieza',
    ];

    public function run(): void
    {
        foreach (self::MAGNITUDES as $nombre => $unidad) {
            $histeresis = in_array($nombre, self::CON_HISTERESIS, true);

            Magnitud::firstOrCreate(['nombre' => $nombre], [
                'unidad' => $unidad,
                'tipo_hoja' => $histeresis ? TipoHojaCalculo::Histeresis : TipoHojaCalculo::Comparacion,
                'lecturas_por_punto' => $histeresis ? 2 : 3,
                'activo' => true,
            ]);
        }

        foreach (self::PUNTOS as $orden => $nombre) {
            PuntoInspeccion::firstOrCreate(['nombre' => $nombre], ['orden' => ($orden + 1) * 10, 'activo' => true]);
        }
    }
}
