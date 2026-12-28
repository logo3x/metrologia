<?php

namespace App\Models;

use App\Enums\Permiso;
use App\Enums\RolSistema;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'name',
    'email',
    'documento_identidad',
    'cliente_id',
    'password',
    'activo',
    'debe_cambiar_contrasena',
    'recibe_copia_semanal',
    'firma',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, LogsActivity, Notifiable;

    /** Cédula, NIT o pasaporte ya normalizado: solo dígitos y letras mayúsculas. */
    public const FORMATO_DOCUMENTO = '/^[0-9A-Z]{5,20}$/';

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'activo' => 'boolean',
            'debe_cambiar_contrasena' => 'boolean',
            'recibe_copia_semanal' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Al desactivar una cuenta se cierran sus sesiones abiertas. Aunque
        // quedara alguna, `canAccessPanel()` la rechaza en el siguiente clic.
        static::updated(function (User $user): void {
            if ($user->wasChanged('activo') && ! $user->activo) {
                DB::table('sessions')->where('user_id', $user->getKey())->delete();
            }
        });
    }

    /**
     * Quita espacios, puntos y guiones y pasa a mayúsculas:
     * «1.098.765.432» y «1098765432» son la misma cédula.
     */
    public static function normalizarDocumento(?string $documento): ?string
    {
        if ($documento === null) {
            return null;
        }

        $limpio = strtoupper(preg_replace('/[\s.\-]+/u', '', $documento));

        return $limpio === '' ? null : $limpio;
    }

    /**
     * Busca por correo (si lleva @, en minúsculas) o por cédula normalizada.
     * Lo que no se puede leer como cédula no encuentra a nadie: nunca
     * coincide con las cuentas que no tienen cédula.
     */
    public function scopePorIdentificador(Builder $consulta, string $identificador): Builder
    {
        $identificador = trim($identificador);

        if (str_contains($identificador, '@')) {
            return $consulta->where('email', mb_strtolower($identificador));
        }

        $documento = static::normalizarDocumento($identificador);

        if ($documento === null || ! preg_match(self::FORMATO_DOCUMENTO, $documento)) {
            return $consulta->whereRaw('1 = 0');
        }

        return $consulta->where('documento_identidad', $documento);
    }

    /** Se guarda normalizada la escriba quien la escriba (panel, consola o importación). */
    protected function documentoIdentidad(): Attribute
    {
        return Attribute::make(
            set: fn (?string $valor) => static::normalizarDocumento($valor),
        );
    }

    /** Correo en minúsculas; vacío se guarda como null (choca con el índice único). */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: function (?string $valor) {
                $valor = $valor === null ? null : mb_strtolower(trim($valor));

                return $valor === '' ? null : $valor;
            },
        );
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->activo) {
            return false;
        }

        $permiso = match ($panel->getId()) {
            'admin' => Permiso::AccederPanelAdmin,
            'portal' => Permiso::AccederPortalClientes,
            default => null,
        };

        if ($permiso === null) {
            return false;
        }

        // Una cuenta del portal sin cliente no vería nada: no entra.
        if ($panel->getId() === 'portal' && $this->cliente_id === null && ! $this->esSuperAdmin()) {
            return false;
        }

        try {
            return $this->hasPermissionTo($permiso->value);
        } catch (PermissionDoesNotExist) {
            // Despliegue sin sembrar los permisos: se niega en vez de romper.
            return false;
        }
    }

    /** Solo las cuentas del portal tienen cliente. */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /**
     * La pregunta de alcance de todo el sistema: el personal del laboratorio
     * ve los datos de todos los clientes; una cuenta del portal, solo los
     * de su cliente.
     */
    public function veTodoElLaboratorio(): bool
    {
        return $this->hasAnyRole(array_map(fn (RolSistema $r) => $r->value, RolSistema::personalDelLaboratorio()));
    }

    /** Administra la plataforma y ve todo el laboratorio. */
    public function esAdministrador(): bool
    {
        return $this->hasAnyRole(array_map(fn (RolSistema $r) => $r->value, RolSistema::administradores()));
    }

    public function esSuperAdmin(): bool
    {
        return $this->hasRole(RolSistema::SuperAdmin->value);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('usuarios')
            ->logOnly(['name', 'email', 'documento_identidad', 'activo', 'debe_cambiar_contrasena', 'recibe_copia_semanal'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(fn (string $evento) => match ($evento) {
                'created' => 'Creó la cuenta',
                'updated' => 'Modificó la cuenta',
                'deleted' => 'Eliminó la cuenta',
                default => $evento,
            });
    }
}
