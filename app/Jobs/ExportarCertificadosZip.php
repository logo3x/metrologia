<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Portal\PaquetesDeCertificados;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Arma en la cola un ZIP grande de certificados y avisa en la campana del
 * portal con el enlace de descarga (vale 24 horas).
 */
class ExportarCertificadosZip implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 300;

    /** @param  list<int>  $certificados */
    public function __construct(public User $user, public array $certificados) {}

    public function handle(PaquetesDeCertificados $paquetes): void
    {
        $nombre = $paquetes->armar($this->user, $this->certificados);

        if ($nombre === null) {
            Notification::make()
                ->title('No había certificados para descargar')
                ->body('Los equipos elegidos no tienen certificados vigentes.')
                ->warning()
                ->sendToDatabase($this->user);

            return;
        }

        Notification::make()
            ->title('Su ZIP de certificados está listo')
            ->body('El enlace de descarga vale '.PaquetesDeCertificados::HORAS_DE_VIDA.' horas.')
            ->success()
            ->actions([
                Action::make('descargar')
                    ->label('Descargar')
                    ->button()
                    ->url(route('filament.portal.paquetes.zip', ['nombre' => $nombre]))
                    ->markAsRead(),
            ])
            ->sendToDatabase($this->user);
    }

    public function failed(): void
    {
        Notification::make()
            ->title('No pudimos armar su ZIP de certificados')
            ->body('Intente de nuevo con menos equipos o comuníquese con el laboratorio.')
            ->danger()
            ->sendToDatabase($this->user);
    }
}
