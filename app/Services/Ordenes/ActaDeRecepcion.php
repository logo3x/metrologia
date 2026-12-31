<?php

namespace App\Services\Ordenes;

use App\Actions\Ordenes\GuardarRecepcion;
use App\Models\OrdenTrabajo;
use App\Services\EnlacesCortos\EnlacesCortos;
use App\Support\Nit;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * Acta de recepción en PDF (RF-03): datos de la entrega, checklist,
 * accesorios, novedades y fotos de cada instrumento, con espacio para las
 * firmas de quien entrega y quien recibe.
 */
class ActaDeRecepcion
{
    /** Ancho al que se reducen las fotos dentro del PDF (las originales quedan intactas). */
    private const ANCHO_FOTO = 640;

    public function descargar(OrdenTrabajo $orden): Response
    {
        return $this->pdf($orden)->download("acta-recepcion-{$orden->codigo}.pdf");
    }

    public function contenido(OrdenTrabajo $orden): string
    {
        return $this->pdf($orden)->output();
    }

    private function pdf(OrdenTrabajo $orden): \Barryvdh\DomPDF\PDF
    {
        $orden->loadMissing(['cliente', 'contacto', 'contrato', 'campo', 'recibidoPor', 'items.instrumento.magnitud', 'items.metrologo']);

        $pdf = Pdf::loadView('pdf.acta-recepcion', [
            'orden' => $orden,
            'fotos' => $orden->items->mapWithKeys(fn ($item) => [
                $item->getKey() => collect($item->fotos ?? [])->map(fn (string $ruta) => $this->imagen($ruta))->filter()->values(),
            ]),
            // Marca del sistema (MetroLab Confipetrol) y del laboratorio (Protexa).
            'logoMetrolab' => $this->archivoComoDatos(public_path('images/metrolab/metrolab-logo.png')),
            'logoProtexa' => $this->archivoComoDatos(public_path('images/logo-protexa.png')),
            'laboratorio' => [
                'nombre' => (string) config('laboratorio.nombre'),
                'nit' => Nit::paraMostrar(config('laboratorio.nit')),
                'direccion' => (string) config('laboratorio.direccion'),
                'telefono' => config('laboratorio.telefono'),
                'correo' => config('laboratorio.correo'),
            ],
            'formato' => config('laboratorio.acta'),
            'seguimiento' => EnlacesCortos::seguimiento($orden->codigo),
        ])->setPaper('letter')->setOption('isFontSubsettingEnabled', true);

        // «Página X de Y»: el total solo se conoce después de componer el PDF.
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $dompdf->getCanvas()->page_text(522, 762, 'Página {PAGE_NUM} de {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 6.8, [0.39, 0.45, 0.55]);

        return $pdf;
    }

    /** La foto reducida, como data URI (DomPDF no lee archivos privados por URL). */
    private function imagen(string $ruta): ?string
    {
        $disco = Storage::disk(GuardarRecepcion::DISCO);

        if (! $disco->exists($ruta)) {
            return null;
        }

        $original = @imagecreatefromstring($disco->get($ruta));

        if ($original === false) {
            return null;
        }

        $ancho = imagesx($original);
        $reducida = $ancho > self::ANCHO_FOTO ? imagescale($original, self::ANCHO_FOTO) : $original;

        ob_start();
        imagejpeg($reducida, null, 75);

        return 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
    }

    private function archivoComoDatos(string $ruta): ?string
    {
        return is_file($ruta) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($ruta)) : null;
    }
}
