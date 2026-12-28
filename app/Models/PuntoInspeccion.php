<?php

namespace App\Models;

use App\Models\Concerns\RegistraActividad;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Punto del checklist de recepción. Cada recepción guarda una copia con el
 * nombre del punto, así que renombrar o desactivar uno no cambia las actas
 * ya hechas.
 */
#[Table('puntos_inspeccion')]
#[Fillable(['nombre', 'orden', 'activo'])]
class PuntoInspeccion extends Model
{
    use RegistraActividad;

    protected static string $nombreDeLog = 'catalogos';

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'orden' => 'integer'];
    }

    /** @return Collection<int, string> */
    public static function nombresActivos(): Collection
    {
        return static::query()->where('activo', true)->orderBy('orden')->orderBy('nombre')->pluck('nombre');
    }
}
