<?php

namespace App\Http\Controllers\Calibraciones;

use App\Http\Controllers\Controller;
use App\Models\Calibracion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Descarga de la hoja de cálculo adjunta a una calibración. */
class HojaDeCalculoController extends Controller
{
    public function __invoke(Calibracion $calibracion): StreamedResponse
    {
        Gate::authorize('view', $calibracion);

        $disco = Storage::disk('local');
        abort_unless($calibracion->hoja_calculo && $disco->exists($calibracion->hoja_calculo), 404);

        $codigo = $calibracion->item->orden->codigo;

        return $disco->download($calibracion->hoja_calculo, "hoja-{$codigo}-{$calibracion->getKey()}.".pathinfo($calibracion->hoja_calculo, PATHINFO_EXTENSION));
    }
}
