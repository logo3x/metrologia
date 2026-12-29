<?php

namespace App\Services\Certificados;

use App\Models\Certificado;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Etiquetas térmicas (RF-11): un PDF del tamaño exacto de la etiqueta, una
 * por página, con QR, URL corta, código de verificación, número de
 * certificado, fecha de calibración y próxima calibración.
 */
class Etiquetas
{
    private const PUNTOS_POR_MM = 72 / 25.4;

    /** @return array<string, string> clave => «Mediana (50 × 25 mm)» */
    public static function opciones(): array
    {
        return collect(config('laboratorio.etiquetas'))
            ->map(fn (array $t) => sprintf('%s (%s × %s mm)', $t['nombre'], self::mm($t['ancho']), self::mm($t['alto'])))
            ->all();
    }

    public static function porDefecto(): string
    {
        $clave = (string) config('laboratorio.etiqueta_por_defecto');

        return array_key_exists($clave, config('laboratorio.etiquetas')) ? $clave : (string) array_key_first(config('laboratorio.etiquetas'));
    }

    /** @param  Collection<int, Certificado>  $certificados */
    public function descargar(Collection $certificados, string $tamano, string $nombre): Response
    {
        return $this->pdf($certificados, $tamano)->stream("{$nombre}.pdf");
    }

    /** @param  Collection<int, Certificado>  $certificados */
    public function contenido(Collection $certificados, string $tamano): string
    {
        return $this->pdf($certificados, $tamano)->output();
    }

    /** @param  Collection<int, Certificado>  $certificados */
    private function pdf(Collection $certificados, string $tamano): \Barryvdh\DomPDF\PDF
    {
        $medidas = config("laboratorio.etiquetas.{$tamano}");

        if (! is_array($medidas)) {
            throw new InvalidArgumentException("Tamaño de etiqueta desconocido: {$tamano}");
        }

        $certificados = (new EloquentCollection($certificados->all()))->loadMissing('instrumento');

        return Pdf::loadView('pdf.etiquetas', [
            'certificados' => $certificados,
            'tamano' => $tamano,
            'ancho' => (float) $medidas['ancho'],
            'alto' => (float) $medidas['alto'],
            'urlCorta' => Certificados::urlCorta(),
            'qrs' => $certificados->mapWithKeys(fn (Certificado $c) => [
                $c->getKey() => CodigoQr::png(Certificados::urlDeVerificacion($c->codigo_verificacion), 6),
            ]),
            'logo' => $tamano === 'grande' ? Certificados::archivoComoDatos(public_path('images/metrolab/metrolab-logo-mono.png')) : null,
        ])
            ->setPaper([0, 0, $medidas['ancho'] * self::PUNTOS_POR_MM, $medidas['alto'] * self::PUNTOS_POR_MM])
            ->setOption('isFontSubsettingEnabled', true);
    }

    private static function mm(float|int $valor): string
    {
        return rtrim(rtrim(number_format((float) $valor, 1, ',', ''), '0'), ',');
    }
}
