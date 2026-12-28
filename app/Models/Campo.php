<?php

namespace App\Models;

use App\Models\Concerns\RegistraActividad;
use Database\Factories\CampoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['contrato_id', 'codigo', 'nombre', 'ubicacion', 'activo'])]
class Campo extends Model
{
    /** @use HasFactory<CampoFactory> */
    use HasFactory, RegistraActividad, SoftDeletes;

    protected static string $nombreDeLog = 'clientes';

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (Campo $campo): void {
            $campo->nombre = static::limpiarNombre($campo->nombre);
            $campo->codigo = filled($campo->codigo) ? mb_strtoupper(trim($campo->codigo)) : null;
        });
    }

    /** Quita espacios de más, incluidos los invisibles (no separables, de ancho cero). */
    public static function limpiarNombre(?string $nombre): string
    {
        return trim(preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', ' ', (string) $nombre));
    }

    public function contrato(): BelongsTo
    {
        return $this->belongsTo(Contrato::class);
    }

    public function instrumentos(): HasMany
    {
        return $this->hasMany(Instrumento::class);
    }

    /** Con instrumentos u órdenes no se borra: se desactiva. */
    public function estaEnUso(): bool
    {
        return $this->instrumentos()->withTrashed()->exists()
            || OrdenTrabajo::withTrashed()->where('campo_id', $this->getKey())->exists();
    }

    public function scopeDelAlcanceDe(Builder $consulta, ?User $user): Builder
    {
        if ($user?->veTodoElLaboratorio()) {
            return $consulta;
        }

        return $consulta->whereHas('contrato', fn (Builder $c) => $c->where('cliente_id', $user?->cliente_id ?? 0));
    }

    public function esDelAlcanceDe(?User $user): bool
    {
        return (bool) $user?->veTodoElLaboratorio()
            || ($user?->cliente_id !== null && $user->cliente_id === $this->contrato?->cliente_id);
    }
}
