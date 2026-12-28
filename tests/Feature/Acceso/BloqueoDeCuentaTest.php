<?php

use App\Enums\RolSistema;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\HistorialAccesos;
use App\Models\User;
use App\Services\Seguridad\BloqueoDeCuenta;
use Database\Seeders\RolesPermissionsSeeder;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    $this->user = User::factory()->conRol(RolSistema::Metrologo)->conDocumento('1098765432')
        ->create(['email' => 'ana@confipetrol.com', 'password' => 'Correcta12345']);
});

function fallar(string $identificador, int $veces = 1): void
{
    foreach (range(1, $veces) as $_) {
        Livewire::test(Login::class)
            ->fillForm(['email' => $identificador, 'password' => 'Equivocada123'])
            ->call('authenticate');
    }
}

it('cierra la cuenta al quinto fallo, aunque luego ponga la contraseña correcta', function () {
    fallar('ana@confipetrol.com', 5);

    Livewire::test(Login::class)
        ->fillForm(['email' => 'ana@confipetrol.com', 'password' => 'Correcta12345'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    expect(auth()->check())->toBeFalse()
        ->and(Activity::where('log_name', 'acceso')->where('event', 'bloqueo')->where('subject_id', $this->user->id)->exists())->toBeTrue();
});

it('no cierra la cuenta con cuatro fallos', function () {
    fallar('ana@confipetrol.com', 4);

    Livewire::test(Login::class)
        ->fillForm(['email' => 'ana@confipetrol.com', 'password' => 'Correcta12345'])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    expect(auth()->id())->toBe($this->user->id);
});

it('suma juntos los fallos con correo y con cédula de la misma persona', function () {
    fallar('ana@confipetrol.com', 3);
    fallar('1.098.765.432', 2);

    $bloqueo = app(BloqueoDeCuenta::class);
    expect($bloqueo->estaBloqueada($bloqueo->clave('ana@confipetrol.com')))->toBeTrue();
});

it('una entrada correcta reinicia la cuenta de fallos', function () {
    fallar('ana@confipetrol.com', 4);
    Livewire::test(Login::class)->fillForm(['email' => 'ana@confipetrol.com', 'password' => 'Correcta12345'])->call('authenticate');
    auth()->logout();
    fallar('ana@confipetrol.com', 4);

    $bloqueo = app(BloqueoDeCuenta::class);
    expect($bloqueo->estaBloqueada($bloqueo->clave('ana@confipetrol.com')))->toBeFalse();
});

it('cuenta aparte lo que no corresponde a ninguna cuenta', function () {
    fallar('nadie@confipetrol.com', 5);

    $bloqueo = app(BloqueoDeCuenta::class);
    expect($bloqueo->estaBloqueada($bloqueo->clave('nadie@confipetrol.com')))->toBeTrue()
        ->and($bloqueo->estaBloqueada($bloqueo->clave('ana@confipetrol.com')))->toBeFalse();
});

it('se abre sola a los 15 minutos', function () {
    fallar('ana@confipetrol.com', 5);

    $this->travel(15)->minutes();
    $this->travel(1)->seconds();

    Livewire::test(Login::class)
        ->fillForm(['email' => 'ana@confipetrol.com', 'password' => 'Correcta12345'])
        ->call('authenticate')
        ->assertHasNoFormErrors();
});

it('un administrador la desbloquea desde el historial y queda anotado', function () {
    fallar('ana@confipetrol.com', 5);
    $admin = User::factory()->conRol(RolSistema::Admin)->create();
    $this->actingAs($admin);

    Livewire::test(HistorialAccesos::class)
        ->assertSee($this->user->name)
        ->callAction('desbloquear', arguments: ['usuario' => $this->user->id])
        ->assertNotified();

    $bloqueo = app(BloqueoDeCuenta::class);
    $anotacion = Activity::where('log_name', 'acceso')->where('event', 'desbloqueo')->sole();

    expect($bloqueo->estaBloqueada($bloqueo->clave('ana@confipetrol.com')))->toBeFalse()
        ->and($anotacion->causer_id)->toBe($admin->id)
        ->and($anotacion->subject_id)->toBe($this->user->id);
});

it('lista las cuentas bloqueadas con los minutos que faltan', function () {
    fallar('ana@confipetrol.com', 5);
    $this->travel(5)->minutes();

    $bloqueadas = app(BloqueoDeCuenta::class)->cuentasBloqueadas();

    expect($bloqueadas)->toHaveCount(1)
        ->and($bloqueadas->first()['cuenta']->id)->toBe($this->user->id)
        ->and($bloqueadas->first()['minutos'])->toBe(10);
});

it('solo los administradores ven el historial de accesos', function (RolSistema $rol, int $estado) {
    $this->actingAs(User::factory()->conRol($rol)->create())
        ->get(HistorialAccesos::getUrl())
        ->assertStatus($estado);
})->with([
    [RolSistema::Admin, 200],
    [RolSistema::SuperAdmin, 200],
    [RolSistema::Recepcion, 403],
    [RolSistema::DirectorTecnico, 403],
]);

it('el historial busca la cuenta con o sin puntos', function () {
    fallar('1098765432');
    fallar('otro@confipetrol.com');
    $this->actingAs(User::factory()->conRol(RolSistema::Admin)->create());

    $buscada = Activity::where('properties->correo', '1098765432')->sole();
    $otra = Activity::where('properties->correo', 'otro@confipetrol.com')->sole();

    Livewire::test(HistorialAccesos::class)
        ->searchTable('1.098.765.432')
        ->assertCanSeeTableRecords([$buscada])
        ->assertCanNotSeeTableRecords([$otra]);
});
