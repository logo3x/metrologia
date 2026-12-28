<?php

namespace App\Filament\Resources\Calibraciones\Pages;

use App\Filament\Resources\Calibraciones\CalibracionResource;
use App\Filament\Resources\Certificados\CertificadoResource;
use App\Models\Calibracion;
use App\Services\Calibraciones\Calibraciones;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/** Lectura de la calibración y revisión técnica (aprobar o devolver). */
class ViewCalibracion extends ViewRecord
{
    protected static string $resource = CalibracionResource::class;

    public function getTitle(): string
    {
        return 'Calibración · '.$this->getRecord()->item->instrumento->descripcion;
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Registrar'),
            Action::make('devolver')
                ->label('Devolver')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('danger')
                ->authorize('revisar')
                ->schema([Textarea::make('motivo')->label('Qué hay que corregir')->required()->rows(3)->maxLength(2000)])
                ->action(function (array $data, Calibracion $record): void {
                    app(Calibraciones::class)->devolver($record, auth()->user(), $data['motivo']);
                    Notification::make()->title('Devuelta al metrólogo')->success()->send();
                }),
            Action::make('aprobar')
                ->label('Aprobar')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('success')
                ->authorize('revisar')
                ->requiresConfirmation()
                ->modalDescription('Queda aprobada con su nombre, fecha y hora, y ya no se puede modificar. Se emite el certificado con su firma y el instrumento pasa a «Listo para entrega».')
                ->action(function (Calibracion $record): void {
                    $certificado = app(Calibraciones::class)->aprobar($record, auth()->user());
                    Notification::make()->title("Calibración aprobada. Certificado {$certificado->numero} emitido")->success()->send();
                    $this->redirect(CertificadoResource::getUrl('view', ['record' => $certificado]));
                }),
            Action::make('certificado')
                ->label('Ver certificado')
                ->icon(Heroicon::OutlinedDocumentCheck)
                ->visible(fn (Calibracion $record) => $record->certificado !== null && CertificadoResource::canViewAny())
                ->url(fn (Calibracion $record) => CertificadoResource::getUrl('view', ['record' => $record->certificado])),
        ];
    }
}
