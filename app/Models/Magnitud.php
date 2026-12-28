<?php

namespace App\Models;

use App\Enums\TipoHojaCalculo;
use App\Models\Concerns\RegistraActividad;
use Database\Factories\MagnitudFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Magnitud que calibra el laboratorio, con su hoja de cálculo: cómo se toman
 * las lecturas, cuántas por punto, el procedimiento y si está en el alcance
 * de la acreditación ONAC.
 */
#[Table('magnitudes')]
#[Fillable(['nombre', 'unidad', 'tipo_hoja', 'lecturas_por_punto', 'procedimiento', 'acreditada', 'activo'])]
class Magnitud extends Model
{
    /** @use HasFactory<MagnitudFactory> */
    use HasFactory, RegistraActividad;

    protected static string $nombreDeLog = 'catalogos';

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'acreditada' => 'boolean',
            'tipo_hoja' => TipoHojaCalculo::class,
            'lecturas_por_punto' => 'integer',
        ];
    }

    public function instrumentos(): HasMany
    {
        return $this->hasMany(Instrumento::class);
    }

    /** Con instrumentos no se borra: se desactiva. */
    public function estaEnUso(): bool
    {
        return $this->instrumentos()->withTrashed()->exists();
    }
}
