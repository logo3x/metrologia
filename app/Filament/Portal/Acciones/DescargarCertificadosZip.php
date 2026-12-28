<?php

namespace App\Filament\Portal\Acciones;

use App\Jobs\ExportarCertificadosZip;
use App\Services\Certificados\Certificados;
use App\Services\Portal\PaquetesDeCertificados;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Entrega de certificados en ZIP desde el portal: pocos, en el momento;
 * muchos, por la cola con aviso en la campana.
 */
class DescargarCertificadosZip
{
    /** @param  list<int>  $ids  Certificados pedidos (se filtran por alcance y estado). */
    public static function entregar(array $ids): ?StreamedResponse
    {
        $user = auth()->user();
        $paquetes = app(PaquetesDeCertificados::class);
        $ids = $paquetes->certificadosPara($user, $ids)->modelKeys();

        if ($ids === []) {
            Notification::make()
                ->title('No hay certificados para descargar')
                ->body('Los equipos elegidos no tienen certificados vigentes.')
                ->warning()
                ->send();

            return null;
        }

        if (count($ids) > PaquetesDeCertificados::MAXIMO_INMEDIATO) {
            ExportarCertificadosZip::dispatch($user, $ids);

            Notification::make()
                ->title('Estamos preparando su ZIP')
                ->body('Son '.count($ids).' certificados. Le avisaremos en la campana cuando esté listo para descargar.')
                ->info()
                ->send();

            return null;
        }

        $nombre = $paquetes->armar($user, $ids);

        return Storage::disk(Certificados::DISCO)->download($paquetes->ruta($user, $nombre), 'certificados-'.now()->format('Y-m-d').'.zip');
    }
}
