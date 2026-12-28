<?php

namespace App\Filament\Portal\Widgets;

use App\Enums\VigenciaCalibracion;
use App\Filament\Portal\Resources\Flota\FlotaResource;
use App\Filament\Resources\Certificados\CertificadoResource;
use App\Models\Certificado;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/** Equipos del cliente cuya calibración vence en 30 días o ya venció. */
class EquiposPorVencer extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Calibraciones por vencer o vencidas';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Certificado::query()
                ->delAlcanceDe(auth()->user())
                ->porVencer(VigenciaCalibracion::DIAS_POR_VENCER)
                ->with(['instrumento']))
            ->defaultSort('vigente_hasta')
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->emptyStateHeading('Ningún equipo vence en los próximos 30 días')
            ->emptyStateIcon('heroicon-o-check-badge')
            ->columns([
                TextColumn::make('instrumento.descripcion')->label('Equipo')
                    ->description(fn (Certificado $record) => $record->instrumento?->identificacion()),
                TextColumn::make('numero')->label('Certificado')->fontFamily('mono'),
                TextColumn::make('vigente_hasta')->label('Próxima calibración')->date('d/m/Y')
                    ->color(fn (Certificado $record) => $record->vigencia()->getColor())
                    ->description(fn (Certificado $record) => CertificadoResource::textoDias($record)),
            ])
            ->recordUrl(fn (Certificado $record) => $record->instrumento_id ? FlotaResource::getUrl('view', ['record' => $record->instrumento_id]) : null)
            ->headerActions([
                Action::make('flota')->label('Ver mis equipos')->link()->url(FlotaResource::getUrl('index')),
            ]);
    }
}
