<?php

namespace Database\Seeders;

use App\Enums\Permiso;
use App\Enums\RolSistema;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles y permisos de la plataforma. Idempotente: se puede correr en cada
 * despliegue; crea lo que falte y deja cada rol exactamente con los permisos
 * de `Permiso::matriz()`.
 */
class RolesPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permiso::cases() as $permiso) {
            Permission::firstOrCreate(['name' => $permiso->value, 'guard_name' => 'web']);
        }

        $matriz = Permiso::matriz();

        foreach (RolSistema::cases() as $rol) {
            $permisos = array_keys(array_filter(
                $matriz,
                fn (array $roles) => in_array($rol, $roles, true),
            ));

            Role::firstOrCreate(['name' => $rol->value, 'guard_name' => 'web'])
                ->syncPermissions($permisos);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
