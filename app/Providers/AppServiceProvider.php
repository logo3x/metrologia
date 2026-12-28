<?php

namespace App\Providers;

use App\Auth\ProveedorPorIdentificador;
use App\Models\User;
use App\Services\Seguridad\RegistroDeAccesos;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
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
        Gate::before(fn (User $user) => $user->esSuperAdmin() ? true : null);

        // Política de contraseñas: mínimo 10, con letras y números.
        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        // Login con correo o cédula.
        Auth::provider('identificador', fn ($app, array $config) => new ProveedorPorIdentificador($app['hash'], $config['model']));

        // Microsoft 365 (proveedor de la comunidad de Socialite).
        Event::listen(SocialiteWasCalled::class, [AzureExtendSocialite::class, 'handle']);

        // Restablecer con el enlace del correo: la contraseña deja de ser temporal.
        Event::listen(PasswordReset::class, function (PasswordReset $evento): void {
            if ($evento->user instanceof User) {
                $evento->user->forceFill(['debe_cambiar_contrasena' => false])->saveQuietly();
                app(RegistroDeAccesos::class)->anotar(RegistroDeAccesos::CONTRASENA, $evento->user, 'correo');
            }
        });
    }
}
