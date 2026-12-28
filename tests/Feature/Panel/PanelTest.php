<?php

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\PaginaBase;
use App\Providers\Filament\AdminPanelProvider;
use App\Support\Correo;
use Filament\Panel;
use Livewire\Livewire;

/** Arma el panel de nuevo con la configuración que tenga la prueba en ese momento. */
function panelNuevo(): Panel
{
    return (new AdminPanelProvider(app()))->panel(Panel::make());
}

it('muestra la marca, el favicon y la fuente local', function () {
    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('images/metrolab/metrolab-logo-completo.svg', false)
        ->assertSee('images/metrolab/metrolab-logo-completo-oscuro.svg', false)
        ->assertSee('images/metrolab/favicon.svg', false)
        ->assertDontSee('fonts.googleapis.com', false)
        ->assertDontSee('fonts.bunny.net', false);
});

it('no ofrece recuperar la contraseña si no sale correo', function (string $mailer) {
    config(['mail.default' => $mailer]);

    expect(Correo::hayCorreoSaliente())->toBeFalse()
        ->and(panelNuevo()->hasPasswordReset())->toBeFalse();
})->with(['log', 'array', '']);

it('ofrece recuperar la contraseña cuando hay servidor de correo', function (string $mailer) {
    config(['mail.default' => $mailer]);

    expect(Correo::hayCorreoSaliente())->toBeTrue()
        ->and(panelNuevo()->hasPasswordReset())->toBeTrue();
})->with(['smtp', 'graph']);

it('avisa en el login que la sesión caducó', function () {

    Livewire::withQueryParams(['caducada' => 1])
        ->test(Login::class)
        ->assertNotified('Su sesión caducó por inactividad');
});

it('no muestra el aviso de sesión caducada en un login normal', function () {
    Livewire::test(Login::class)
        ->assertNotNotified('Su sesión caducó por inactividad');
});

it('responde 401 a un clic de Livewire sin sesión, para llevar al login con aviso', function () {
    $this->withHeader('X-Livewire', 'true')
        ->get('/admin')
        ->assertUnauthorized();
});

it('redirige al login una visita normal sin sesión', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('incluye el script de sesión caducada en el panel', function () {
    $this->get('/admin/login')
        ->assertSee('Livewire.interceptRequest', false)
        ->assertSee('caducada=1', false);
});

it('ordena los grupos del menú con Administración al final', function () {
    $grupos = array_map(
        fn ($grupo) => $grupo->getLabel(),
        array_values(panelNuevo()->getNavigationGroups()),
    );

    expect(end($grupos))->toBe('Administración');
});

it('muestra en el menú una página solo si la persona puede entrar', function () {
    $abierta = new class extends PaginaBase
    {
        public static function canAccess(): bool
        {
            return true;
        }
    };

    $cerrada = new class extends PaginaBase {};

    expect($abierta::shouldRegisterNavigation())->toBeTrue()
        ->and($cerrada::shouldRegisterNavigation())->toBeFalse();
});
