<?php

namespace App\Filament\Resources\Calibraciones\Schemas;

use App\Filament\Resources\Certificados\CertificadoResource;
use App\Filament\Resources\OrdenesTrabajo\OrdenTrabajoResource;
use App\Models\Calibracion;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CalibracionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $numero = fn (mixed $n) => $n === null ? '—' : rtrim(rtrim(number_format((float) $n, 6, ',', '.'), '0'), ',');

        return $schema
            ->columns(3)
            ->components([
                Section::make('Instrumento')
                    ->columns(3)
                    ->columnSpan(2)
                    ->schema([
                        TextEntry::make('item.instrumento.descripcion')->label('Instrumento')
                            ->helperText(fn (Calibracion $record) => $record->item->instrumento->nombreCompleto()),
                        TextEntry::make('item.orden.codigo')->label('Orden')->fontFamily('mono')
                            ->url(fn (Calibracion $record) => OrdenTrabajoResource::getUrl('view', ['record' => $record->item->orden_trabajo_id])),
                        TextEntry::make('item.orden.cliente.nombre')->label('Cliente'),
                        TextEntry::make('item.instrumento.rango')->label('Rango')->placeholder('—'),
                        TextEntry::make('item.instrumento.resolucion')->label('Resolución')->placeholder('—'),
                        TextEntry::make('item.instrumento.magnitud.nombre')->label('Magnitud'),
                    ]),
                Section::make('Estado')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('estado')->badge(),
                        TextEntry::make('metrologo.name')->label('Calibró'),
                        TextEntry::make('aprobador.name')->label('Aprobó')->placeholder('Pendiente')
                            ->helperText(fn (Calibracion $record) => $record->aprobada_at?->format('d/m/Y H:i')),
                        TextEntry::make('certificado.numero')->label('Certificado')->fontFamily('mono')
                            ->visible(fn (Calibracion $record) => $record->certificado !== null)
                            ->url(fn (Calibracion $record) => $record->certificado ? CertificadoResource::getUrl('view', ['record' => $record->certificado]) : null),
                        TextEntry::make('motivo_devolucion')->label('Motivo de la devolución')->color('danger')
                            ->visible(fn (Calibracion $record) => filled($record->motivo_devolucion)),
                    ]),
                Section::make('Condiciones')
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('fecha_calibracion')->label('Fecha')->date('d/m/Y'),
                        TextEntry::make('proxima_calibracion')->label('Próxima calibración')->date('d/m/Y')->placeholder('Sin fecha sugerida'),
                        TextEntry::make('temperatura_ambiente')->label('Temperatura')->suffix(' °C')->placeholder('—'),
                        TextEntry::make('humedad_relativa')->label('Humedad relativa')->suffix(' %')->placeholder('—'),
                        TextEntry::make('procedimiento')->placeholder('—'),
                        RepeatableEntry::make('patrones')
                            ->label('Patrones usados')
                            ->columns(3)
                            ->columnSpanFull()
                            ->schema([
                                TextEntry::make('codigo')->hiddenLabel()->weight('bold')
                                    ->helperText(fn ($record) => $record->nombre),
                                TextEntry::make('pivot.numero_certificado')->label('Certificado')->placeholder('—'),
                                TextEntry::make('pivot.vencimiento_al_usarlo')->label('Vencía')->date('d/m/Y'),
                            ]),
                    ]),
                Section::make('Puntos de medición')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('unidad')->label('Unidad')->placeholder('—'),
                        RepeatableEntry::make('puntos')
                            ->hiddenLabel()
                            ->columns(7)
                            ->placeholder('Sin puntos registrados (ver hoja de cálculo)')
                            ->schema([
                                TextEntry::make('referencia')->formatStateUsing($numero),
                                TextEntry::make('lecturas')->formatStateUsing(fn ($state) => collect((array) $state)->map($numero)->implode(' · ')),
                                TextEntry::make('promedio')->formatStateUsing($numero),
                                TextEntry::make('error')->formatStateUsing($numero),
                                TextEntry::make('desviacion')->label('Repetibilidad (s)')->formatStateUsing($numero)->placeholder('—'),
                                TextEntry::make('incertidumbre')->label('U expandida')->formatStateUsing($numero)->placeholder('—'),
                                TextEntry::make('k')->formatStateUsing($numero)->placeholder('—'),
                            ]),
                    ]),
                Section::make('Resultado')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('resultado')->label('Conformidad')->badge()->placeholder('Sin registrar'),
                        TextEntry::make('hoja_calculo')->label('Hoja de cálculo')
                            ->formatStateUsing(fn (?string $state) => $state ? 'Descargar' : null)
                            ->url(fn (Calibracion $record) => $record->hoja_calculo ? route('filament.admin.calibraciones.hoja', $record) : null, shouldOpenInNewTab: true)
                            ->placeholder('Sin hoja'),
                        TextEntry::make('observaciones')->placeholder('—'),
                    ]),
            ]);
    }
}
