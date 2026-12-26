<?php

namespace App\Services\Seguridad;

use App\Enums\RolSistema;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Toda la delegación de cuentas sale de aquí:
 * nadie se sube de nivel, nadie da un rol que no tiene derecho a dar y nadie
 * se gestiona a sí mismo. Se aplica en el servidor aunque el formulario lo
 * traiga deshabilitado (protege de una petición manipulada).
 *
 * - Superadministrador: todos los roles y todas las cuentas.
 * - Administrador: todos los roles menos superadministrador; no toca cuentas
 *   de superadministrador.
 * - Recepción: solo crea y edita cuentas del portal (rol Cliente).
 * - Resto: nada.
 */
class JerarquiaUsuarios
{
    /** @return list<RolSistema> */
    public function rolesAsignables(User $quien): array
    {
        if ($quien->esSuperAdmin()) {
            return RolSistema::cases();
        }

        if ($quien->hasRole(RolSistema::Admin->value)) {
            return array_values(array_filter(RolSistema::cases(), fn (RolSistema $r) => $r !== RolSistema::SuperAdmin));
        }

        if ($quien->hasRole(RolSistema::Recepcion->value)) {
            return [RolSistema::Cliente];
        }

        return [];
    }

    /** @return list<string> */
    public function nombresAsignables(User $quien): array
    {
        return array_map(fn (RolSistema $r) => $r->value, $this->rolesAsignables($quien));
    }

    public function puedeGestionar(User $quien, User $otro): bool
    {
        if ($quien->esSuperAdmin()) {
            return true;
        }

        if ($quien->hasRole(RolSistema::Admin->value)) {
            return ! $otro->esSuperAdmin();
        }

        if ($quien->is($otro)) {
            return false;
        }

        $asignables = $this->nombresAsignables($quien);

        if ($asignables === []) {
            return false;
        }

        // Solo cuentas cuyos roles podría haber dado él mismo.
        return $otro->getRoleNames()->diff($asignables)->isEmpty();
    }

    /** El listado de Usuarios muestra exactamente las cuentas que puede gestionar. */
    public function aplicarAlcance(Builder $consulta, User $quien): Builder
    {
        if ($quien->esSuperAdmin()) {
            return $consulta;
        }

        if ($quien->hasRole(RolSistema::Admin->value)) {
            return $consulta->whereDoesntHave('roles', fn (Builder $r) => $r->where('name', RolSistema::SuperAdmin->value));
        }

        $asignables = $this->nombresAsignables($quien);

        if ($asignables === []) {
            return $consulta->whereRaw('1 = 0');
        }

        return $consulta
            ->whereKeyNot($quien->getKey())
            ->whereDoesntHave('roles', fn (Builder $r) => $r->whereNotIn('name', $asignables));
    }

    /**
     * Deja los datos de asignación coherentes antes de guardar:
     * - los roles deben ser asignables por quien guarda;
     * - Cliente no se combina con roles del laboratorio;
     * - una cuenta con rol Cliente necesita su cliente; una del laboratorio no
     *   tiene cliente (se vacía).
     *
     * @param  array{roles?: array<string>, cliente_id?: int|string|null}  $datos
     * @return array{roles: list<string>, cliente_id: int|null}
     *
     * @throws ValidationException
     */
    public function ajustarAsignacion(User $quien, array $datos): array
    {
        $roles = array_values(array_unique(array_filter((array) ($datos['roles'] ?? []))));

        $noPermitidos = array_diff($roles, $this->nombresAsignables($quien));
        if ($noPermitidos !== []) {
            throw ValidationException::withMessages([
                'roles' => 'No puede asignar: '.implode(', ', array_map(RolSistema::etiqueta(...), $noPermitidos)).'.',
            ]);
        }

        $esCliente = in_array(RolSistema::Cliente->value, $roles, true);

        if ($esCliente && count($roles) > 1) {
            throw ValidationException::withMessages([
                'roles' => 'El rol Cliente no se combina con roles del laboratorio.',
            ]);
        }

        $clienteId = filled($datos['cliente_id'] ?? null) ? (int) $datos['cliente_id'] : null;

        if ($esCliente && $clienteId === null) {
            throw ValidationException::withMessages([
                'cliente_id' => 'Una cuenta del portal necesita su cliente.',
            ]);
        }

        return [
            'roles' => $roles,
            'cliente_id' => $esCliente ? $clienteId : null,
        ];
    }
}
