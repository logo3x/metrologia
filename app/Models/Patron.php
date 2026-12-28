<?php

namespace App\Models;

use App\Enums\EstadoPatron;
use App\Models\Concerns\RegistraActividad;
use Carbon\CarbonInterface;
use Database\Factories\PatronFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Equipo patrón del laboratorio (RF-07). */
#[Table('patrones')]
#[Fillable([
    'codigo', 'nombre', 'magnitud_id', 'marca', 'modelo', 'numero_serie', 'rango', 'incertidumbre',
    'numero_certificado', 'laboratorio_calibrador', 'fecha_calibracion', 'fecha_vencimiento',
    'archivo_certificado', 'en_mantenimiento', 'activo', 'observaciones',
])]
class Patron extends Model
{
    /** @use HasFactory<PatronFactory> */
    use HasFactory, RegistraActividad, SoftDeletes;

    /** Días antes del vencimiento en que se avisa. */
    public const DIAS_DE_AVISO = 30;

    protected static string $nombreDeLog = 'patrones';

    protected function casts(): array
    {
        return [
            'fecha_calibracion' => 'date',
            'fecha_vencimiento' => 'date',
            'en_mantenimiento' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Patron $patron): void {
            $patron->codigo = mb_strtoupper(trim((string) $patron->codigo));
        });
    }

    public function magnitud(): BelongsTo
    {
        return $this->belongsTo(Magnitud::class);
    }

    public function calibraciones(): BelongsToMany
    {
        return $this->belongsToMany(Calibracion::class, 'calibracion_patron');
    }

    /** Estado en una fecha (hoy, si no se da): el de la calibración que lo usa. */
    public function estadoEl(?CarbonInterface $fecha = null): EstadoPatron
    {
        $fecha = ($fecha ?? now())->copy()->startOfDay();

        return match (true) {
            ! $this->activo => EstadoPatron::Inactivo,
            $this->en_mantenimiento => EstadoPatron::EnMantenimiento,
            $this->fecha_vencimiento->lt($fecha) => EstadoPatron::Vencido,
            $this->fecha_vencimiento->lte($fecha->copy()->addDays(self::DIAS_DE_AVISO)) => EstadoPatron::PorVencer,
            default => EstadoPatron::Vigente,
        };
    }

    public function estado(): EstadoPatron
    {
        return $this->estadoEl();
    }

    /** Vencidos o por vencer en los próximos 30 días, entre los activos. */
    public function scopeRequierenAtencion(Builder $consulta): Builder
    {
        return $consulta->where('activo', true)
            ->whereDate('fecha_vencimiento', '<=', now()->addDays(self::DIAS_DE_AVISO));
    }

    /** Ya se usó en calibraciones: no se borra, se desactiva. */
    public function estaEnUso(): bool
    {
        return $this->calibraciones()->exists();
    }
}
