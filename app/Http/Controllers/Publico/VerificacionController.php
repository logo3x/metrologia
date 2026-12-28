<?php

namespace App\Http\Controllers\Publico;

use App\Http\Controllers\Controller;
use App\Models\Certificado;
use App\Services\Certificados\Certificados;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sello digital (RF-12): al escanear el QR de la etiqueta o escribir el
 * código, muestra si el certificado está vigente, vencido o anulado, con los
 * datos del equipo (marca, modelo, serie y TAG) para que no se pase una
 * etiqueta de un equipo a otro. Permite ver la copia controlada del PDF.
 */
class VerificacionController extends Controller
{
    public function formulario(): View
    {
        return view('publico.verificacion.formulario');
    }

    public function consultar(Request $request): RedirectResponse
    {
        $datos = $request->validate(['codigo' => ['required', 'string', 'max:20']], [], ['codigo' => 'código']);

        return redirect()->route('verificacion.ver', Certificado::normalizarCodigo($datos['codigo']));
    }

    public function ver(string $codigo): View|Response
    {
        $certificado = $this->buscar($codigo);

        if ($certificado === null) {
            return response()->view('publico.verificacion.no-encontrado', ['codigo' => Certificado::normalizarCodigo($codigo)], 404);
        }

        $certificado->load(['instrumento.magnitud', 'cliente', 'firmante', 'reemplazadoPor', 'reemplazaA']);

        return view('publico.verificacion.certificado', [
            'certificado' => $certificado,
            'vigencia' => $certificado->vigencia(),
        ]);
    }

    public function pdf(string $codigo, Certificados $certificados): StreamedResponse
    {
        $certificado = $this->buscar($codigo);

        // De un certificado anulado no se entrega copia: no tiene validez.
        abort_if($certificado === null || $certificado->estaAnulado(), 404);

        return $certificados->descargar($certificado, enLinea: true);
    }

    private function buscar(string $codigo): ?Certificado
    {
        return Certificado::query()->where('codigo_verificacion', Certificado::normalizarCodigo($codigo))->first();
    }
}
