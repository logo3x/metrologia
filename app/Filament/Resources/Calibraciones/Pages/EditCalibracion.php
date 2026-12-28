<?php

namespace App\Filament\Resources\Calibraciones\Pages;

use App\Filament\Resources\Calibraciones\CalibracionResource;
use App\Filament\Resources\Usuarios\Pages\ConErroresDelFormulario;
use App\Models\Calibracion;
use App\Services\Calibraciones\Calibraciones;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Registro de la calibración: solo su metrólogo, en curso o devuelta. */
class EditCalibracion extends EditRecord
{
    use ConErroresDelFormulario;

    protected static string $resource = CalibracionResource::class;

    public function getTitle(): string
    {
        return 'Calibración · '.$this->getRecord()->item->instrumento->descripcion;
    }

    public function getSubheading(): ?string
    {
        /** @var Calibracion $calibracion */
        $calibracion = $this->getRecord();

        return $calibracion->motivo_devolucion
            ? 'Devuelta en revisión: '.$calibracion->motivo_devolucion
            : $calibracion->item->instrumento->nombreCompleto().' · '.$calibracion->item->orden->codigo;
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['patrones'] = $this->getRecord()->patrones()->pluck('patrones.id')->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->conErroresDelFormulario(fn () => app(Calibraciones::class)->guardar($record, auth()->user(), $data));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('enviarRevision')
                ->label('Enviar a revisión')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription('Se guarda lo que tiene en pantalla y pasa al director técnico. Mientras esté en revisión no podrá modificarla.')
                ->action(function (): void {
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);

                    try {
                        app(Calibraciones::class)->enviarARevision($this->getRecord()->refresh(), auth()->user());
                    } catch (ValidationException $e) {
                        Notification::make()->title('Todavía no se puede enviar')->body(collect($e->errors())->flatten()->implode(' '))->danger()->persistent()->send();

                        return;
                    }

                    Notification::make()->title('Enviada a revisión')->success()->send();
                    $this->redirect(CalibracionResource::getUrl('view', ['record' => $this->getRecord()]));
                }),
        ];
    }

    protected function getRedirectUrl(): ?string
    {
        return null;
    }
}
