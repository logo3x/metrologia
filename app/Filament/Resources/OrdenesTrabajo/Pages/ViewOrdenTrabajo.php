<?php

namespace App\Filament\Resources\OrdenesTrabajo\Pages;

use App\Actions\Ordenes\GuardarRecepcion;
use App\Enums\EstadoCotizacion;
use App\Enums\EstadoFacturacion;
use App\Filament\Resources\Certificados\CertificadoResource;
use App\Filament\Resources\OrdenesTrabajo\OrdenTrabajoResource;
use App\Models\Certificado;
use App\Models\OrdenTrabajo;
use App\Services\Certificados\Etiquetas;
use App\Services\Ordenes\FlujoDeEstados;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;

class ViewOrdenTrabajo extends ViewRecord
{
    protected static string $resource = OrdenTrabajoResource::class;

    public function getTitle(): string
    {
        return 'Orden '.$this->getRecord()->codigo;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('acta')
                ->label('Acta de recepción')
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->color('gray')
                ->url(fn (OrdenTrabajo $record) => route('filament.admin.ordenes.acta', $record))
                ->openUrlInNewTab(),
            Action::make('etiquetas')
                ->label('Etiquetas')
                ->icon(Heroicon::OutlinedQrCode)
                ->color('gray')
                ->visible(fn (OrdenTrabajo $record) => CertificadoResource::canViewAny() && Certificado::query()->emitidos()
                    ->whereHas('calibracion.item', fn ($q) => $q->where('orden_trabajo_id', $record->getKey()))->exists())
                ->modalHeading('Etiquetas de la orden')
                ->modalDescription('Una etiqueta por cada certificado emitido de esta orden.')
                ->schema([
                    Select::make('tamano')->label('Tamaño')->options(Etiquetas::opciones())->default(Etiquetas::porDefecto())->required()->native(false),
                ])
                ->modalSubmitActionLabel('Abrir etiquetas')
                ->action(fn (array $data, OrdenTrabajo $record) => $this->redirect(route('filament.admin.ordenes.etiquetas', [$record, $data['tamano']]))),
            EditAction::make()->label('Corregir recepción'),
            ActionGroup::make([
                $this->documentoAction('cotizacion', 'Cotización', 'estado_cotizacion', 'archivo_cotizacion', EstadoCotizacion::class),
                $this->documentoAction('factura', 'Facturación', 'estado_facturacion', 'archivo_factura', EstadoFacturacion::class),
            ])->label('Cobro')->icon(Heroicon::OutlinedBanknotes)->button()->color('gray'),
            Action::make('anular')
                ->label('Anular orden')
                ->icon(Heroicon::OutlinedNoSymbol)
                ->color('danger')
                ->authorize('anular')
                ->requiresConfirmation()
                ->modalDescription('La orden queda anulada para siempre, con el motivo en su historial. No se borra.')
                ->schema([
                    Textarea::make('motivo')->label('Motivo')->required()->maxLength(1000)->rows(3),
                ])
                ->action(function (array $data, OrdenTrabajo $record): void {
                    app(FlujoDeEstados::class)->anular($record, auth()->user(), $data['motivo']);
                    Notification::make()->title("Orden {$record->codigo} anulada")->success()->send();
                }),
        ];
    }

    /**
     * Estado y documento adjunto de cotización o factura. El sistema no los
     * genera: solo los guarda.
     *
     * @param  class-string<\BackedEnum>  $enum
     */
    private function documentoAction(string $tipo, string $titulo, string $campoEstado, string $campoArchivo, string $enum): Action
    {
        return Action::make($tipo)
            ->label($titulo)
            ->icon($tipo === 'factura' ? Heroicon::OutlinedReceiptPercent : Heroicon::OutlinedDocumentCurrencyDollar)
            ->authorize('gestionarCobro')
            ->fillForm(fn (OrdenTrabajo $record) => [
                'estado' => $record->{$campoEstado}?->value,
                'archivo' => $record->{$campoArchivo},
            ])
            ->schema([
                Select::make('estado')->options($enum)->required(),
                FileUpload::make('archivo')
                    ->label('Documento (PDF o imagen)')
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                    ->maxSize(10240)
                    ->disk(GuardarRecepcion::DISCO)
                    ->directory($tipo === 'factura' ? 'facturas' : 'cotizaciones')
                    ->visibility('private')
                    ->downloadable(),
            ])
            ->action(function (array $data, OrdenTrabajo $record) use ($campoEstado, $campoArchivo, $titulo): void {
                $anterior = $record->{$campoArchivo};

                $record->update([$campoEstado => $data['estado'], $campoArchivo => $data['archivo'] ?? null]);

                if ($anterior && $anterior !== ($data['archivo'] ?? null)) {
                    Storage::disk(GuardarRecepcion::DISCO)->delete($anterior);
                }

                Notification::make()->title("{$titulo} actualizada")->success()->send();
            });
    }
}
