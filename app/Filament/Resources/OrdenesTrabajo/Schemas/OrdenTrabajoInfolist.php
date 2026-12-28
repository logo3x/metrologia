<?php

namespace App\Filament\Resources\OrdenesTrabajo\Schemas;

use App\Models\OrdenTrabajo;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\TextSize;

class OrdenTrabajoInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Orden')
                    ->columns(3)
                    ->columnSpan(2)
                    ->schema([
                        TextEntry::make('codigo')->label('Código de rastreo')->size(TextSize::Large)->weight('bold')->fontFamily('mono')->copyable(),
                        TextEntry::make('estado')->badge(),
                        TextEntry::make('recibido_at')->label('Recibido')->dateTime('d/m/Y H:i')
                            ->helperText(fn (OrdenTrabajo $record) => $record->recibidoPor ? 'Por '.$record->recibidoPor->name : null),
                        TextEntry::make('cliente.nombre')->label('Cliente')
                            ->helperText(fn (OrdenTrabajo $record) => $record->cliente?->documentoFormateado()),
                        TextEntry::make('contacto.nombre')->label('Contacto')->placeholder('Sin contacto')
                            ->helperText(fn (OrdenTrabajo $record) => $record->contacto?->email),
                        TextEntry::make('contrato.codigo')->label('Contrato')->placeholder('Sin contrato')
                            ->helperText(fn (OrdenTrabajo $record) => $record->campo?->nombre),
                        TextEntry::make('entregado_por')->label('Entregó')->placeholder('—')
                            ->helperText(fn (OrdenTrabajo $record) => $record->documento_entregado_por ? 'CC '.$record->documento_entregado_por : null),
                        IconEntry::make('en_sitio')->label('En sitio')->boolean(),
                        TextEntry::make('observaciones')->placeholder('Sin observaciones'),
                        TextEntry::make('motivo_anulacion')->label('Motivo de anulación')->color('danger')
                            ->visible(fn (OrdenTrabajo $record) => $record->estaAnulada())->columnSpanFull(),
                    ]),
                Section::make('Cobro')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('estado_cotizacion')->label('Cotización')->badge()
                            ->url(fn (OrdenTrabajo $record) => $record->archivo_cotizacion ? route('filament.admin.ordenes.documento', [$record, 'cotizacion']) : null, shouldOpenInNewTab: true)
                            ->helperText(fn (OrdenTrabajo $record) => $record->archivo_cotizacion ? 'Clic para descargar el documento' : 'Sin documento'),
                        TextEntry::make('estado_facturacion')->label('Facturación')->badge()
                            ->url(fn (OrdenTrabajo $record) => $record->archivo_factura ? route('filament.admin.ordenes.documento', [$record, 'factura']) : null, shouldOpenInNewTab: true)
                            ->helperText(fn (OrdenTrabajo $record) => $record->archivo_factura ? 'Clic para descargar el documento' : 'Sin documento'),
                    ]),
            ]);
    }
}
