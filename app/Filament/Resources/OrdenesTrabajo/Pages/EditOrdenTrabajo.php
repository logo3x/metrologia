<?php

namespace App\Filament\Resources\OrdenesTrabajo\Pages;

use App\Actions\Ordenes\GuardarRecepcion;
use App\Filament\Resources\OrdenesTrabajo\OrdenTrabajoResource;
use App\Filament\Resources\Usuarios\Pages\ConErroresDelFormulario;
use App\Models\ItemOrden;
use App\Models\OrdenTrabajo;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/** Corregir la recepción: solo mientras ningún instrumento ha avanzado. */
class EditOrdenTrabajo extends EditRecord
{
    use ConErroresDelFormulario;

    protected static string $resource = OrdenTrabajoResource::class;

    protected static ?string $title = 'Corregir recepción';

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var OrdenTrabajo $orden */
        $orden = $this->getRecord();

        $data['items'] = $orden->items()->get()->map(fn (ItemOrden $item) => [
            'instrumento_id' => $item->instrumento_id,
            'metrologo_id' => $item->metrologo_id,
            'checklist' => $item->checklist ?? [],
            'accesorios' => $item->accesorios,
            'observaciones_recepcion' => $item->observaciones_recepcion,
            'fotos' => $item->fotos ?? [],
        ])->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->conErroresDelFormulario(fn () => app(GuardarRecepcion::class)->actualizar(auth()->user(), $record, $data));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
