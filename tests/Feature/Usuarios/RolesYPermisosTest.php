<?php

use App\Enums\Permiso;
use App\Enums\RolSistema;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(fn () => $this->seed(RolesPermissionsSeeder::class));

it('crea los seis roles y todos los permisos', function () {
    expect(Role::pluck('name')->sort()->values()->all())
        ->toBe(collect(RolSistema::cases())->map->value->sort()->values()->all())
        ->and(Permission::count())->toBe(count(Permiso::cases()));
});

it('deja cada rol exactamente con los permisos de la matriz', function (RolSistema $rol) {
    $esperados = collect(Permiso::matriz())
        ->filter(fn (array $roles) => in_array($rol, $roles, true))
        ->keys()->sort()->values()->all();

    expect(Role::findByName($rol->value)->permissions->pluck('name')->sort()->values()->all())
        ->toBe($esperados);
})->with(RolSistema::cases());

it('es idempotente y corrige permisos sobrantes', function () {
    Role::findByName('metrologo')->givePermissionTo(Permiso::EliminarUsuarios->value);

    $this->seed(RolesPermissionsSeeder::class);

    expect(Role::findByName('metrologo')->hasPermissionTo(Permiso::EliminarUsuarios->value))->toBeFalse()
        ->and(Role::count())->toBe(count(RolSistema::cases()));
});

it('el superadministrador tiene todos los permisos', function () {
    expect(Role::findByName('super_admin')->permissions)->toHaveCount(count(Permiso::cases()));
});

it('deja entrar al panel al personal del laboratorio activo', function (RolSistema $rol) {
    $user = User::factory()->conRol($rol)->create();

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeTrue();
})->with(RolSistema::personalDelLaboratorio());

it('no deja entrar al panel del laboratorio a un cliente', function () {
    $user = User::factory()->conRol(RolSistema::Cliente)->create();

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();
});

it('no deja entrar a una cuenta inactiva aunque tenga el rol', function () {
    $user = User::factory()->inactivo()->conRol(RolSistema::Admin)->create();

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();
});

it('no deja entrar a una cuenta sin roles', function () {
    expect(User::factory()->create()->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();
});

it('niega el acceso sin romper si los permisos no están sembrados', function () {
    $user = User::factory()->create();
    Permission::query()->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();
});

it('una cuenta sin acceso recibe 403 en el panel', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Cliente)->create())
        ->get('/admin')
        ->assertForbidden();
});

it('el personal entra al escritorio del panel', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Metrologo)->create())
        ->get('/admin')
        ->assertOk();
});

it('el superadministrador pasa cualquier comprobación', function () {
    $super = User::factory()->conRol(RolSistema::SuperAdmin)->create();
    $metrologo = User::factory()->conRol(RolSistema::Metrologo)->create();

    expect(Gate::forUser($super)->allows('cualquier-cosa'))->toBeTrue()
        ->and(Gate::forUser($metrologo)->allows('cualquier-cosa'))->toBeFalse();
});

it('reconoce a los administradores', function () {
    expect(User::factory()->conRol(RolSistema::Admin)->create()->esAdministrador())->toBeTrue()
        ->and(User::factory()->conRol(RolSistema::SuperAdmin)->create()->esAdministrador())->toBeTrue()
        ->and(User::factory()->conRol(RolSistema::DirectorTecnico)->create()->esAdministrador())->toBeFalse();
});

it('muestra la etiqueta del rol y no el nombre interno', function () {
    expect(RolSistema::etiqueta('director_tecnico'))->toBe('Director técnico')
        ->and(RolSistema::etiqueta('super_admin'))->toBe('Superadministrador')
        ->and(RolSistema::etiqueta('otro'))->toBe('otro');
});
