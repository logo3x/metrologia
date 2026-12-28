<?php

namespace App\Models;

use App\Enums\EstadoCertificado;
use App\Enums\VigenciaCalibracion;
use App\Models\Concerns\RegistraActividad;
use Database\Factories\InstrumentoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'cliente_id', 'contrato_id', 'campo_id', 'magnitud_id', 'descripcion', 'marca', 'modelo',
    'numero_serie', 'tag', 'rango', 'resolucion', 'intervalo_calibracion_meses', 'observaciones', 'activo',
])]
class Instrumento extends Model
{
    /** @use HasFactory<InstrumentoFactory> */
    use HasFactory, RegistraActividad, SoftDeletes;

    protected static string $nombreDeLog = 'instrumentos';

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'intervalo_calibracion_meses' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Serie y TAG sin espacios sobrantes y en mayúsculas: «ab-12 » y
        // «AB-12» son el mismo equipo. Vacío se guarda como null.
        static::saving(function (Instrumento $instrumento): void {
            foreach (['numero_serie', 'tag'] as $campo) {
                $valor = mb_strtoupper(trim((string) $instrumento->{$campo}));
                $instrumento->{$campo} = $valor === '' ? null : $valor;
            }

            // El campo debe ser del contrato elegido; sin contrato, no hay campo.
            if ($instrumento->contrato_id === null) {
                $instrumento->campo_id = null;
            }
        });
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function contrato(): BelongsTo
    {
        return $this->belongsTo(Contrato::class);
    }

    public function campo(): BelongsTo
    {
        return $this->belongsTo(Campo::class);
    }

    public function magnitud(): BelongsTo
    {
        return $this->belongsTo(Magnitud::class);
    }

    public function itemsOrden(): HasMany
    {
        return $this->hasMany(ItemOrden::class);
    }

    /** «Manómetro · WIKA 232.50 · S/N 12345». */
    public function nombreCompleto(): string
    {
        return collect([$this->descripcion, $this->identificacion() ?: null])->filter()->implode(' · ');
    }

    /** Marca, modelo, serie y TAG: para mostrar debajo de la descripción sin repetirla. */
    public function identificacion(): string
    {
        return collect([
            trim($this->marca.' '.$this->modelo) ?: null,
            $this->numero_serie ? 'S/N '.$this->numero_serie : null,
            $this->tag ? 'TAG '.$this->tag : null,
        ])->filter()->implode(' · ');
    }

    public function certificados(): HasMany
    {
        return $this->hasMany(Certificado::class);
    }

    /** El último certificado emitido (no anulado): de él sale la próxima calibración. */
    public function certificadoVigente(): HasOne
    {
        return $this->hasOne(Certificado::class)->ofMany(['emitido_at' => 'max', 'id' => 'max'], fn ($q) => $q->where('estado', EstadoCertificado::Emitido->value));
    }

    /** Semáforo de la calibración del equipo. */
    public function vigenciaCalibracion(): VigenciaCalibracion
    {
        return $this->certificadoVigente?->vigencia() ?? VigenciaCalibracion::SinCertificado;
    }

    /** Opciones del filtro por semáforo de calibración. */
    public const FILTRO_VIGENCIA = [
        'por_vencer' => 'Vence en 30 días',
        'vencida' => 'Vencida',
        'vigente' => 'Vigente',
        'sin_certificado' => 'Sin certificado',
    ];

    /**
     * Por semáforo de su último certificado emitido: por_vencer, vencida,
     * vigente o sin_certificado. Cualquier otro valor no filtra.
     */
    public function scopeConVigencia(Builder $consulta, ?string $estado): Builder
    {
        $ultimo = fn (Builder $q) => $q->emitidos()->ultimoDelEquipo();
        $limite = today()->addDays(VigenciaCalibracion::DIAS_POR_VENCER);

        return match ($estado) {
            'por_vencer' => $consulta->whereHas('certificados', fn (Builder $q) => $ultimo($q)
                ->whereDate('vigente_hasta', '>=', today())
                ->whereDate('vigente_hasta', '<=', $limite)),
            'vencida' => $consulta->whereHas('certificados', fn (Builder $q) => $ultimo($q)->whereDate('vigente_hasta', '<', today())),
            'vigente' => $consulta->whereHas('certificados', fn (Builder $q) => $ultimo($q)->where(fn (Builder $v) => $v
                ->whereNull('vigente_hasta')
                ->orWhereDate('vigente_hasta', '>', $limite))),
            'sin_certificado' => $consulta->whereDoesntHave('certificados', fn (Builder $q) => $q->emitidos()),
            default => $consulta,
        };
    }

    /** Ya pasó por el laboratorio: no se borra, se desactiva. */
    public function estaEnUso(): bool
    {
        return $this->itemsOrden()->exists();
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
}
