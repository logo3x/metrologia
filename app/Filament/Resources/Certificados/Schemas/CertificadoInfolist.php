<?php

namespace App\Filament\Resources\Certificados\Schemas;

use App\Filament\Resources\Certificados\CertificadoResource;
use App\Filament\Resources\OrdenesTrabajo\OrdenTrabajoResource;
use App\Models\Certificado;
use App\Services\Certificados\Certificados;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CertificadoInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Equipo')
                    ->columns(3)
                    ->columnSpan(2)
                    ->schema([
                        TextEntry::make('instrumento.descripcion')->label('Equipo')
                            ->helperText(fn (Certificado $record) => $record->instrumento?->nombreCompleto()),
                        TextEntry::make('cliente.nombre')->label('Cliente'),
                        TextEntry::make('orden')->label('Orden')->fontFamily('mono')
                            ->state(fn (Certificado $record) => $record->calibracion?->item?->orden?->codigo)
                            ->url(fn (Certificado $record) => $record->calibracion?->item ? OrdenTrabajoResource::getUrl('view', ['record' => $record->calibracion->item->orden_trabajo_id]) : null),
                        TextEntry::make('fecha_calibracion')->label('Fecha de calibración')->date('d/m/Y'),
                        TextEntry::make('vigente_hasta')->label('Próxima calibración')->date('d/m/Y')->placeholder('Sin fecha sugerida')
                            ->color(fn (Certificado $record) => $record->vigencia()->getColor())
                            ->helperText(fn (Certificado $record) => CertificadoResource::textoDias($record)),
                        TextEntry::make('emitido_at')->label('Emitido')->dateTime('d/m/Y H:i'),
                    ]),
                Section::make('Estado')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('vigencia')->label('Estado')->state(fn (Certificado $record) => $record->vigencia())->badge(),
                        TextEntry::make('firmante.name')->label('Firmó'),
                        TextEntry::make('codigo_verificacion')->label('Código de verificación')->fontFamily('mono')->copyable()
                            ->url(fn (Certificado $record) => Certificados::urlDeVerificacion($record->codigo_verificacion), shouldOpenInNewTab: true),
                        TextEntry::make('reemplazaA.numero')->label('Reemplaza a')->placeholder('—')
                            ->url(fn (Certificado $record) => $record->reemplaza_a_id ? CertificadoResource::getUrl('view', ['record' => $record->reemplaza_a_id]) : null),
                        TextEntry::make('reemplazadoPor.numero')->label('Reemplazado por')
                            ->visible(fn (Certificado $record) => $record->reemplazadoPor !== null)
                            ->url(fn (Certificado $record) => $record->reemplazadoPor ? CertificadoResource::getUrl('view', ['record' => $record->reemplazadoPor]) : null),
                    ]),
                Section::make('Anulación')
                    ->columns(3)
                    ->columnSpanFull()
                    ->visible(fn (Certificado $record) => $record->estaAnulado())
                    ->schema([
                        TextEntry::make('motivo_anulacion')->label('Motivo')->columnSpan(2),
                        TextEntry::make('anuladoPor.name')->label('Anuló')
                            ->helperText(fn (Certificado $record) => $record->anulado_at?->format('d/m/Y H:i')),
                    ]),
                Section::make('Integridad')
                    ->columnSpanFull()
                    ->collapsed()
                    ->schema([
                        TextEntry::make('hash_sha256')->label('Huella SHA-256 del PDF emitido')->fontFamily('mono')->copyable(),
                        TextEntry::make('integro')->label('Archivo guardado')
                            ->state(fn (Certificado $record) => app(Certificados::class)->integro($record) ? 'Íntegro: coincide con la huella' : 'NO coincide con la huella o falta el archivo')
                            ->color(fn (Certificado $record) => app(Certificados::class)->integro($record) ? 'success' : 'danger'),
                    ]),
            ]);
    }
}
