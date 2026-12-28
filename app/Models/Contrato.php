<?php

namespace App\Models;

use App\Models\Concerns\RegistraActividad;
use Database\Factories\ContratoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['cliente_id', 'codigo', 'nombre', 'zona', 'fecha_inicio', 'fecha_fin', 'descripcion', 'activo'])]
class Contrato extends Model
{
    /** @use HasFactory<ContratoFactory> */
    use HasFactory, RegistraActividad, SoftDeletes;

    protected static string $nombreDeLog = 'clientes';

    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date',
            'fecha_fin' => 'date',
            'activo' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Contrato $contrato): void {
            $contrato->codigo = mb_strtoupper(trim((string) $contrato->codigo));
            $contrato->zona = filled($contrato->zona) ? trim($contrato->zona) : null;
        });
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function campos(): HasMany
    {
        return $this->hasMany(Campo::class);
    }

    public function instrumentos(): HasMany
    {
        return $this->hasMany(Instrumento::class);
    }

    /** Con campos, instrumentos u órdenes no se borra: se desactiva. */
    public function estaEnUso(): bool
    {
        return $this->campos()->withTrashed()->exists()
            || $this->instrumentos()->withTrashed()->exists()
            || OrdenTrabajo::withTrashed()->where('contrato_id', $this->getKey())->exists();
    }

    public function scopeDelAlcanceDe(Builder $consulta, ?User $user): Builder
    {
        if ($user?->veTodoElLaboratorio()) {
            return $consulta;
        }

        return $consulta->where('cliente_id', $user?->cliente_id ?? 0);
    }

    public function esDelAlcanceDe(?User $user): bool
    {
        return (bool) $user?->veTodoElLaboratorio() || ($user?->cliente_id !== null && $user->cliente_id === $this->cliente_id);
    }

    /** Zonas ya usadas, para sugerirlas al escribir. */
    public static function zonasExistentes(): array
    {
        return static::query()->whereNotNull('zona')->distinct()->orderBy('zona')->pluck('zona')->all();
    }
}
