<?php

namespace App\Http\Controllers\Ordenes;

use App\Http\Controllers\Controller;
use App\Models\OrdenTrabajo;
use App\Services\Ordenes\ActaDeRecepcion;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Descarga del acta de recepción; la autoriza la política de la OT. */
class ActaRecepcionController extends Controller
{
    public function __invoke(OrdenTrabajo $orden, ActaDeRecepcion $acta): Response
    {
        Gate::authorize('view', $orden);

        activity('ordenes')->performedOn($orden)->causedBy(auth()->user())->event('acta')
            ->log('Descargó el acta de recepción');

        return $acta->descargar($orden);
    }
}
