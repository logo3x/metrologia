<?php

namespace App\Models;

use App\Enums\TipoCliente;
use App\Enums\TipoDocumento;
use App\Models\Concerns\RegistraActividad;
use App\Support\Nit;
use Database\Factories\ClienteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'tipo', 'nombre', 'tipo_documento', 'numero_documento', 'email', 'telefono',
    'direccion', 'ciudad', 'observaciones', 'activo',
])]
class Cliente extends Model
{
    /** @use HasFactory<ClienteFactory> */
    use HasFactory, RegistraActividad, SoftDeletes;

    protected static string $nombreDeLog = 'clientes';

    protected function casts(): array
    {
        return [
            'tipo' => TipoCliente::class,
            'tipo_documento' => TipoDocumento::class,
            'activo' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // El documento se guarda normalizado y, si es NIT, con su dígito de
        // verificación calculado (nunca el que escriba la persona).
        static::saving(function (Cliente $cliente): void {
            if (blank($cliente->numero_documento)) {
                $cliente->numero_documento = null;
                $cliente->digito_verificacion = null;

                return;
            }

            if ($cliente->tipo_documento === TipoDocumento::Nit) {
                $nit = Nit::leer($cliente->numero_documento);
                if ($nit !== null) {
                    $cliente->numero_documento = $nit[0];
                    $cliente->digito_verificacion = Nit::digitoVerificacion($nit[0]);
                }

                return;
            }

            $cliente->numero_documento = User::normalizarDocumento($cliente->numero_documento);
            $cliente->digito_verificacion = null;
        });

        static::saving(function (Cliente $cliente): void {
            $cliente->email = filled($cliente->email) ? mb_strtolower(trim($cliente->email)) : null;
        });
    }

    public function contactos(): HasMany
    {
        return $this->hasMany(ContactoCliente::class);
    }

    public function contratos(): HasMany
    {
        return $this->hasMany(Contrato::class);
    }

    public function instrumentos(): HasMany
    {
        return $this->hasMany(Instrumento::class);
    }

    public function ordenes(): HasMany
    {
        return $this->hasMany(OrdenTrabajo::class);
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** «NIT 900.123.456-8», «CC 1098765432» o null. */
    public function documentoFormateado(): ?string
    {
        if ($this->numero_documento === null || $this->tipo_documento === null) {
            return null;
        }

        $numero = $this->tipo_documento === TipoDocumento::Nit
            ? Nit::formatear($this->numero_documento, $this->digito_verificacion)
            : $this->numero_documento;

        return $this->tipo_documento->abreviatura().' '.$numero;
    }

    /** Con contratos, instrumentos, órdenes o cuentas del portal no se borra: se desactiva. */
    public function estaEnUso(): bool
    {
        return $this->contratos()->withTrashed()->exists()
            || $this->instrumentos()->withTrashed()->exists()
            || $this->ordenes()->withTrashed()->exists()
            || $this->usuarios()->exists();
    }

    /** El personal del laboratorio ve todos; una cuenta del portal, solo su cliente. */
    public function scopeDelAlcanceDe(Builder $consulta, ?User $user): Builder
    {
        if ($user?->veTodoElLaboratorio()) {
            return $consulta;
        }

        return $consulta->whereKey($user?->cliente_id ?? 0);
    }

    public function esDelAlcanceDe(?User $user): bool
    {
        return (bool) $user?->veTodoElLaboratorio() || ($user?->cliente_id !== null && $user->cliente_id === $this->getKey());
    }
}
