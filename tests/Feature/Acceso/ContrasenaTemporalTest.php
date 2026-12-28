<?php

use App\Enums\RolSistema;
use App\Filament\Pages\Auth\CambiarContrasena;
use App\Http\Middleware\RequiereCambioDeContrasena;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Filament\Pages\Dashboard;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    $this->user = User::factory()->conRol(RolSistema::Metrologo)->conContrasenaTemporal()
        ->create(['password' => 'Temporal12345']);
});

function peticionLivewire(string $clase): Request
{
    $nombre = app('livewire.factory')->create($clase)->getName();
    $instantanea = json_encode(['memo' => ['name' => $nombre, 'id' => 'x'], 'data' => [], 'checksum' => 'x']);

    $request = Request::create('/livewire/update', 'POST', ['components' => [['snapshot' => $instantanea]]]);
    $request->headers->set('X-Livewire', 'true');

    return $request;
}

it('con contraseña temporal solo deja ir a la pantalla de cambio', function () {
    $this->actingAs($this->user);

    $this->get('/admin')->assertRedirect(CambiarContrasena::getUrl());
    $this->get(CambiarContrasena::getUrl())->assertOk()->assertSee('Cambie su contraseña');
});

it('deja salir con contraseña temporal', function () {
    $this->actingAs($this->user)->post('/admin/logout')->assertRedirect();

    expect(auth()->check())->toBeFalse();
});

it('bloquea los clics de una página que quedó abierta en otra pestaña', function () {
    $this->actingAs($this->user);

    $respuesta = (new RequiereCambioDeContrasena)->handle(
        tap(peticionLivewire(Dashboard::class), fn ($r) => $r->setUserResolver(fn () => $this->user)),
        fn () => response('pasó'),
    );

    expect($respuesta->getStatusCode())->toBe(403)
        ->and($respuesta->headers->get('X-Redirigir'))->toBe(CambiarContrasena::getUrl());
});

it('atiende los clics de la propia pantalla de cambio', function () {
    $respuesta = (new RequiereCambioDeContrasena)->handle(
        tap(peticionLivewire(CambiarContrasena::class), fn ($r) => $r->setUserResolver(fn () => $this->user)),
        fn () => response('pasó'),
    );

    expect($respuesta->getContent())->toBe('pasó');
});

it('no interfiere con quien no tiene contraseña temporal', function () {
    $this->user->update(['debe_cambiar_contrasena' => false]);

    $this->actingAs($this->user)->get('/admin')->assertOk();
});

it('cambiar la contraseña quita la marca, mantiene la sesión y cierra las demás', function () {
    $this->actingAs($this->user);
    DB::table('sessions')->insert([
        'id' => 'otra-sesion', 'user_id' => $this->user->id, 'ip_address' => '127.0.0.1',
        'user_agent' => 'otro equipo', 'payload' => '', 'last_activity' => time(),
    ]);

    Livewire::test(CambiarContrasena::class)
        ->fillForm(['actual' => 'Temporal12345', 'nueva' => 'MiPropia2026x', 'nueva_confirmacion' => 'MiPropia2026x'])
        ->call('guardar')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    $this->user->refresh();
    expect($this->user->debe_cambiar_contrasena)->toBeFalse()
        ->and(Hash::check('MiPropia2026x', $this->user->password))->toBeTrue()
        ->and(auth()->check())->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'otra-sesion')->exists())->toBeFalse()
        ->and(Activity::where('log_name', 'acceso')->where('event', 'contrasena')->where('subject_id', $this->user->id)->exists())->toBeTrue();
});

it('exige la contraseña actual, una nueva distinta y repetida', function (array $datos, string $campo) {
    $this->actingAs($this->user);

    Livewire::test(CambiarContrasena::class)
        ->fillForm($datos)
        ->call('guardar')
        ->assertHasFormErrors([$campo]);

    expect($this->user->fresh()->debe_cambiar_contrasena)->toBeTrue();
})->with([
    'actual equivocada' => [['actual' => 'NoEsLaMia123', 'nueva' => 'MiPropia2026x', 'nueva_confirmacion' => 'MiPropia2026x'], 'actual'],
    'igual a la actual' => [['actual' => 'Temporal12345', 'nueva' => 'Temporal12345', 'nueva_confirmacion' => 'Temporal12345'], 'nueva'],
    'débil' => [['actual' => 'Temporal12345', 'nueva' => 'corta', 'nueva_confirmacion' => 'corta'], 'nueva'],
    'no coincide' => [['actual' => 'Temporal12345', 'nueva' => 'MiPropia2026x', 'nueva_confirmacion' => 'OtraCosa2026x'], 'nueva_confirmacion'],
]);

it('restablecer con el enlace del correo quita la marca de temporal', function () {
    event(new PasswordReset($this->user));

    expect($this->user->fresh()->debe_cambiar_contrasena)->toBeFalse()
        ->and(Activity::where('log_name', 'acceso')->where('event', 'contrasena')->sole()->properties['canal'])->toBe('correo');
});
