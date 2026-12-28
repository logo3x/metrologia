<?php

namespace App\Filament\Resources\OrdenesTrabajo\Pages;

use App\Actions\Ordenes\GuardarRecepcion;
use App\Filament\Resources\OrdenesTrabajo\OrdenTrabajoResource;
use App\Filament\Resources\Usuarios\Pages\ConErroresDelFormulario;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateOrdenTrabajo extends CreateRecord
{
    use ConErroresDelFormulario;

    protected static string $resource = OrdenTrabajoResource::class;

    protected static ?string $title = 'Recibir instrumentos';

    protected function handleRecordCreation(array $data): Model
    {
        return $this->conErroresDelFormulario(fn () => app(GuardarRecepcion::class)->crear(auth()->user(), $data));
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title("Orden {$this->getRecord()->codigo} creada")
            ->body($this->getRecord()->correoDeAviso() ? 'Se avisó al cliente por correo.' : 'El cliente no tiene correo: no se le avisó.');
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
