<?php

namespace App\Services\Certificados;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/** Código QR en PNG como data URI (DomPDF lo incrusta sin leer archivos). */
class CodigoQr
{
    public static function png(string $contenido, int $escala = 8): string
    {
        $opciones = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'outputBase64' => true,
            'eccLevel' => EccLevel::M,
            'scale' => $escala,
            'quietzoneSize' => 1,
        ]);

        return (new QRCode($opciones))->render($contenido);
    }
}
