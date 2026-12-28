<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Seguridad\BloqueoDeCuenta;
use App\Services\Seguridad\CambioDeContrasena;
use App\Services\Seguridad\RegistroDeAccesos;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * Entrar con Microsoft 365. Solo el dominio permitido; la cuenta se crea la
 * primera vez, pero solo entra si tiene permiso para el panel.
 */
class AzureController extends Controller
{
    public static function configurado(): bool
    {
        return filled(config('services.azure.client_id')) && filled(config('services.azure.client_secret'));
    }

    public function redirigir(): RedirectResponse|SymfonyRedirect
    {
        if (! self::configurado()) {
            return $this->rechazar('El acceso con Microsoft 365 no está configurado.');
        }

        return Socialite::driver('azure')->redirect();
    }

    public function volver(CambioDeContrasena $contrasenas, RegistroDeAccesos $registro, BloqueoDeCuenta $bloqueo): RedirectResponse
    {
        if (! self::configurado()) {
            return $this->rechazar('El acceso con Microsoft 365 no está configurado.');
        }

        try {
            $externo = Socialite::driver('azure')->user();
        } catch (Throwable $e) {
            report($e);

            return $this->rechazar('No se pudo completar el acceso con Microsoft 365. Intente de nuevo.');
        }

        $correo = mb_strtolower(trim((string) ($externo->getEmail() ?: ($externo->getRaw()['mail'] ?? ''))));
        $dominio = mb_strtolower((string) config('services.azure.dominio_permitido'));

        if ($correo === '' || $dominio === '' || ! str_ends_with($correo, '@'.$dominio)) {
            return $this->rechazar("Solo pueden entrar con Microsoft las cuentas @{$dominio}.");
        }

        $user = User::where('email', $correo)->first();

        if ($user === null) {
            $user = User::create([
                'name' => $externo->getName() ?: Str::before($correo, '@'),
                'email' => $correo,
                'password' => Str::password(32),
                'activo' => true,
                'debe_cambiar_contrasena' => false,
            ]);
            $user->forceFill(['email_verified_at' => now()])->saveQuietly();
        } elseif (! $user->activo) {
            return $this->rechazar('Su cuenta está inactiva. Hable con un administrador del laboratorio.');
        } elseif ($user->debe_cambiar_contrasena) {
            // Quien entra con Microsoft no la necesita, y así deja de valer
            // para quien la conocía.
            $contrasenas->anular($user, canal: 'microsoft');
        }

        $rolInicial = config('services.azure.rol_inicial');
        if (filled($rolInicial) && $user->roles()->doesntExist()) {
            $user->assignRole($rolInicial);
        }

        if (! $user->canAccessPanel(Filament::getPanel('admin'))) {
            return $this->rechazar('Su cuenta aún no tiene permisos para entrar. Pídaselos a un administrador del laboratorio.');
        }

        session()->regenerate();
        Auth::guard(Filament::getPanel('admin')->getAuthGuard())->login($user);

        $bloqueo->limpiar($user);
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        $registro->anotar(RegistroDeAccesos::ENTRADA, $user, 'microsoft', $correo);

        return redirect()->intended(Filament::getPanel('admin')->getUrl());
    }

    private function rechazar(string $mensaje): RedirectResponse
    {
        return redirect()->to(Filament::getPanel('admin')->getLoginUrl())->with('error_acceso', $mensaje);
    }
}
