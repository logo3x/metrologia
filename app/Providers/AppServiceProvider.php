<?php

namespace App\Providers;

use App\Auth\ProveedorPorIdentificador;
use App\Mail\Transport\MicrosoftGraphTransport;
use App\Models\Calibracion;
use App\Models\Certificado;
use App\Models\User;
use App\Policies\CalibracionPolicy;
use App\Policies\CertificadoPolicy;
use App\Services\Seguridad\RegistroDeAccesos;
use App\Services\Sistema\SeguimientoDelProgramador;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use SocialiteProviders\Azure\AzureExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // El superadministrador pasa cualquier comprobación de permisos. Se
        // devuelve null (no false) para que el resto siga por las políticas.
        // Excepciones: la separación de funciones en las calibraciones (quien
        // calibra no revisa, nadie edita lo ajeno ni borra) y la inmutabilidad
        // de los certificados las decide la política también para él.
        Gate::before(function (User $user, string $habilidad, array $argumentos): ?bool {
            if (! $user->esSuperAdmin()) {
                return null;
            }

            $modelo = $argumentos[0] ?? null;

            if ($modelo instanceof Calibracion && in_array($habilidad, CalibracionPolicy::SIN_EXCEPCIONES, true)) {
                return null;
            }

            // Un certificado emitido no se edita ni se borra: solo se anula.
            if (in_array($habilidad, CertificadoPolicy::SIN_EXCEPCIONES, true) && ($modelo instanceof Certificado || $modelo === Certificado::class)) {
                return null;
            }

            return true;
        });

        // Política de contraseñas: mínimo 10, con letras y números.
        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        // Login con correo o cédula.
        Auth::provider('identificador', fn ($app, array $config) => new ProveedorPorIdentificador($app['hash'], $config['model']));

        // Microsoft 365 (proveedor de la comunidad de Socialite).
        Event::listen(SocialiteWasCalled::class, [AzureExtendSocialite::class, 'handle']);

        // Seguimiento público: 10 consultas por minuto y 50 por hora por IP.
        RateLimiter::for('seguimiento', fn (Request $request) => [
            Limit::perMinute(10)->by($request->ip()),
            Limit::perHour(50)->by($request->ip()),
        ]);

        // Verificación pública de certificados: se escanean en campo, pero
        // el código es corto y no se debe poder recorrer.
        RateLimiter::for('verificacion', fn (Request $request) => [
            Limit::perMinute(30)->by($request->ip()),
            Limit::perHour(200)->by($request->ip()),
        ]);

        // Enlaces cortos: holgado (un QR en un afiche lo escanea mucha gente
        // desde la misma red), pero sin dejar barrer códigos al azar.
        RateLimiter::for('enlaces', fn (Request $request) => [
            Limit::perMinute(60)->by($request->ip()),
            Limit::perHour(600)->by($request->ip()),
        ]);

        // Correo por Microsoft Graph (MAIL_MAILER=graph).
        Mail::extend('graph', fn (array $config) => new MicrosoftGraphTransport(
            (string) ($config['tenant_id'] ?? ''),
            (string) ($config['client_id'] ?? ''),
            (string) ($config['client_secret'] ?? ''),
            (string) ($config['buzon'] ?? ''),
        ));

        // Última ejecución de cada tarea programada (Estado del sistema).
        Event::subscribe(SeguimientoDelProgramador::class);

        // Restablecer con el enlace del correo: la contraseña deja de ser temporal.
        Event::listen(PasswordReset::class, function (PasswordReset $evento): void {
            if ($evento->user instanceof User) {
                $evento->user->forceFill(['debe_cambiar_contrasena' => false])->saveQuietly();
                app(RegistroDeAccesos::class)->anotar(RegistroDeAccesos::CONTRASENA, $evento->user, 'correo');
            }
        });
    }
}
