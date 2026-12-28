<?php

namespace App\Http\Controllers\Certificados;

use App\Http\Controllers\Controller;
use App\Models\Certificado;
use App\Models\OrdenTrabajo;
use App\Services\Certificados\Etiquetas;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Etiquetas térmicas en PDF: de un certificado o de todos los vigentes de una OT. */
class EtiquetaController extends Controller
{
    public function certificado(Certificado $certificado, string $tamano, Etiquetas $etiquetas): Response
    {
        Gate::authorize('view', $certificado);
        abort_if($certificado->estaAnulado(), 404);

        return $etiquetas->descargar(collect([$certificado]), $tamano, "etiqueta-{$certificado->numero}");
    }

    public function orden(OrdenTrabajo $orden, string $tamano, Etiquetas $etiquetas): Response
    {
        Gate::authorize('view', $orden);
        Gate::authorize('viewAny', Certificado::class);

        $certificados = Certificado::query()
            ->emitidos()
            ->whereIn('calibracion_id', fn ($q) => $q->select('calibraciones.id')
                ->from('calibraciones')
                ->join('items_orden', 'items_orden.id', '=', 'calibraciones.item_orden_id')
                ->where('items_orden.orden_trabajo_id', $orden->getKey()))
            ->orderBy('numero')
            ->get();

        abort_if($certificados->isEmpty(), 404);

        return $etiquetas->descargar($certificados, $tamano, "etiquetas-{$orden->codigo}");
    }
}
