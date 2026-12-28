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
     * Azul corporativo MetroLab (#0B4A8B en el 600, manual de identidad).
     * Escala hecha a mano y convertida a OKLCH: `Color::hex()` genera su
     * propia escala y deja el 600 demasiado claro para llevar texto blanco.
     */
    public const AZUL = [
        50 => '#EEF4FB',
        100 => '#D9E6F5',
        200 => '#B3CCEA',
        300 => '#82AADB',
        400 => '#4D84C6',
        500 => '#2366AE',
        600 => '#0B4A8B',
        700 => '#093F77',
        800 => '#083463',
        900 => '#072B52',
        950 => '#041B36',
    ];

    /** Naranja MetroLab (#F08A1F en el 500): solo acentos, nunca como único aviso. */
    public const NARANJA = [
        50 => '#FEF4EA',
        100 => '#FDE5CC',
        200 => '#FACB99',
        300 => '#F6AE62',
        400 => '#F39A3B',
        500 => '#F08A1F',
        600 => '#D2700C',
        700 => '#AD5A0B',
        800 => '#8B480E',
        900 => '#723C0F',
        950 => '#401F05',
    ];

    /** Azul tecnológico (#4F8DFF en el 400): datos informativos. */
    public const AZUL_INFORMATIVO = [
        50 => '#EFF5FF',
        100 => '#DCE8FF',
        200 => '#BCD3FF',
        300 => '#8FB5FF',
        400 => '#4F8DFF',
        500 => '#2F6FEF',
        600 => '#1F58D6',
        700 => '#1A47AD',
        800 => '#1B3D8A',
        900 => '#1C366F',
        950 => '#142244',
    ];

    /**
     * En el inicio de sesión va el logotipo completo, con eslogan; en la barra
     * del panel, el compacto (el eslogan no se leería a ese tamaño).
     */
    public static function esPantallaDeAcceso(): bool
    {
        return request()->routeIs('filament.*.auth.*');
    }

    /**
     * Paleta de los dos paneles. Los estados usan los colores semánticos del
     * manual: conforme/vigente esmeralda (#059669), atención ámbar (#D97706)
     * y no conforme/vencido rojo (#DC2626), siempre con texto o icono.
     *
     * @return array<string, array<int, string>>
     */
    public static function colores(): array
    {
        return [
            'primary' => self::oklch(self::AZUL),
            'acento' => self::oklch(self::NARANJA),
            'info' => self::oklch(self::AZUL_INFORMATIVO),
            'success' => Color::Emerald,
            'warning' => Color::Amber,
            'danger' => Color::Red,
            'gray' => Color::Slate,
        ];
    }

    public function panel(Panel $panel): Panel
    {
        $panel = $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->brandName('MetroLab Confipetrol')
            ->brandLogo(fn () => view('filament.marca'))
            ->brandLogoHeight(fn (): string => self::esPantallaDeAcceso() ? '5.5rem' : '2.5rem')
            ->favicon(asset('images/metrolab/favicon.svg'))
            ->colors(self::colores())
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
