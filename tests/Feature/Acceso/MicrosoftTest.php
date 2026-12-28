<?php

use App\Enums\RolSistema;
use App\Models\Cliente;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Filament\Panel;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as UsuarioExterno;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    config([
        'services.azure.client_id' => 'id-de-prueba',
        'services.azure.client_secret' => 'secreto-de-prueba',
        'services.azure.dominio_permitido' => 'confipetrol.com',
        'services.azure.rol_inicial' => null,
    ]);
});

function microsoftDevuelve(string $correo, string $nombre = 'Ana Pérez'): void
{
    Socialite::fake('azure', (new UsuarioExterno)->map(['id' => 'abc', 'name' => $nombre, 'email' => $correo])->setRaw(['mail' => $correo]));
}

it('rechaza las cuentas de otros dominios', function () {
    microsoftDevuelve('ana@gmail.com');

    $this->get('/auth/azure/callback')
        ->assertRedirect('/admin/login')
        ->assertSessionHas('error_acceso');

    expect(auth()->check())->toBeFalse()
        ->and(User::where('email', 'ana@gmail.com')->exists())->toBeFalse();
});

it('rechaza un dominio que solo termina parecido', function () {
    microsoftDevuelve('ana@falsoconfipetrol.com');

    $this->get('/auth/azure/callback')->assertSessionHas('error_acceso');
    expect(auth()->check())->toBeFalse();
});

it('rechaza una cuenta inactiva', function () {
    User::factory()->conRol(RolSistema::Metrologo)->inactivo()->create(['email' => 'ana@confipetrol.com']);
    microsoftDevuelve('Ana@Confipetrol.com');

    $this->get('/auth/azure/callback')->assertSessionHas('error_acceso');
    expect(auth()->check())->toBeFalse();
});

it('crea la cuenta la primera vez, pero sin rol no entra', function () {
    microsoftDevuelve('nuevo@confipetrol.com', 'Persona Nueva');

    $this->get('/auth/azure/callback')->assertSessionHas('error_acceso');

    $creada = User::firstWhere('email', 'nuevo@confipetrol.com');
    expect(auth()->check())->toBeFalse()
        ->and($creada->name)->toBe('Persona Nueva')
        ->and($creada->email_verified_at)->not->toBeNull()
        ->and($creada->roles)->toBeEmpty();
});

it('da el rol inicial solo a quien no tiene roles', function () {
    config(['services.azure.rol_inicial' => 'metrologo']);
    $director = User::factory()->conRol(RolSistema::DirectorTecnico)->create(['email' => 'jefe@confipetrol.com']);

    microsoftDevuelve('nuevo@confipetrol.com');
    $this->get('/auth/azure/callback')->assertRedirect('/admin');
    expect(User::firstWhere('email', 'nuevo@confipetrol.com')->getRoleNames()->all())->toBe(['metrologo']);

    auth()->logout();
    microsoftDevuelve('jefe@confipetrol.com');
    $this->get('/auth/azure/callback')->assertRedirect('/admin');
    expect($director->fresh()->getRoleNames()->all())->toBe(['director_tecnico']);
});

it('entra, anota la entrada y anula la contraseña temporal', function () {
    $user = User::factory()->conRol(RolSistema::Metrologo)->conContrasenaTemporal()
        ->create(['email' => 'ana@confipetrol.com', 'password' => 'Temporal12345']);
    microsoftDevuelve('ana@confipetrol.com');

    $this->get('/auth/azure/callback')->assertRedirect('/admin');

    $user->refresh();
    expect(auth()->id())->toBe($user->id)
        ->and(Hash::check('Temporal12345', $user->password))->toBeFalse()
        ->and($user->debe_cambiar_contrasena)->toBeFalse()
        ->and(Activity::where('log_name', 'acceso')->where('event', 'anulada')->where('subject_id', $user->id)->exists())->toBeTrue()
        ->and(Activity::where('log_name', 'acceso')->where('event', 'entrada')->sole()->properties['canal'])->toBe('microsoft');
});

it('no ofrece Microsoft si no está configurado', function () {
    config(['services.azure.client_id' => null]);

    $this->get('/admin/login')->assertDontSee('Entrar con Microsoft 365');
    $this->get('/auth/azure')->assertRedirect('/admin/login')->assertSessionHas('error_acceso');
});

it('ofrece Microsoft en el login cuando está configurado', function () {
    $this->get('/admin/login')->assertSee('Entrar con Microsoft 365');
});

it('una cuenta del portal sin cliente no entra al portal', function () {
    $portal = Panel::make()->id('portal');
    $sinCliente = User::factory()->conRol(RolSistema::Cliente)->create(['cliente_id' => null]);
    $conCliente = User::factory()->conRol(RolSistema::Cliente)->create(['cliente_id' => Cliente::factory()->create()->id]);

    expect($sinCliente->canAccessPanel($portal))->toBeFalse()
        ->and($conCliente->canAccessPanel($portal))->toBeTrue();
});
