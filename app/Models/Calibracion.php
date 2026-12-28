<?php

namespace App\Models;

use App\Enums\EstadoCalibracion;
use App\Enums\EstadoCertificado;
use App\Enums\ResultadoCalibracion;
use App\Enums\TipoHojaCalculo;
use App\Models\Concerns\RegistraActividad;
use Database\Factories\CalibracionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Registro de calibración de un instrumento de una OT (RF-08). Lo hace un
 * metrólogo y lo aprueba otra persona (RF-09). Aprobado, no se edita.
 *
 * Cada punto de `puntos` lo calcula App\Services\Calibraciones\HojaDeCalculo:
 * referencia, lecturas (y en descenso), promedio, error, repetibilidad,
 * histéresis, contribuciones, u combinada, k, U y conformidad.
 */
#[Table('calibraciones')]
#[Fillable([
    'item_orden_id', 'metrologo_id', 'aprobador_id', 'estado', 'procedimiento', 'temperatura_ambiente',
    'humedad_relativa', 'unidad', 'puntos', 'resultado', 'hoja_calculo', 'observaciones',
    'fecha_calibracion', 'proxima_calibracion', 'enviada_revision_at', 'aprobada_at', 'motivo_devolucion',
    'tipo_hoja', 'resolucion', 'incertidumbre_patron', 'k_patron', 'factor_cobertura', 'emp', 'contribuciones',
    'sincronizada_campo',
])]
class Calibracion extends Model
{
    /** @use HasFactory<CalibracionFactory> */
    use HasFactory, RegistraActividad;

    protected static string $nombreDeLog = 'calibraciones';

    protected function casts(): array
    {
        return [
            'estado' => EstadoCalibracion::class,
            'resultado' => ResultadoCalibracion::class,
            'tipo_hoja' => TipoHojaCalculo::class,
            'puntos' => 'array',
            'contribuciones' => 'array',
            'resolucion' => 'float',
            'incertidumbre_patron' => 'float',
            'k_patron' => 'float',
            'factor_cobertura' => 'float',
            'emp' => 'float',
            'sincronizada_campo' => 'boolean',
            'temperatura_ambiente' => 'decimal:2',
            'humedad_relativa' => 'decimal:2',
            'fecha_calibracion' => 'date',
            'proxima_calibracion' => 'date',
            'enviada_revision_at' => 'datetime',
            'aprobada_at' => 'datetime',
        ];
    }

    public function certificados(): HasMany
    {
        return $this->hasMany(Certificado::class);
    }

    /** El certificado emitido (no anulado) de esta calibración, si lo hay. */
    public function certificado(): HasOne
    {
        return $this->hasOne(Certificado::class)->ofMany(['id' => 'max'], fn ($q) => $q->where('estado', EstadoCertificado::Emitido->value));
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ItemOrden::class, 'item_orden_id');
    }

    public function metrologo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'metrologo_id');
    }

    public function aprobador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobador_id');
    }

    public function patrones(): BelongsToMany
    {
        return $this->belongsToMany(Patron::class, 'calibracion_patron')
            ->withPivot(['numero_certificado', 'vencimiento_al_usarlo'])
            ->withTrashed();
    }

    public function esDelAlcanceDe(?User $user): bool
    {
        return (bool) $user?->veTodoElLaboratorio();
    }
}
