<?php

namespace App\Http\Controllers\Campo;

use App\Enums\Permiso;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Campo\TrabajoDeCampo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Modo campo (PWA, RF-15): la pantalla ligera que funciona sin conexión, el
 * trabajo para descargar y la sincronización de lo capturado. Va dentro del
 * panel /admin, con su sesión; sin sesión, las peticiones JSON responden 401
 * y la pantalla pide iniciar sesión sin perder lo capturado.
 */
class CampoController extends Controller
{
    public function pagina(Request $request): View
    {
        $this->metrologo($request);

        return view('campo.index');
    }

    public function datos(Request $request, TrabajoDeCampo $trabajo): JsonResponse
    {
        return response()->json([
            ...$trabajo->paraDescargar($this->metrologo($request)),
            // El token CSRF se renueva en cada descarga: tras horas sin
            // conexión el de la página pudo vencer.
            'token' => csrf_token(),
        ]);
    }

    public function sincronizar(Request $request, TrabajoDeCampo $trabajo): JsonResponse
    {
        $metrologo = $this->metrologo($request);
        $capturas = $request->validate([
            'capturas' => ['required', 'array', 'max:50'],
            'capturas.*' => ['array'],
        ])['capturas'];

        return response()->json([
            'resultados' => array_map(fn (array $captura) => $trabajo->aplicar($metrologo, $captura), array_values($capturas)),
        ]);
    }

    private function metrologo(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can(Permiso::RegistrarCalibraciones->value), 403, 'El modo campo es para quien registra calibraciones.');

        return $user;
    }
}
