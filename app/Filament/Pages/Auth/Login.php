<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\Login as LoginBase;
use Filament\Notifications\Notification;

/**
 * Login del panel. En el paso de acceso (§4.1) se amplía para entrar con
 * correo o cédula y el bloqueo por intentos.
 */
class Login extends LoginBase
{
    public function mount(): void
    {
        parent::mount();

        if (request()->boolean('caducada')) {
            Notification::make()
                ->title('Su sesión caducó por inactividad')
                ->body('Ingrese de nuevo para continuar.')
                ->warning()
                ->persistent()
                ->send();
        }
    }
}
