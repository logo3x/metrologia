<?php

use App\Enums\Permiso;
use App\Enums\RolSistema;
use App\Filament\Resources\Campos\CampoResource;
use App\Filament\Resources\Clientes\ClienteResource;
use App\Filament\Resources\Contratos\ContratoResource;
use App\Models\Campo;
use App\Models\Cliente;
use App\Models\Contrato;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);

    $this->propio = Cliente::factory()->create();
    $this->ajeno = Cliente::factory()->create();
    $this->contratoPropio = Contrato::factory()->for($this->propio)->create();
    $this->contratoAjeno = Contrato::factory()->for($this->ajeno)->create();
    $this->campoPropio = Campo::factory()->for($this->contratoPropio)->create();
    $this->campoAjeno = Campo::factory()->for($this->contratoAjeno)->create();

    $this->cuentaPortal = User::factory()->conRol(RolSistema::Cliente)->create(['cliente_id' => $this->propio->id]);
});

it('el personal del laboratorio ve todos los clientes, contratos y campos', function (RolSistema $rol) {
    $user = User::factory()->conRol($rol)->create();

    expect(Cliente::delAlcanceDe($user)->count())->toBe(2)
        ->and(Contrato::delAlcanceDe($user)->count())->toBe(2)
        ->and(Campo::delAlcanceDe($user)->count())->toBe(2);
})->with(RolSistema::personalDelLaboratorio());

it('una cuenta del portal solo ve lo de su cliente', function () {
    expect(Cliente::delAlcanceDe($this->cuentaPortal)->pluck('id')->all())->toBe([$this->propio->id])
        ->and(Contrato::delAlcanceDe($this->cuentaPortal)->pluck('id')->all())->toBe([$this->contratoPropio->id])
        ->and(Campo::delAlcanceDe($this->cuentaPortal)->pluck('id')->all())->toBe([$this->campoPropio->id]);
});

it('una cuenta sin cliente ni rol de laboratorio no ve nada', function () {
    $user = User::factory()->create();

    expect(Cliente::delAlcanceDe($user)->count())->toBe(0)
        ->and(Contrato::delAlcanceDe($user)->count())->toBe(0)
        ->and(Campo::delAlcanceDe($user)->count())->toBe(0)
        ->and(Cliente::delAlcanceDe(null)->count())->toBe(0);
});

it('la política niega un registro ajeno aunque se tenga el permiso', function () {
    // Una cuenta del portal con permiso de ver clientes (p. ej. en el portal B2B).
    $this->cuentaPortal->givePermissionTo(Permiso::VerClientes->value);

    expect($this->cuentaPortal->can('view', $this->propio))->toBeTrue()
        ->and($this->cuentaPortal->can('view', $this->ajeno))->toBeFalse()
        ->and($this->cuentaPortal->can('view', $this->contratoAjeno))->toBeFalse()
        ->and($this->cuentaPortal->can('view', $this->campoAjeno))->toBeFalse();
});

it('el metrólogo ve los clientes pero no los gestiona', function () {
    $metrologo = User::factory()->conRol(RolSistema::Metrologo)->create();

    expect($metrologo->can('viewAny', Cliente::class))->toBeTrue()
        ->and($metrologo->can('create', Cliente::class))->toBeFalse()
        ->and($metrologo->can('update', $this->propio))->toBeFalse();

    $this->actingAs($metrologo)->get(ClienteResource::getUrl('index'))->assertOk();
    $this->actingAs($metrologo)->get(ClienteResource::getUrl('create'))->assertForbidden();
    $this->actingAs($metrologo)->get(ClienteResource::getUrl('edit', ['record' => $this->propio]))->assertForbidden();
});

it('recepción gestiona clientes, contratos y campos', function () {
    $recepcion = User::factory()->conRol(RolSistema::Recepcion)->create();

    $this->actingAs($recepcion)->get(ClienteResource::getUrl('create'))->assertOk();
    $this->actingAs($recepcion)->get(ContratoResource::getUrl('edit', ['record' => $this->contratoAjeno]))->assertOk();
    $this->actingAs($recepcion)->get(CampoResource::getUrl('index'))->assertOk();
});

it('no deja borrar lo que está en uso, ni al superadministrador por la política de borrado', function () {
    $admin = User::factory()->conRol(RolSistema::Admin)->create();

    expect($admin->can('delete', $this->propio))->toBeFalse()
        ->and($admin->can('delete', $this->contratoPropio))->toBeFalse()
        ->and($admin->can('delete', Cliente::factory()->create()))->toBeTrue();
});

it('solo el superadministrador puede borrar definitivamente', function () {
    $admin = User::factory()->conRol(RolSistema::Admin)->create();
    $super = User::factory()->conRol(RolSistema::SuperAdmin)->create();

    expect($admin->can('forceDelete', $this->propio))->toBeFalse()
        ->and($super->can('forceDelete', $this->propio))->toBeTrue();
});

it('muestra el menú de clientes solo a quien tiene permiso de verlos', function () {
    $sinPermiso = User::factory()->create();
    $sinPermiso->givePermissionTo(Permiso::AccederPanelAdmin->value);

    $this->actingAs(User::factory()->conRol(RolSistema::Metrologo)->create());
    expect(ClienteResource::shouldRegisterNavigation())->toBeTrue();

    $this->actingAs($sinPermiso);
    expect(ClienteResource::shouldRegisterNavigation())->toBeFalse()
        ->and(ContratoResource::shouldRegisterNavigation())->toBeFalse()
        ->and(CampoResource::shouldRegisterNavigation())->toBeFalse();

    $this->get(ClienteResource::getUrl('index'))->assertForbidden();
});
