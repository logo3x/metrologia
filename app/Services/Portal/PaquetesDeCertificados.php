<?php

namespace App\Services\Portal;

use App\Models\Certificado;
use App\Models\User;
use App\Services\Certificados\Certificados;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Descarga masiva de certificados en ZIP (RF-14). Solo entran los
 * certificados emitidos (no anulados) del alcance de quien los pide; se
 * vuelve a comprobar al armar el paquete, aunque lo arme la cola.
 *
 * Hasta 25 certificados el ZIP se entrega en el momento; más, lo arma la
 * cola y avisa en la campana con un enlace que vale 24 horas.
 */
class PaquetesDeCertificados
{
    public const CARPETA = 'portal/paquetes';

    public const MAXIMO_INMEDIATO = 25;

    public const HORAS_DE_VIDA = 24;

    /** @param  list<int>  $ids */
    public function certificadosPara(User $user, array $ids): Collection
    {
        return Certificado::query()
            ->emitidos()
            ->delAlcanceDe($user)
            ->whereKey($ids)
            ->with(['instrumento'])
            ->orderBy('numero')
            ->get();
    }

    /**
     * Arma el ZIP con los PDF y un índice en CSV. Devuelve el nombre del
     * paquete (un UUID) o null si no había certificados que entregar.
     *
     * @param  list<int>  $ids
     */
    public function armar(User $user, array $ids): ?string
    {
        $certificados = $this->certificadosPara($user, $ids);

        if ($certificados->isEmpty()) {
            return null;
        }

        $disco = Storage::disk(Certificados::DISCO);
        $nombre = (string) Str::uuid();
        $ruta = $this->ruta($user, $nombre);
        $disco->makeDirectory(dirname($ruta));

        $zip = new ZipArchive;

        if ($zip->open($disco->path($ruta), ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo ZIP.');
        }

        $usados = [];

        foreach ($certificados as $certificado) {
            if (! $disco->exists($certificado->archivo)) {
                continue;
            }

            $archivo = $this->nombreDeArchivo($certificado, $usados);
            $zip->addFromString($archivo, (string) $disco->get($certificado->archivo));
        }

        $zip->addFromString('indice.csv', $this->indice($certificados));
        $zip->close();

        activity('certificados')->causedBy($user)->event('descarga-zip')
            ->withProperties(['certificados' => $certificados->pluck('numero')->all()])
            ->log("Descargó {$certificados->count()} certificados en ZIP");

        return $nombre;
    }

    /** Ruta del paquete de esa persona; cada cuenta solo llega a los suyos. */
    public function ruta(User $user, string $nombre): string
    {
        return self::CARPETA.'/'.$user->getKey().'/'.$nombre.'.zip';
    }

    public function existe(User $user, string $nombre): bool
    {
        return Str::isUuid($nombre) && Storage::disk(Certificados::DISCO)->exists($this->ruta($user, $nombre));
    }

    /** Borra los paquetes de más de 24 horas. Devuelve cuántos borró. */
    public function limpiar(): int
    {
        $disco = Storage::disk(Certificados::DISCO);
        $limite = now()->subHours(self::HORAS_DE_VIDA)->getTimestamp();
        $borrados = 0;

        foreach ($disco->allFiles(self::CARPETA) as $archivo) {
            if ($disco->lastModified($archivo) < $limite) {
                $disco->delete($archivo);
                $borrados++;
            }
        }

        return $borrados;
    }

    /** «CERT-2026-00001 Manómetro SN-123.pdf», sin caracteres que Windows no acepta. */
    private function nombreDeArchivo(Certificado $certificado, array &$usados): string
    {
        $partes = array_filter([
            $certificado->numero,
            $certificado->instrumento?->descripcion,
            $certificado->instrumento?->numero_serie ?? $certificado->instrumento?->tag,
        ]);

        $base = trim(Str::limit((string) preg_replace('/[\\\\\/:*?"<>|\r\n]+/', ' ', implode(' ', $partes)), 120, ''));
        $archivo = "{$base}.pdf";

        for ($n = 2; in_array($archivo, $usados, true); $n++) {
            $archivo = "{$base} ({$n}).pdf";
        }

        $usados[] = $archivo;

        return $archivo;
    }

    /** CSV con BOM y punto y coma, para que Excel en español lo abra bien. */
    private function indice(Collection $certificados): string
    {
        $filas = [['Certificado', 'Instrumento', 'Marca', 'Modelo', 'Serie', 'TAG', 'Fecha de calibración', 'Próxima calibración', 'Código de verificación']];

        foreach ($certificados as $certificado) {
            $instrumento = $certificado->instrumento;
            $filas[] = [
                $certificado->numero,
                $instrumento?->descripcion,
                $instrumento?->marca,
                $instrumento?->modelo,
                $instrumento?->numero_serie,
                $instrumento?->tag,
                $certificado->fecha_calibracion->format('d/m/Y'),
                $certificado->vigente_hasta?->format('d/m/Y'),
                $certificado->codigo_verificacion,
            ];
        }

        $salida = fopen('php://temp', 'r+');

        foreach ($filas as $fila) {
            fputcsv($salida, $fila, ';', escape: '');
        }

        rewind($salida);

        return "\u{FEFF}".stream_get_contents($salida);
    }
}
