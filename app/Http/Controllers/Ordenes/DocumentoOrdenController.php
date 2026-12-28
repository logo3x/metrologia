<?php

namespace App\Http\Controllers\Ordenes;

use App\Actions\Ordenes\GuardarRecepcion;
use App\Http\Controllers\Controller;
use App\Models\OrdenTrabajo;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Descarga de la cotización o la factura adjunta a una OT. */
class DocumentoOrdenController extends Controller
{
    public const TIPOS = ['cotizacion' => 'archivo_cotizacion', 'factura' => 'archivo_factura'];

    public function __invoke(OrdenTrabajo $orden, string $tipo): StreamedResponse
    {
        Gate::authorize('view', $orden);

        $ruta = $orden->{self::TIPOS[$tipo] ?? abort(404)};
        $disco = Storage::disk(GuardarRecepcion::DISCO);

        abort_unless($ruta && $disco->exists($ruta), 404);

        return $disco->download($ruta, "{$tipo}-{$orden->codigo}.".pathinfo($ruta, PATHINFO_EXTENSION));
    }
}
