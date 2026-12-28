<?php

namespace App\Models;

use App\Models\Concerns\RegistraActividad;
use Database\Factories\EnlaceCortoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Enlace corto propio: /e/{codigo} redirige al destino y cuenta las visitas.
 * Los crea el personal (impresos, correos, QR de afiches) o el sistema para
 * un registro (`enlazable`). El código no distingue mayúsculas.
 */
#[Table('enlaces_cortos')]
#[Fillable(['codigo', 'destino', 'titulo', 'enlazable_type', 'enlazable_id', 'vence_at', 'activo', 'creado_por'])]
class EnlaceCorto extends Model
{
    /** @use HasFactory<EnlaceCortoFactory> */
    use HasFactory, RegistraActividad;

    protected static string $nombreDeLog = 'enlaces';

    protected function casts(): array
    {
        return [
            'visitas' => 'integer',
            'ultima_visita_at' => 'datetime',
            'vence_at' => 'datetime',
            'activo' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (EnlaceCorto $enlace): void {
            $enlace->codigo = mb_strtoupper(trim((string) $enlace->codigo));
        });
    }

    public function enlazable(): MorphTo
    {
        return $this->morphTo();
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function estaVencido(): bool
    {
        return $this->vence_at !== null && $this->vence_at->isPast();
    }

    public function estaDisponible(): bool
    {
        return $this->activo && ! $this->estaVencido();
    }

    /** Activos y sin vencer. */
    public function scopeDisponibles(Builder $consulta): Builder
    {
        return $consulta->where('activo', true)
            ->where(fn (Builder $q) => $q->whereNull('vence_at')->orWhere('vence_at', '>', now()));
    }
}
