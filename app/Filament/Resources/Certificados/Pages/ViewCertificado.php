<?php

namespace App\Filament\Resources\Certificados\Pages;

use App\Filament\Resources\Calibraciones\CalibracionResource;
use App\Filament\Resources\Certificados\CertificadoResource;
use App\Models\Certificado;
use App\Services\Certificados\Certificados;
use App\Services\Certificados\Etiquetas;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/** Ficha del certificado: PDF, etiquetas, verificación y anulación. */
class ViewCertificado extends ViewRecord
{
    protected static string $resource = CertificadoResource::class;

    public function getTitle(): string
    {
        return 'Certificado '.$this->getRecord()->numero;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')
                ->label('Descargar PDF')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (Certificado $record) => route('filament.admin.certificados.pdf', $record)),
            Action::make('etiqueta')
                ->label('Imprimir etiqueta')
                ->icon(Heroicon::OutlinedQrCode)
                ->color('gray')
                ->hidden(fn (Certificado $record) => $record->estaAnulado())
                ->schema([
                    Select::make('tamano')->label('Tamaño')->options(Etiquetas::opciones())->default(Etiquetas::porDefecto())->required()->native(false),
                ])
                ->modalSubmitActionLabel('Abrir etiqueta')
                ->action(fn (array $data, Certificado $record) => $this->redirect(route('filament.admin.certificados.etiqueta', [$record, $data['tamano']]))),
            Action::make('verificacion')
                ->label('Página de verificación')
                ->icon(Heroicon::OutlinedShieldCheck)
                ->color('gray')
                ->url(fn (Certificado $record) => Certificados::urlDeVerificacion($record->codigo_verificacion), shouldOpenInNewTab: true),
            Action::make('calibracion')
                ->label('Calibración')
                ->icon(Heroicon::OutlinedWrenchScrewdriver)
                ->color('gray')
                ->visible(fn (Certificado $record) => auth()->user()->can('view', $record->calibracion))
                ->url(fn (Certificado $record) => CalibracionResource::getUrl('view', ['record' => $record->calibracion_id])),
            Action::make('anular')
                ->label('Anular')
                ->icon(Heroicon::OutlinedNoSymbol)
                ->color('danger')
                ->authorize('anular')
                ->modalHeading('Anular certificado')
                ->modalDescription('El certificado anulado deja de ser válido: la página de verificación lo mostrará como ANULADO. No se puede deshacer.')
                ->schema([
                    Textarea::make('motivo')->label('Motivo de la anulación')->required()->rows(3)->maxLength(2000),
                    Radio::make('despues')
                        ->label('Después de anular')
                        ->options([
                            Certificados::REABRIR_CALIBRACION => 'Devolver la calibración al metrólogo para corregirla',
                            Certificados::EMITIR_DE_NUEVO => 'Emitir uno nuevo con los mismos datos (p. ej. corregidos los datos del cliente)',
                            Certificados::SOLO_ANULAR => 'Solo anular',
                        ])
                        ->default(Certificados::REABRIR_CALIBRACION)
                        ->required(),
                ])
                ->action(function (array $data, Certificado $record): void {
                    $nuevo = app(Certificados::class)->anular($record, auth()->user(), $data['motivo'], $data['despues']);

                    if ($nuevo !== null) {
                        Notification::make()->title("Anulado. Se emitió el {$nuevo->numero}")->success()->send();
                        $this->redirect(CertificadoResource::getUrl('view', ['record' => $nuevo]));

                        return;
                    }

                    Notification::make()->title('Certificado anulado')->success()->send();
                    $this->refreshFormData(['estado']);
                }),
        ];
    }
}
