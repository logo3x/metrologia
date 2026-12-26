<?php

use App\Enums\RolSistema;
use App\Filament\Resources\Usuarios\Pages\CreateUser;
use App\Filament\Resources\Usuarios\Pages\EditUser;
use App\Filament\Resources\Usuarios\Pages\ListUsers;
use App\Filament\Resources\Usuarios\UserResource;
use App\Models\Cliente;
use App\Models\User;
use App\Services\Seguridad\JerarquiaUsuarios;
use Database\Seeders\RolesPermissionsSeeder;
use Filament\Actions\DeleteAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    $this->super = User::factory()->conRol(RolSistema::SuperAdmin)->create();
    $this->admin = User::factory()->conRol(RolSistema::Admin)->create();
    $this->recepcion = User::factory()->conRol(RolSistema::Recepcion)->create();
    $this->metrologo = User::factory()->conRol(RolSistema::Metrologo)->create();
    $this->cliente = Cliente::factory()->create();
    $this->otroCliente = Cliente::factory()->create();
    $this->cuentaPortal = User::factory()->conRol(RolSistema::Cliente)->create(['cliente_id' => $this->cliente->id]);
    $this->jerarquia = app(JerarquiaUsuarios::class);
});

function datosCuenta(array $extra = []): array
{
    return [
        'name' => 'Persona Nueva',
        'email' => 'nueva@example.com',
        'documento_identidad' => '1.098.765.432',
        'password' => 'Temporal12345',
        'activo' => true,
        ...$extra,
    ];
}

function sesionDe(User $user): void
{
    DB::table('sessions')->insert([
        'id' => 'sesion-'.$user->id.'-'.uniqid(), 'user_id' => $user->id, 'ip_address' => '127.0.0.1',
        'user_agent' => 'pruebas', 'payload' => '', 'last_activity' => time(),
    ]);
}

// --- Qué roles puede dar cada uno ---

it('limita los roles que cada uno puede dar', function () {
    expect($this->jerarquia->nombresAsignables($this->super))->toContain('super_admin')
        ->and($this->jerarquia->nombresAsignables($this->admin))->not->toContain('super_admin')->toContain('director_tecnico')
        ->and($this->jerarquia->nombresAsignables($this->recepcion))->toBe(['cliente'])
        ->and($this->jerarquia->nombresAsignables($this->metrologo))->toBe([]);
});

it('el administrador no crea superadministradores, ni manipulando la petición', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreateUser::class)
        ->fillForm(datosCuenta(['roles' => ['super_admin']]))
        ->call('create')
        ->assertHasFormErrors(['roles']);

    expect(User::where('email', 'nueva@example.com')->exists())->toBeFalse();
});

it('recepción solo crea cuentas del portal con su cliente', function () {
    $this->actingAs($this->recepcion);

    Livewire::test(CreateUser::class)
        ->fillForm(datosCuenta(['roles' => ['cliente'], 'cliente_id' => $this->cliente->id]))
        ->call('create')
        ->assertHasNoFormErrors();

    $nueva = User::firstWhere('email', 'nueva@example.com');
    expect($nueva->getRoleNames()->all())->toBe(['cliente'])
        ->and($nueva->cliente_id)->toBe($this->cliente->id)
        ->and($nueva->documento_identidad)->toBe('1098765432');
});

it('recepción no da roles del laboratorio aunque manipule la petición', function () {
    $this->actingAs($this->recepcion);

    Livewire::test(CreateUser::class)
        ->fillForm(datosCuenta(['roles' => ['metrologo']]))
        ->call('create')
        ->assertHasFormErrors(['roles']);

    expect(User::where('email', 'nueva@example.com')->exists())->toBeFalse();
});

it('una cuenta del portal necesita su cliente', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreateUser::class)
        ->fillForm(datosCuenta(['roles' => ['cliente'], 'cliente_id' => null]))
        ->call('create')
        ->assertHasFormErrors(['cliente_id']);
});

it('no combina el rol Cliente con roles del laboratorio', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreateUser::class)
        ->fillForm(datosCuenta(['roles' => ['cliente', 'metrologo'], 'cliente_id' => $this->cliente->id]))
        ->call('create')
        ->assertHasFormErrors(['roles']);
});

it('vacía el cliente de una cuenta del laboratorio aunque la petición lo traiga', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreateUser::class)
        ->fillForm(datosCuenta(['roles' => ['metrologo']]))
        ->set('data.cliente_id', $this->cliente->id)
        ->call('create')
        ->assertHasNoFormErrors();

    expect(User::firstWhere('email', 'nueva@example.com')->cliente_id)->toBeNull();
});

it('quien no puede dar roles no entra a crear cuentas', function () {
    $this->actingAs($this->metrologo)->get(UserResource::getUrl('create'))->assertForbidden();
    $this->actingAs($this->metrologo)->get(UserResource::getUrl('index'))->assertForbidden();
});

it('exige cédula o correo, y valida la cédula ya normalizada', function () {
    $this->actingAs($this->admin);
    User::factory()->conDocumento('1098765432')->create();

    Livewire::test(CreateUser::class)
        ->fillForm(datosCuenta(['roles' => ['metrologo'], 'email' => null, 'documento_identidad' => null]))
        ->call('create')
        ->assertHasFormErrors(['email', 'documento_identidad']);

    Livewire::test(CreateUser::class)
        ->fillForm(datosCuenta(['roles' => ['metrologo'], 'documento_identidad' => '1.098.765-432']))
        ->call('create')
        ->assertHasFormErrors(['documento_identidad']);

    Livewire::test(CreateUser::class)
        ->fillForm(datosCuenta(['roles' => ['metrologo'], 'documento_identidad' => '..--']))
        ->call('create')
        ->assertHasFormErrors(['documento_identidad']);
});

// --- A quién puede gestionar cada uno ---

it('el administrador no toca cuentas de superadministrador', function () {
    expect($this->jerarquia->puedeGestionar($this->admin, $this->super))->toBeFalse()
        ->and($this->jerarquia->puedeGestionar($this->admin, $this->metrologo))->toBeTrue();

    // Fuera de su alcance: 404, ni siquiera revela que la cuenta existe.
    $this->actingAs($this->admin)->get(UserResource::getUrl('edit', ['record' => $this->super]))->assertNotFound();
});

it('recepción solo gestiona cuentas del portal, no al personal ni a sí misma', function () {
    expect($this->jerarquia->puedeGestionar($this->recepcion, $this->cuentaPortal))->toBeTrue()
        ->and($this->jerarquia->puedeGestionar($this->recepcion, $this->metrologo))->toBeFalse()
        ->and($this->jerarquia->puedeGestionar($this->recepcion, $this->recepcion))->toBeFalse();

    $this->actingAs($this->recepcion)->get(UserResource::getUrl('edit', ['record' => $this->metrologo]))->assertNotFound();
    $this->actingAs($this->recepcion)->get(UserResource::getUrl('edit', ['record' => $this->cuentaPortal]))->assertOk();
});

it('el listado muestra exactamente las cuentas que se pueden gestionar', function () {
    $this->actingAs($this->recepcion);
    Livewire::test(ListUsers::class)
        ->assertCanSeeTableRecords([$this->cuentaPortal])
        ->assertCanNotSeeTableRecords([$this->recepcion, $this->metrologo, $this->admin, $this->super]);

    $this->actingAs($this->admin);
    Livewire::test(ListUsers::class)
        ->assertCanSeeTableRecords([$this->cuentaPortal, $this->metrologo, $this->recepcion])
        ->assertCanNotSeeTableRecords([$this->super]);
});

it('busca por cédula con o sin puntos', function () {
    $this->actingAs($this->admin);
    $buscada = User::factory()->conRol(RolSistema::Metrologo)->conDocumento('1098765432')->create();

    Livewire::test(ListUsers::class)
        ->searchTable('1.098.765.432')
        ->assertCanSeeTableRecords([$buscada])
        ->assertCanNotSeeTableRecords([$this->metrologo]);
});

// --- La propia cuenta ---

it('nadie cambia su propio rol, cliente ni estado, aunque manipule la petición', function () {
    $this->actingAs($this->admin);

    Livewire::test(EditUser::class, ['record' => $this->admin->getRouteKey()])
        ->assertFormFieldIsDisabled('roles')
        ->assertFormFieldIsDisabled('activo')
        ->set('data.roles', ['super_admin'])
        ->set('data.activo', false)
        ->call('save');

    $this->admin->refresh();
    expect($this->admin->getRoleNames()->all())->toBe(['admin'])
        ->and($this->admin->activo)->toBeTrue();
});

it('nadie puede borrarse a sí mismo', function () {
    $this->actingAs($this->super);

    Livewire::test(ListUsers::class)
        ->assertTableActionHidden(DeleteAction::class, $this->super)
        ->assertTableActionVisible(DeleteAction::class, $this->admin);

    expect($this->admin->can('delete', $this->admin))->toBeFalse();
});

it('solo el superadministrador borra cuentas', function () {
    expect($this->admin->can('delete', $this->metrologo))->toBeFalse()
        ->and($this->super->can('delete', $this->metrologo))->toBeTrue();
});

it('cambiar la propia contraseña no la deja temporal', function () {
    $this->actingAs($this->admin);

    Livewire::test(EditUser::class, ['record' => $this->admin->getRouteKey()])
        ->fillForm(['password' => 'MiClaveNueva2026'])
        ->call('save')
        ->assertHasNoFormErrors();

    $this->admin->refresh();
    expect(Hash::check('MiClaveNueva2026', $this->admin->password))->toBeTrue()
        ->and($this->admin->debe_cambiar_contrasena)->toBeFalse();
});

// --- Contraseñas puestas por otro ---

it('la cuenta creada queda con contraseña temporal y se anota quién la puso', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreateUser::class)
        ->fillForm(datosCuenta(['roles' => ['metrologo']]))
        ->call('create')
        ->assertHasNoFormErrors();

    $nueva = User::firstWhere('email', 'nueva@example.com');
    $anotacion = Activity::where('log_name', 'acceso')->where('event', 'restablecida')->where('subject_id', $nueva->id)->first();

    expect($nueva->debe_cambiar_contrasena)->toBeTrue()
        ->and($anotacion)->not->toBeNull()
        ->and($anotacion->causer_id)->toBe($this->admin->id);
});

it('si otro le pone contraseña queda temporal y la persona sale de sus sesiones', function () {
    $this->actingAs($this->admin);
    sesionDe($this->metrologo);

    Livewire::test(EditUser::class, ['record' => $this->metrologo->getRouteKey()])
        ->fillForm(['password' => 'OtraTemporal2026'])
        ->call('save')
        ->assertHasNoFormErrors();

    $this->metrologo->refresh();
    expect($this->metrologo->debe_cambiar_contrasena)->toBeTrue()
        ->and(Hash::check('OtraTemporal2026', $this->metrologo->password))->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $this->metrologo->id)->exists())->toBeFalse();
});

it('ganar un rol sin contraseña nueva anula la anterior y cierra las sesiones', function () {
    $this->actingAs($this->admin);
    $this->metrologo->update(['password' => 'Conocida12345']);
    sesionDe($this->metrologo);

    Livewire::test(EditUser::class, ['record' => $this->metrologo->getRouteKey()])
        ->fillForm(['roles' => ['metrologo', 'director_tecnico']])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('La contraseña anterior dejó de valer');

    $this->metrologo->refresh();
    expect(Hash::check('Conocida12345', $this->metrologo->password))->toBeFalse()
        ->and($this->metrologo->getRoleNames()->sort()->values()->all())->toBe(['director_tecnico', 'metrologo'])
        ->and(DB::table('sessions')->where('user_id', $this->metrologo->id)->exists())->toBeFalse()
        ->and(Activity::where('log_name', 'usuarios')->where('event', 'roles')->where('subject_id', $this->metrologo->id)->exists())->toBeTrue();
});

it('cambiar de cliente una cuenta del portal anula su contraseña', function () {
    $this->actingAs($this->recepcion);
    $this->cuentaPortal->update(['password' => 'Conocida12345']);

    Livewire::test(EditUser::class, ['record' => $this->cuentaPortal->getRouteKey()])
        ->fillForm(['cliente_id' => $this->otroCliente->id])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('La contraseña anterior dejó de valer');

    expect(Hash::check('Conocida12345', $this->cuentaPortal->fresh()->password))->toBeFalse();
});

it('quitar un rol o cambiar el nombre no anula la contraseña', function () {
    $this->actingAs($this->admin);
    $doble = User::factory()->conRol(RolSistema::Metrologo, RolSistema::DirectorTecnico)->create(['password' => 'Conocida12345']);

    Livewire::test(EditUser::class, ['record' => $doble->getRouteKey()])
        ->fillForm(['roles' => ['metrologo'], 'name' => 'Nombre Corregido'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotNotified('La contraseña anterior dejó de valer');

    expect(Hash::check('Conocida12345', $doble->fresh()->password))->toBeTrue();
});

// --- Menú ---

it('muestra Usuarios en el menú solo a quien puede verlos', function () {
    $this->actingAs($this->metrologo);
    expect(UserResource::shouldRegisterNavigation())->toBeFalse();

    $this->actingAs($this->recepcion);
    expect(UserResource::shouldRegisterNavigation())->toBeTrue();
});
