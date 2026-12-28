<?php

namespace App\Models;

use App\Enums\EstadoOrden;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un paso de la línea de tiempo. Solo se escribe; nunca se edita ni se borra.
 * `publico` decide si lo verá el cliente en el seguimiento (Fase 2).
 */
#[Table('historial_estados_orden')]
#[Fillable(['orden_trabajo_id', 'item_orden_id', 'estado', 'comentario', 'publico', 'usuario_id'])]
class HistorialEstadoOrden extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'estado' => EstadoOrden::class,
            'publico' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(OrdenTrabajo::class, 'orden_trabajo_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ItemOrden::class, 'item_orden_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
