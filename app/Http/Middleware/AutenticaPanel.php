<?php

namespace App\Http\Middleware;

use Filament\Http\Middleware\Authenticate;

/**
 * Autenticación del panel. Si la sesión venció en mitad de un clic de
 * Livewire, responde 401 en vez de redirigir: el navegador no puede seguir
 * una redirección dentro de esa petición, y el script de sesión caducada
 * (vista `filament.sesion-caducada`) lleva a la persona al login con
 * `?caducada=1`.
 */
class AutenticaPanel extends Authenticate
{
    protected function unauthenticated($request, array $guards)
    {
        if ($request->hasHeader('X-Livewire')) {
            abort(401);
        }

        parent::unauthenticated($request, $guards);
    }
}
