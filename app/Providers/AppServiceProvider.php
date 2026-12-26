<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
    }
}
