<?php

namespace App\Providers\Filament;

use App\Enums\GrupoMenu;
use App\Enums\Permiso;
use App\Filament\Pages\Auth\CambiarContrasena;
use App\Filament\Pages\Auth\Login;
use App\Http\Controllers\Calibraciones\HojaDeCalculoController;
use App\Http\Controllers\Campo\CampoController;
use App\Http\Controllers\Certificados\CertificadoPdfController;
use App\Http\Controllers\Certificados\EtiquetaController;
use App\Http\Controllers\Ordenes\ActaRecepcionController;
use App\Http\Controllers\Ordenes\DocumentoOrdenController;
use App\Http\Middleware\AutenticaPanel;
use App\Http\Middleware\RequiereCambioDeContrasena;
use App\Support\Correo;
use Filament\Actions\Action;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    /**
     * Azul Confipetrol (#0057A8 en el 600). Escala hecha a mano y convertida a
     * OKLCH: `Color::hex()` genera su propia escala y deja el 600 demasiado
     * claro para llevar texto blanco encima.
     */
    public const AZUL = [
        50 => '#EDF5FC',
        100 => '#D6E8F8',
        200 => '#AFD1F1',
        300 => '#7BB2E6',
        400 => '#3F8BD6',
        500 => '#0D6CC4',
        600 => '#0057A8',
        700 => '#004A8F',
        800 => '#003D75',
        900 => '#00335F',
        950 => '#00203D',
    ];

    /** Naranja Confipetrol (#F78A1E en el 500), para acentos. */
    public const NARANJA = [
        50 => '#FEF5EC',
        100 => '#FDE6D0',
        200 => '#FBCDA0',
        300 => '#FAB26B',
        400 => '#F89C42',
        500 => '#F78A1E',
        600 => '#D86F09',
        700 => '#B35A08',
        800 => '#8F480C',
        900 => '#753C0E',
        950 => '#421F05',
    ];

    public function panel(Panel $panel): Panel
    {
        $panel = $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->brandName('LIMS Metrología')
            ->brandLogo(fn () => view('filament.marca'))
            ->brandLogoHeight('2rem')
            ->favicon(asset('images/favicon.png'))
            ->colors([
                'primary' => self::oklch(self::AZUL),
                'acento' => self::oklch(self::NARANJA),
                'gray' => Color::Slate,
            ])
            ->font('Inter Variable', provider: LocalFontProvider::class)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->spa(hasPrefetching: true)
            ->spaUrlExceptions([
                // Rutas que no son pantallas del panel: descargas y el acceso
                // con Microsoft deben cargarse como una petición normal.
                '*/descargar*',
                '*/auth/azure*',
                '*/campo*',
            ])
            ->navigationGroups(GrupoMenu::class)
            ->databaseNotifications(
                // Mientras la persona tenga contraseña temporal no ve la
                // campana: solo puede cambiarla o salir.
                condition: fn (): bool => ! (auth()->user()?->debe_cambiar_contrasena ?? false),
            )
            ->databaseNotificationsPolling('60s')
            ->unsavedChangesAlerts()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.sesion-caducada'))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn () => view('filament.login-microsoft'))
            ->authenticatedRoutes(function (): void {
                Route::get('/cambiar-contrasena', CambiarContrasena::class)->name('cambiar-contrasena');
                Route::get('/ordenes-trabajo/{orden}/acta/descargar', ActaRecepcionController::class)->name('ordenes.acta');
                Route::get('/ordenes-trabajo/{orden}/{tipo}/descargar', DocumentoOrdenController::class)
                    ->whereIn('tipo', array_keys(DocumentoOrdenController::TIPOS))->name('ordenes.documento');
                Route::get('/calibraciones/{calibracion}/hoja/descargar', HojaDeCalculoController::class)->name('calibraciones.hoja');
                Route::get('/certificados/{certificado}/pdf', CertificadoPdfController::class)->name('certificados.pdf');
                Route::get('/certificados/{certificado}/etiqueta/{tamano}', [EtiquetaController::class, 'certificado'])
                    ->whereIn('tamano', array_keys(config('laboratorio.etiquetas')))->name('certificados.etiqueta');
                Route::get('/ordenes-trabajo/{orden}/etiquetas/{tamano}', [EtiquetaController::class, 'orden'])
                    ->whereIn('tamano', array_keys(config('laboratorio.etiquetas')))->name('ordenes.etiquetas');
                // Modo campo sin conexión (PWA): pantalla, trabajo y sincronización.
                Route::get('/campo', [CampoController::class, 'pagina'])->name('campo');
                Route::get('/campo/datos', [CampoController::class, 'datos'])->name('campo.datos');
                Route::post('/campo/sincronizar', [CampoController::class, 'sincronizar'])->name('campo.sincronizar');
            })
            ->userMenuItems([
                Action::make('campo')
                    ->label('Modo campo (sin conexión)')
                    ->icon('heroicon-o-signal-slash')
                    ->url(fn () => route('filament.admin.campo'))
                    ->visible(fn () => (bool) auth()->user()?->can(Permiso::RegistrarCalibraciones->value)),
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
            // Persistentes: corren también en cada clic de Livewire.
            ->authMiddleware([
                AutenticaPanel::class,
                RequiereCambioDeContrasena::class,
            ], isPersistent: true);

        // Recuperar contraseña solo si de verdad sale correo.
        if (Correo::hayCorreoSaliente()) {
            $panel->passwordReset();
        }

        return $panel;
    }

    /**
     * @param  array<int, string>  $escala
     * @return array<int, string>
     */
    private static function oklch(array $escala): array
    {
        return array_map(Color::convertToOklch(...), $escala);
    }
}
