<?php

namespace App\Http\Controllers\Certificados;

use App\Http\Controllers\Controller;
use App\Models\Certificado;
use App\Services\Certificados\Certificados;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Descarga del PDF emitido del certificado, desde el panel. */
class CertificadoPdfController extends Controller
{
    public function __invoke(Certificado $certificado, Certificados $certificados): StreamedResponse
    {
        Gate::authorize('view', $certificado);

        activity('certificados')->performedOn($certificado)->causedBy(auth()->user())->event('descarga')
            ->log('Descargó el certificado');

        return $certificados->descargar($certificado);
    }
}
