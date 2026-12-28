<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una captura del modo campo ya aplicada: su UUID evita aplicarla dos veces. */
#[Table('sincronizaciones_campo')]
#[Fillable(['uuid', 'user_id', 'item_orden_id', 'calibracion_id', 'capturado_at'])]
class SincronizacionCampo extends Model
{
    protected function casts(): array
    {
        return ['capturado_at' => 'datetime'];
    }

    public function calibracion(): BelongsTo
    {
        return $this->belongsTo(Calibracion::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
