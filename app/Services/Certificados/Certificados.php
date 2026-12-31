<?php

namespace App\Services\Certificados;

use App\Enums\EstadoCalibracion;
use App\Enums\EstadoCertificado;
use App\Enums\EstadoOrden;
use App\Enums\Permiso;
use App\Models\Calibracion;
use App\Models\Certificado;
use App\Models\ItemOrden;
use App\Models\Magnitud;
use App\Models\User;
use App\Services\EnlacesCortos\EnlacesCortos;
use App\Services\Ordenes\Consecutivos;
use App\Services\Ordenes\FlujoDeEstados;
use App\Support\Acreditacion;
use App\Support\Nit;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Emisión y anulación de certificados (RF-10, RNF-02).
 *
 * - Se emite al aprobar la calibración, con número consecutivo
 *   `CERT-AAAA-NNNNN`, código de verificación, QR, firma de quien aprobó y
 *   hash SHA-256 del PDF guardado.
 * - El PDF queda guardado tal cual se emitió: siempre se entrega ese archivo.
 * - Un certificado no se corrige: se anula con motivo y, según el caso, se
 *   reabre la calibración para corregirla o se emite otro con los mismos
 *   datos. El nuevo referencia al anulado.
 */
class Certificados
{
    public const DISCO = 'local';

    /** Qué hacer después de anular. */
    public const REABRIR_CALIBRACION = 'reabrir';

    public const EMITIR_DE_NUEVO = 'reemitir';

    public const SOLO_ANULAR = 'ninguna';

    public function __construct(
        private readonly Consecutivos $consecutivos,
        private readonly CodigosDeVerificacion $codigos,
        private readonly FlujoDeEstados $flujo,
    ) {}

    public function emitir(Calibracion $calibracion, User $firmante): Certificado
    {
        if ($calibracion->estado !== EstadoCalibracion::Aprobada) {
            throw ValidationException::withMessages(['certificado' => 'Solo se emite el certificado de una calibración aprobada.']);
        }

        if ($calibracion->metrologo_id === $firmante->getKey()) {
            throw ValidationException::withMessages(['certificado' => 'Quien hizo la calibración no puede firmar su certificado.']);
        }

        if ($calibracion->certificado()->exists()) {
            throw ValidationException::withMessages(['certificado' => 'Esta calibración ya tiene un certificado vigente.']);
        }

        $calibracion->loadMissing(['item.instrumento', 'item.orden']);
        $ruta = null;

        try {
            return DB::transaction(function () use ($calibracion, $firmante, &$ruta) {
                $numero = sprintf('CERT-%d-%05d', now()->year, $this->consecutivos->siguiente('CERT'));
                $ruta = 'certificados/'.now()->year."/{$numero}.pdf";

                $certificado = new Certificado([
                    'numero' => $numero,
                    'codigo_verificacion' => $this->codigos->nuevo(),
                    'calibracion_id' => $calibracion->getKey(),
                    'instrumento_id' => $calibracion->item->instrumento_id,
                    'cliente_id' => $calibracion->item->orden->cliente_id,
                    'firmado_por' => $firmante->getKey(),
                    'fecha_calibracion' => $calibracion->fecha_calibracion,
                    'vigente_hasta' => $calibracion->proxima_calibracion,
                    'emitido_at' => now(),
                    'estado' => EstadoCertificado::Emitido,
                    'reemplaza_a_id' => $calibracion->certificados()->where('estado', EstadoCertificado::Anulado->value)->max('id'),
                    'archivo' => $ruta,
                ]);

                $contenido = $this->generarPdf($certificado);
                Storage::disk(self::DISCO)->put($ruta, $contenido);

                $certificado->hash_sha256 = hash('sha256', $contenido);
                $certificado->save();

                return $certificado;
            });
        } catch (Throwable $e) {
            if ($ruta !== null) {
                Storage::disk(self::DISCO)->delete($ruta);
            }

            throw $e;
        }
    }

    public function anular(Certificado $certificado, User $quien, string $motivo, string $despues = self::SOLO_ANULAR): ?Certificado
    {
        if (! $quien->can(Permiso::AnularCertificados->value)) {
            throw ValidationException::withMessages(['certificado' => 'No tiene permiso para anular certificados.']);
        }

        if ($certificado->estaAnulado()) {
            throw ValidationException::withMessages(['certificado' => 'El certificado ya está anulado.']);
        }

        $motivo = trim($motivo);

        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => 'Escriba por qué se anula.']);
        }

        $calibracion = $certificado->calibracion;

        if ($despues === self::EMITIR_DE_NUEVO && $calibracion->metrologo_id === $quien->getKey()) {
            throw ValidationException::withMessages(['despues' => 'Quien hizo la calibración no puede firmar el certificado nuevo.']);
        }

        return DB::transaction(function () use ($certificado, $quien, $motivo, $despues, $calibracion) {
            $certificado->update([
                'estado' => EstadoCertificado::Anulado,
                'motivo_anulacion' => $motivo,
                'anulado_por' => $quien->getKey(),
                'anulado_at' => now(),
            ]);

            if ($despues === self::REABRIR_CALIBRACION) {
                $calibracion->update([
                    'estado' => EstadoCalibracion::Devuelta,
                    'motivo_devolucion' => "Certificado {$certificado->numero} anulado: {$motivo}",
                    'aprobador_id' => null,
                    'aprobada_at' => null,
                ]);

                $this->moverInstrumento($calibracion->item, EstadoOrden::EnCalibracion, $quien, "Certificado {$certificado->numero} anulado para corregir la calibración.");

                return null;
            }

            if ($despues === self::EMITIR_DE_NUEVO) {
                return $this->emitir($calibracion->refresh(), $quien);
            }

            return null;
        });
    }

    /**
     * Mueve el instrumento en la OT por la calibración, salvo que ya se haya
     * entregado: la corrección de un certificado no lo devuelve al laboratorio.
     */
    public function moverInstrumento(ItemOrden $item, EstadoOrden $estado, User $quien, ?string $comentario = null, bool $publico = false): void
    {
        if ($item->estado === EstadoOrden::Entregado) {
            return;
        }

        $this->flujo->porCalibracion($item, $estado, $quien, $comentario, $publico);
    }

    /** El PDF tal como se emitió. */
    public function descargar(Certificado $certificado, bool $enLinea = false): StreamedResponse
    {
        $disco = Storage::disk(self::DISCO);
        abort_unless($disco->exists($certificado->archivo), 404);

        $nombre = "{$certificado->numero}.pdf";

        return $enLinea
            ? $disco->response($certificado->archivo, $nombre, ['Content-Type' => 'application/pdf'])
            : $disco->download($certificado->archivo, $nombre);
    }

    /** El archivo guardado sigue siendo el que se emitió. */
    public function integro(Certificado $certificado): bool
    {
        $disco = Storage::disk(self::DISCO);

        return $disco->exists($certificado->archivo)
            && hash_equals($certificado->hash_sha256, hash('sha256', (string) $disco->get($certificado->archivo)));
    }

    public static function urlDeVerificacion(string $codigo): string
    {
        return route('verificacion.ver', ['codigo' => $codigo]);
    }

    /** URL corta para escribir a mano (sin https://): «metrologia.sytes.net/v». */
    public static function urlCorta(): string
    {
        return EnlacesCortos::verificacion();
    }

    private function generarPdf(Certificado $certificado): string
    {
        $calibracion = $certificado->calibracion()->with([
            'item.orden.cliente', 'item.orden.contacto', 'item.instrumento.magnitud', 'metrologo', 'patrones.magnitud',
        ])->firstOrFail();

        $firmante = User::query()->findOrFail($certificado->firmado_por);
        $url = self::urlDeVerificacion($certificado->codigo_verificacion);

        $pdf = Pdf::loadView('pdf.certificado', [
            'certificado' => $certificado,
            'calibracion' => $calibracion,
            'orden' => $calibracion->item->orden,
            'instrumento' => $calibracion->item->instrumento,
            'firmante' => $firmante,
            'firma' => $this->imagenPrivada($firmante->firma),
            'reemplaza' => $certificado->reemplaza_a_id ? Certificado::query()->find($certificado->reemplaza_a_id) : null,
            'qr' => CodigoQr::png($url, 6),
            'url' => $url,
            'urlCorta' => self::urlCorta(),
            // Marca del sistema (MetroLab Confipetrol) y del laboratorio emisor (Protexa).
            'logoMetrolab' => self::archivoComoDatos(public_path('images/metrolab/metrolab-logo.png')),
            'logoProtexa' => self::archivoComoDatos(public_path('images/logo-protexa.png')),
            'laboratorio' => [
                'nombre' => (string) config('laboratorio.nombre'),
                'nit' => Nit::paraMostrar(config('laboratorio.nit')),
                'direccion' => (string) config('laboratorio.direccion'),
                'telefono' => config('laboratorio.telefono'),
                'correo' => config('laboratorio.correo'),
            ],
            'acreditacion' => self::acreditacion($calibracion->item->instrumento->magnitud, $certificado->emitido_at),
            'formato' => config('laboratorio.certificado'),
        ])->setPaper('letter')->setOption('isFontSubsettingEnabled', true);

        // «Página X de Y»: el total solo se conoce después de componer el PDF.
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $dompdf->getCanvas()->page_text(522, 762, 'Página {PAGE_NUM} de {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 6.8, [0.39, 0.45, 0.55]);

        return $pdf->output();
    }

    /**
     * Qué declara el certificado sobre la acreditación ONAC: solo si el
     * laboratorio tiene número, la acreditación está vigente en la fecha de
     * emisión y la magnitud está en el alcance. Vencida, el certificado no
     * menciona a ONAC.
     *
     * @return array{acreditado: bool, numero: ?string, norma: string, simbolo: ?string}
     */
    public static function acreditacion(?Magnitud $magnitud, ?CarbonInterface $emision = null): array
    {
        $numero = Acreditacion::vigente($emision) ? Acreditacion::numero() : null;
        $acreditado = $numero !== null && (bool) $magnitud?->acreditada;

        return [
            'acreditado' => $acreditado,
            'numero' => $numero,
            'norma' => Acreditacion::norma(),
            'simbolo' => $acreditado ? self::archivoComoDatos(public_path('images/simbolo-onac.png')) : null,
        ];
    }

    private function imagenPrivada(?string $ruta): ?string
    {
        $disco = Storage::disk(self::DISCO);

        if (blank($ruta) || ! $disco->exists($ruta)) {
            return null;
        }

        $tipo = $disco->mimeType($ruta) ?: 'image/png';

        return "data:{$tipo};base64,".base64_encode((string) $disco->get($ruta));
    }

    public static function archivoComoDatos(string $ruta): ?string
    {
        return is_file($ruta) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($ruta)) : null;
    }
}
