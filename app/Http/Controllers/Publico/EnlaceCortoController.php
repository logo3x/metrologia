<?php

namespace App\Http\Controllers\Publico;

use App\Http\Controllers\Controller;
use App\Services\EnlacesCortos\EnlacesCortos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/** /e/{codigo}: redirige al destino del enlace corto, o «no disponible». */
class EnlaceCortoController extends Controller
{
    public function __invoke(string $codigo, EnlacesCortos $enlaces): RedirectResponse|Response
    {
        $destino = $enlaces->resolver($codigo);

        if ($destino === null) {
            return response()->view('publico.enlace-no-disponible', [], 404);
        }

        return redirect()->away($destino);
    }
}
