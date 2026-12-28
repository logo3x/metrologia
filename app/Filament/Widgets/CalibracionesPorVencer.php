<?php

namespace App\Filament\Widgets;

use App\Enums\VigenciaCalibracion;
use App\Filament\Resources\Certificados\CertificadoResource;
use App\Models\Certificado;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Inicio del panel: equipos de clientes cuya calibración vence en los
 * próximos 30 días o ya venció (RF-13). Sirve para llamar al cliente y
 * ofrecer la recalibración.
 */
class CalibracionesPorVencer extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Calibraciones de equipos por vencer';

    public static function canView(): bool
    {
        return CertificadoResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Certificado::query()
                ->delAlcanceDe(auth()->user())
                ->porVencer(VigenciaCalibracion::DIAS_POR_VENCER)
                ->with(['instrumento', 'cliente']))
            ->defaultSort('vigente_hasta')
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->emptyStateHeading('Ningún equipo vence en los próximos 30 días')
            ->emptyStateIcon('heroicon-o-check-badge')
            ->columns([
                TextColumn::make('instrumento.descripcion')->label('Equipo')
                    ->description(fn (Certificado $record) => $record->instrumento?->nombreCompleto()),
                TextColumn::make('cliente.nombre')->label('Cliente')->wrap(),
                TextColumn::make('numero')->label('Certificado')->fontFamily('mono'),
                TextColumn::make('vigente_hasta')->label('Próxima calibración')->date('d/m/Y')->sortable()
                    ->color(fn (Certificado $record) => $record->vigencia()->getColor())
                    ->description(fn (Certificado $record) => CertificadoResource::textoDias($record)),
                TextColumn::make('avisado')->label('Aviso al cliente')
                    ->state(fn (Certificado $record) => $record->avisos()->latest('enviado_at')->first()?->enviado_at?->format('d/m/Y'))
                    ->placeholder('Pendiente'),
            ])
            ->recordUrl(fn (Certificado $record) => CertificadoResource::getUrl('view', ['record' => $record]))
            ->headerActions([
                Action::make('todos')->label('Ver todos')->link()
                    ->url(CertificadoResource::getUrl('index', ['tab' => 'por_vencer'])),
            ]);
    }
}
