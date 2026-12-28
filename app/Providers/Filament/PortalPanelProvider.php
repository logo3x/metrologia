<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\CambiarContrasena;
use App\Filament\Pages\Auth\Login;
use App\Http\Controllers\Portal\DescargaPortalController;
use App\Http\Middleware\AutenticaPanel;
use App\Http\Middleware\RequiereCambioDeContrasena;
use App\Support\Correo;
use Filament\Actions\Action;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Portal de clientes B2B (RF-14): la flota de equipos del cliente con su
 * semáforo de calibración, sus certificados (también en ZIP) y sus órdenes.
 * Cada cuenta ve solo lo de su cliente; no hay nada que crear ni editar.
 */
class PortalPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $panel = $panel
            ->id('portal')
            ->path('portal')
            ->login(Login::class)
            ->brandName('Portal de clientes · Metrología')
            ->brandLogo(fn () => view('filament.marca'))
            ->brandLogoHeight('2rem')
            ->favicon(asset('images/favicon.png'))
            ->colors([
                'primary' => array_map(Color::convertToOklch(...), AdminPanelProvider::AZUL),
                'acento' => array_map(Color::convertToOklch(...), AdminPanelProvider::NARANJA),
                'gray' => Color::Slate,
            ])
            ->font('Inter Variable', provider: LocalFontProvider::class)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->spa(hasPrefetching: true)
            ->spaUrlExceptions(['*/descargar*'])
            ->topNavigation()
            // Cada listado tiene su propio buscador; el global solo ocupa espacio en la barra.
            ->globalSearch(false)
            ->maxContentWidth('7xl')
            ->databaseNotifications(
                condition: fn (): bool => ! (auth()->user()?->debe_cambiar_contrasena ?? false),
            )
            ->databaseNotificationsPolling('30s')
            ->discoverResources(in: app_path('Filament/Portal/Resources'), for: 'App\Filament\Portal\Resources')
            ->discoverPages(in: app_path('Filament/Portal/Pages'), for: 'App\Filament\Portal\Pages')
            ->discoverWidgets(in: app_path('Filament/Portal/Widgets'), for: 'App\Filament\Portal\Widgets')
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.sesion-caducada'))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn () => view('filament.portal.ayuda-login'))
            ->authenticatedRoutes(function (): void {
                Route::get('/cambiar-contrasena', CambiarContrasena::class)->name('cambiar-contrasena');
                Route::get('/certificados/{certificado}/descargar', [DescargaPortalController::class, 'certificado'])->name('certificados.pdf');
                Route::get('/paquetes/{nombre}/descargar', [DescargaPortalController::class, 'paquete'])
                    ->where('nombre', '[A-Za-z0-9-]{36}')->name('paquetes.zip');
            })
            ->userMenuItems([
                Action::make('cambiar-contrasena')
                    ->label('Cambiar contraseña')
                    ->icon('heroicon-o-key')
                    ->url(fn () => CambiarContrasena::getUrl()),
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                AutenticaPanel::class,
                RequiereCambioDeContrasena::class,
            ], isPersistent: true);

        if (Correo::hayCorreoSaliente()) {
            $panel->passwordReset();
        }

        return $panel;
    }
}
