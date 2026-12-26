<?php

namespace App\Actions\Usuarios;

use App\Enums\RolSistema;
use App\Models\User;
use App\Services\Seguridad\CambioDeContrasena;
use App\Services\Seguridad\JerarquiaUsuarios;
use Illuminate\Support\Facades\DB;

/**
 * Crea y actualiza cuentas desde el panel aplicando la jerarquía. Las
 * páginas de Filament solo le pasan lo que llegó en el formulario.
 */
class GuardarUsuario
{
    public function __construct(
        private readonly JerarquiaUsuarios $jerarquia,
        private readonly CambioDeContrasena $contrasenas,
    ) {}

    /**
     * Toda contraseña que pone otra persona es temporal.
     *
     * @param  array<string, mixed>  $datos
     */
    public function crear(User $quien, array $datos): User
    {
        $asignacion = $this->jerarquia->ajustarAsignacion($quien, $datos);

        return DB::transaction(function () use ($quien, $datos, $asignacion) {
            $user = User::create([
                ...$this->datosPersonales($datos),
                'cliente_id' => $asignacion['cliente_id'],
                'activo' => (bool) ($datos['activo'] ?? true),
                'password' => $datos['password'],
                'debe_cambiar_contrasena' => true,
            ]);

            $user->syncRoles($asignacion['roles']);
            $this->anotarRoles($user, [], $asignacion['roles']);
            $this->contrasenas->puestaPorOtro($user, $datos['password'], $quien);

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return bool true si la contraseña anterior dejó de valer porque la
     *              persona ganó un rol o cambió de cliente sin contraseña nueva.
     */
    public function actualizar(User $quien, User $user, array $datos): bool
    {
        $esPropia = $quien->is($user);
        $rolesAntes = $user->getRoleNames()->all();
        $clienteAntes = $user->cliente_id;

        // En la propia ficha no se cambian rol, cliente ni estado, aunque la
        // petición los traiga.
        $asignacion = $esPropia
            ? ['roles' => $rolesAntes, 'cliente_id' => $clienteAntes]
            : $this->jerarquia->ajustarAsignacion($quien, $datos);

        return DB::transaction(function () use ($quien, $user, $datos, $esPropia, $rolesAntes, $clienteAntes, $asignacion) {
            $user->fill($this->datosPersonales($datos));
            $user->cliente_id = $asignacion['cliente_id'];
            if (! $esPropia) {
                $user->activo = (bool) ($datos['activo'] ?? $user->activo);
            }
            $user->save();

            $user->syncRoles($asignacion['roles']);
            $this->anotarRoles($user, $rolesAntes, $asignacion['roles']);

            $nueva = $datos['password'] ?? null;

            if (filled($nueva)) {
                $esPropia
                    ? $this->contrasenas->hechoPorLaDuena($user, $nueva)
                    : $this->contrasenas->puestaPorOtro($user, $nueva, $quien);

                return false;
            }

            // Un jefe anterior pudo haber puesto esa contraseña y seguiría
            // entrando con los permisos nuevos: se anula.
            $ganoRol = array_diff($asignacion['roles'], $rolesAntes) !== [];
            $cambioDeCliente = $clienteAntes !== null && $clienteAntes !== $asignacion['cliente_id'];

            if (! $esPropia && ($ganoRol || $cambioDeCliente)) {
                $this->contrasenas->anular($user, $quien);

                return true;
            }

            return false;
        });
    }

    /** @return array<string, mixed> */
    private function datosPersonales(array $datos): array
    {
        return [
            'name' => $datos['name'],
            'email' => $datos['email'] ?? null,
            'documento_identidad' => $datos['documento_identidad'] ?? null,
        ];
    }

    private function anotarRoles(User $user, array $antes, array $despues): void
    {
        sort($antes);
        sort($despues);

        if ($antes === $despues) {
            return;
        }

        activity('usuarios')
            ->performedOn($user)
            ->event('roles')
            ->withProperties([
                'antes' => array_map(RolSistema::etiqueta(...), $antes),
                'despues' => array_map(RolSistema::etiqueta(...), $despues),
            ])
            ->log('Cambió los roles');
    }
}
