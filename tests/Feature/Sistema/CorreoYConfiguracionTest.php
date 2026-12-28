<?php

use App\Enums\RolSistema;
use App\Filament\Pages\Configuracion;
use App\Mail\CorreoDePrueba;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
});

function configurarGraph(): void
{
    config([
        'mail.default' => 'graph',
        'mail.from.address' => 'lims@confipetrol.com',
        'mail.mailers.graph' => [
            'transport' => 'graph',
            'tenant_id' => 'inquilino',
            'client_id' => 'cliente',
            'client_secret' => 'secreto',
            'buzon' => 'lims@confipetrol.com',
        ],
    ]);
}

it('envía el correo por Microsoft Graph con token de aplicación', function () {
    configurarGraph();
    Http::fake([
        'login.microsoftonline.com/inquilino/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
        'graph.microsoft.com/*' => Http::response(null, 202),
    ]);

    Mail::to('ana@confipetrol.com')->send(new CorreoDePrueba);

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'login.microsoftonline.com/inquilino/oauth2/v2.0/token')
        && $r['grant_type'] === 'client_credentials');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.microsoft.com/v1.0/users/lims%40confipetrol.com/sendMail'
        && $r->hasHeader('Authorization', 'Bearer tok')
        && $r['message']['toRecipients'][0]['emailAddress']['address'] === 'ana@confipetrol.com'
        && str_contains($r['message']['subject'], 'Correo de prueba'));
});

it('lanza un error claro si Graph rechaza el correo', function () {
    configurarGraph();
    Http::fake([
        'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
        'graph.microsoft.com/*' => Http::response(['error' => ['message' => 'Access is denied.']], 403),
    ]);

    expect(fn () => Mail::to('ana@confipetrol.com')->send(new CorreoDePrueba))
        ->toThrow(RuntimeException::class, 'Access is denied.');
});

it('correo:comprobar informa el error en vez de romperse', function () {
    configurarGraph();
    Http::fake(['login.microsoftonline.com/*' => Http::response(['error_description' => 'Cliente inválido'], 401)]);

    $this->artisan('correo:comprobar', ['para' => 'ana@confipetrol.com'])
        ->expectsOutputToContain('No salió')
        ->assertFailed();
});

it('correo:comprobar envía la prueba', function () {
    Mail::fake();

    $this->artisan('correo:comprobar', ['para' => 'ana@confipetrol.com'])->assertSuccessful();

    Mail::assertSent(CorreoDePrueba::class, fn ($correo) => $correo->hasTo('ana@confipetrol.com'));
});

it('la configuración es solo para el superadministrador', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Admin)->create());
    $this->get(Configuracion::getUrl())->assertForbidden();

    $this->actingAs(User::factory()->conRol(RolSistema::SuperAdmin)->create());
    $this->get(Configuracion::getUrl())->assertOk()->assertSee('Cola de tareas');
});

it('envía un correo de prueba desde la configuración', function () {
    Mail::fake();
    config(['mail.default' => 'smtp']);
    $super = User::factory()->conRol(RolSistema::SuperAdmin)->create(['email' => 'super@confipetrol.com']);
    $this->actingAs($super);

    Livewire::test(Configuracion::class)
        ->callAction('probarCorreo', ['usuario' => $super->id])
        ->assertNotified('Correo enviado a super@confipetrol.com');

    Mail::assertSent(CorreoDePrueba::class);
});
