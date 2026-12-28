<?php

namespace App\Models;

use App\Enums\EstadoCertificado;
use App\Enums\VigenciaCalibracion;
use App\Models\Concerns\RegistraActividad;
use Carbon\CarbonInterface;
use Database\Factories\CertificadoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Certificado de calibración emitido (RF-10). Inmutable: solo se puede
 * anular (con motivo). Nunca se borra.
 */
#[Table('certificados')]
#[Fillable([
    'numero', 'codigo_verificacion', 'calibracion_id', 'instrumento_id', 'cliente_id', 'firmado_por',
    'fecha_calibracion', 'vigente_hasta', 'emitido_at', 'archivo', 'hash_sha256', 'estado',
    'motivo_anulacion', 'anulado_por', 'anulado_at', 'reemplaza_a_id',
])]
class Certificado extends Model
{
    /** @use HasFactory<CertificadoFactory> */
    use HasFactory, RegistraActividad;

    /** Lo único que cambia después de emitido: la anulación. */
    private const CAMBIABLES = ['estado', 'motivo_anulacion', 'anulado_por', 'anulado_at', 'updated_at'];

    protected static string $nombreDeLog = 'certificados';

    protected function casts(): array
    {
        return [
            'estado' => EstadoCertificado::class,
            'fecha_calibracion' => 'date',
            'vigente_hasta' => 'date',
            'emitido_at' => 'datetime',
            'anulado_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Certificado $certificado): void {
            $prohibidos = array_diff(array_keys($certificado->getDirty()), self::CAMBIABLES);

            if ($prohibidos !== []) {
                throw new LogicException('Un certificado emitido no se modifica: se anula y se emite otro.');
            }
        });

        static::deleting(fn () => false);
    }

    public function calibracion(): BelongsTo
    {
        return $this->belongsTo(Calibracion::class);
    }

    public function instrumento(): BelongsTo
    {
        return $this->belongsTo(Instrumento::class)->withTrashed();
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class)->withTrashed();
    }

    public function firmante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'firmado_por');
    }

    public function anuladoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'anulado_por');
    }

    public function reemplazaA(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reemplaza_a_id');
    }

    public function reemplazadoPor(): HasOne
    {
        return $this->hasOne(self::class, 'reemplaza_a_id');
    }

    public function avisos(): HasMany
    {
        return $this->hasMany(AvisoVencimiento::class);
    }

    public function estaAnulado(): bool
    {
        return $this->estado === EstadoCertificado::Anulado;
    }

    public function vigenciaEl(?CarbonInterface $fecha = null): VigenciaCalibracion
    {
        $fecha = ($fecha ?? today())->copy()->startOfDay();

        return match (true) {
            $this->estaAnulado() => VigenciaCalibracion::Anulada,
            $this->vigente_hasta === null => VigenciaCalibracion::SinVencimiento,
            $this->vigente_hasta->lt($fecha) => VigenciaCalibracion::Vencida,
            $this->vigente_hasta->lte($fecha->copy()->addDays(VigenciaCalibracion::DIAS_POR_VENCER)) => VigenciaCalibracion::PorVencer,
            default => VigenciaCalibracion::Vigente,
        };
    }

    public function vigencia(): VigenciaCalibracion
    {
        return $this->vigenciaEl();
    }

    /** Días que faltan para la próxima calibración (negativo si ya venció). */
    public function diasParaVencer(): ?int
    {
        return $this->vigente_hasta === null ? null : (int) today()->diffInDays($this->vigente_hasta, false);
    }

    public function scopeEmitidos(Builder $consulta): Builder
    {
        return $consulta->where('estado', EstadoCertificado::Emitido->value);
    }

    /** Solo el último certificado emitido de cada equipo: si se recalibró, el anterior ya no cuenta. */
    public function scopeUltimoDelEquipo(Builder $consulta): Builder
    {
        return $consulta->whereNotExists(fn ($q) => $q->selectRaw('1')
            ->from('certificados as posterior')
            ->whereColumn('posterior.instrumento_id', 'certificados.instrumento_id')
            ->where('posterior.estado', EstadoCertificado::Emitido->value)
            ->whereColumn('posterior.id', '>', 'certificados.id'));
    }

    /** Último certificado de equipos activos, con próxima calibración dentro de `$dias` días o ya vencida. */
    public function scopePorVencer(Builder $consulta, int $dias = VigenciaCalibracion::DIAS_POR_VENCER): Builder
    {
        return $consulta->emitidos()
            ->ultimoDelEquipo()
            ->whereNotNull('vigente_hasta')
            ->whereDate('vigente_hasta', '<=', today()->addDays($dias))
            ->whereHas('instrumento', fn ($q) => $q->where('activo', true));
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

    /** Código como se escribe en la URL corta (sin el prefijo VER-). */
    public static function normalizarCodigo(string $codigo): string
    {
        $limpio = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $codigo));

        if (str_starts_with($limpio, 'VER')) {
            $limpio = substr($limpio, 3);
        }

        return 'VER-'.$limpio;
    }
}
