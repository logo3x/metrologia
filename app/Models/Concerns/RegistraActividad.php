<?php

namespace App\Models\Concerns;

use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Auditoría (RNF-01): cada creación, cambio, borrado o restauración queda en
 * `activity_log` con quién, cuándo y qué cambió, descrito en español.
 * El modelo define `$nombreDeLog` (p. ej. 'clientes').
 */
trait RegistraActividad
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName(static::$nombreDeLog)
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(fn (string $evento) => match ($evento) {
                'created' => 'Creó',
                'updated' => 'Modificó',
                'deleted' => 'Eliminó',
                'restored' => 'Restauró',
                default => $evento,
            });
    }
}
