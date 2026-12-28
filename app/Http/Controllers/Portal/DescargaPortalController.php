<?php

namespace App\Http\Controllers\Portal;

use App\Enums\Permiso;
use App\Http\Controllers\Controller;
use App\Models\Certificado;
use App\Models\User;
use App\Services\Certificados\Certificados;
use App\Services\Portal\PaquetesDeCertificados;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Descargas del portal: el PDF de un certificado del cliente (no los
 * anulados) y los ZIP que armó la cola para esa misma cuenta.
 */
class DescargaPortalController extends Controller
{
    public function certificado(Request $request, Certificado $certificado, Certificados $certificados): StreamedResponse
    {
        $user = $this->usuarioDelPortal($request);

        abort_unless($certificado->esDelAlcanceDe($user), 404);
        abort_if($certificado->estaAnulado(), 410, 'Este certificado fue anulado.');

        activity('certificados')->causedBy($user)->performedOn($certificado)->event('descarga')
            ->log('Descargó el certificado desde el portal');

        return $certificados->descargar($certificado);
    }

    public function paquete(Request $request, string $nombre, PaquetesDeCertificados $paquetes): StreamedResponse
    {
        $user = $this->usuarioDelPortal($request);

        abort_unless($paquetes->existe($user, $nombre), 404);

        return Storage::disk(Certificados::DISCO)->download($paquetes->ruta($user, $nombre), 'certificados-'.now()->format('Y-m-d').'.zip');
    }

    private function usuarioDelPortal(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can(Permiso::AccederPortalClientes->value), 403);

        return $user;
    }
}
