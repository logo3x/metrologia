<?php

namespace App\Models;

use App\Enums\EstadoOrden;
use App\Models\Concerns\RegistraActividad;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Un instrumento dentro de una OT, con su propio estado y su recepción:
 * checklist (copia de los puntos con su resultado), accesorios, novedades y
 * fotos.
 */
#[Table('items_orden')]
#[Fillable([
    'orden_trabajo_id', 'instrumento_id', 'metrologo_id', 'estado', 'checklist',
    'accesorios', 'observaciones_recepcion', 'fotos',
])]
class ItemOrden extends Model
{
    use RegistraActividad;

    protected static string $nombreDeLog = 'ordenes';

    protected function casts(): array
    {
        return [
            'estado' => EstadoOrden::class,
            'checklist' => 'array',
            'fotos' => 'array',
        ];
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(OrdenTrabajo::class, 'orden_trabajo_id');
    }

    public function instrumento(): BelongsTo
    {
        return $this->belongsTo(Instrumento::class)->withTrashed();
    }

    public function metrologo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'metrologo_id');
    }

    public function calibracion(): HasOne
    {
        return $this->hasOne(Calibracion::class);
    }

    /** Puntos del checklist con novedad. @return list<string> */
    public function novedades(): array
    {
        return collect($this->checklist ?? [])
            ->where('resultado', 'novedad')
            ->pluck('punto')
            ->values()
            ->all();
    }
}
