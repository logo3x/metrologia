<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Certificados\CertificadoResource;
use App\Models\Certificado;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/** Inicio del panel: los últimos certificados emitidos o anulados. */
class CertificadosRecientes extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Certificados recientes';

    public static function canView(): bool
    {
        return CertificadoResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Certificado::query()
                ->delAlcanceDe(auth()->user())
                ->with(['instrumento', 'cliente'])
                ->latest('emitido_at')
                ->limit(5))
            ->paginated(false)
            ->emptyStateHeading('Aún no hay certificados emitidos')
            ->emptyStateIcon('heroicon-o-document-check')
            ->columns([
                TextColumn::make('numero')->label('Certificado')->fontFamily('mono'),
                TextColumn::make('instrumento.descripcion')->label('Equipo')
                    ->description(fn (Certificado $record) => $record->instrumento?->identificacion()),
                TextColumn::make('cliente.nombre')->label('Cliente')->wrap(),
                TextColumn::make('emitido_at')->label('Emitido')->dateTime('d/m/Y H:i'),
                TextColumn::make('estado')->label('Estado')->badge(),
            ])
            ->recordUrl(fn (Certificado $record) => CertificadoResource::getUrl('view', ['record' => $record]))
            ->headerActions([
                Action::make('todos')->label('Ver todos')->link()->url(CertificadoResource::getUrl('index')),
            ]);
    }
}
