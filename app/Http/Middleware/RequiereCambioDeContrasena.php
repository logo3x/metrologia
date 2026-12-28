<?php

namespace App\Http\Middleware;

use App\Filament\Pages\Auth\CambiarContrasena;
use App\Models\User;
use Closure;
use Filament\Livewire\DatabaseNotifications;
use Filament\Livewire\Notifications;
use Filament\Livewire\SimpleUserMenu;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Con contraseña temporal solo se puede cambiarla o salir. Corre también en
 * cada clic de Livewire (middleware persistente): en esas peticiones solo se
 * atienden los componentes de la pantalla de cambio, leyendo el nombre de
 * cada instantánea. Así, una página que quedó abierta en otra pestaña no
 * sirve para saltarse el cambio.
 */
class RequiereCambioDeContrasena
{
    /** @var list<class-string> */
    public const COMPONENTES_PERMITIDOS = [
        CambiarContrasena::class,
        Notifications::class,
        DatabaseNotifications::class,
        SimpleUserMenu::class,
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->debe_cambiar_contrasena) {
            return $next($request);
        }

        $destino = CambiarContrasena::getUrl();

        if ($request->hasHeader('X-Livewire')) {
            if ($this->soloComponentesPermitidos($request)) {
                return $next($request);
            }

            // El script de sesión (vista filament.sesion-caducada) sigue esta cabecera.
            return response()->json(['motivo' => 'debe_cambiar_contrasena'], 403)
                ->header('X-Redirigir', $destino);
        }

        if ($request->routeIs(CambiarContrasena::getRouteName(), '*.auth.logout')) {
            return $next($request);
        }

        return redirect()->to($destino);
    }

    private function soloComponentesPermitidos(Request $request): bool
    {
        $componentes = $request->input('components');

        if (! is_array($componentes) || $componentes === []) {
            return false;
        }

        foreach ($componentes as $componente) {
            $instantanea = json_decode((string) ($componente['snapshot'] ?? ''), true);
            $nombre = $instantanea['memo']['name'] ?? null;

            if (! is_string($nombre) || ! $this->esPermitido($nombre)) {
                return false;
            }
        }

        return true;
    }

    private function esPermitido(string $nombre): bool
    {
        try {
            [, $clase] = app('livewire.factory')->resolveComponentNameAndClass($nombre);
        } catch (Throwable) {
            return false;
        }

        foreach (self::COMPONENTES_PERMITIDOS as $permitido) {
            if (is_string($clase) && is_a($clase, $permitido, true)) {
                return true;
            }
        }

        return false;
    }
}
