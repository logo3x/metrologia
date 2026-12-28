<?php

namespace App\Models;

use App\Enums\EstadoCotizacion;
use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOrden;
use App\Models\Concerns\RegistraActividad;
use Database\Factories\OrdenTrabajoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Orden de trabajo: una entrega del cliente con uno o varios instrumentos.
 * El código (MET-AAAA-NNNNN) es el de rastreo que recibe el cliente.
 * Nunca se borra: se anula con un motivo.
 */
#[Table('ordenes_trabajo')]
#[Fillable([
    'codigo', 'cliente_id', 'contacto_id', 'contrato_id', 'campo_id', 'estado', 'en_sitio',
    'recibido_por', 'recibido_at', 'entregado_por', 'documento_entregado_por', 'observaciones',
    'estado_cotizacion', 'archivo_cotizacion', 'estado_facturacion', 'archivo_factura', 'motivo_anulacion',
])]
class OrdenTrabajo extends Model
{
    /** @use HasFactory<OrdenTrabajoFactory> */
    use HasFactory, RegistraActividad, SoftDeletes;

    protected static string $nombreDeLog = 'ordenes';

    protected function casts(): array
    {
        return [
            'estado' => EstadoOrden::class,
            'estado_cotizacion' => EstadoCotizacion::class,
            'estado_facturacion' => EstadoFacturacion::class,
            'en_sitio' => 'boolean',
            'recibido_at' => 'datetime',
        ];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function contacto(): BelongsTo
    {
        return $this->belongsTo(ContactoCliente::class, 'contacto_id');
    }

    public function contrato(): BelongsTo
    {
        return $this->belongsTo(Contrato::class);
    }

    public function campo(): BelongsTo
    {
        return $this->belongsTo(Campo::class);
    }

    public function recibidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recibido_por');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ItemOrden::class);
    }

    public function historial(): HasMany
    {
        return $this->hasMany(HistorialEstadoOrden::class)->latest('created_at')->latest('id');
    }

    public function estaAnulada(): bool
    {
        return $this->estado === EstadoOrden::Anulada;
    }

    /** La recepción se puede corregir solo mientras nada ha avanzado. */
    public function recepcionEditable(): bool
    {
        return $this->estado === EstadoOrden::Recibido
            && $this->items()->where('estado', '!=', EstadoOrden::Recibido->value)->doesntExist();
    }

    /** A quién se avisa: el contacto de la OT o, si no tiene correo, el cliente. */
    public function correoDeAviso(): ?string
    {
        return $this->contacto?->email ?: $this->cliente?->email;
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
