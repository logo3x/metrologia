<?php

namespace App\Filament\Portal\Resources\Certificados;

use App\Enums\EstadoCertificado;
use App\Filament\Portal\Acciones\DescargarCertificadosZip;
use App\Filament\Portal\Resources\Certificados\Pages\ListCertificadosPortal;
use App\Filament\Portal\Resources\RecursoDelPortal;
use App\Filament\Resources\Certificados\CertificadoResource;
use App\Models\Certificado;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Certificados del cliente: descargar, verificar y bajar varios en ZIP. */
class CertificadoPortalResource extends RecursoDelPortal
{
    protected static ?string $model = Certificado::class;

    protected static ?string $modelLabel = 'certificado';

    protected static ?string $pluralModelLabel = 'certificados';

    protected static ?string $slug = 'certificados';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['instrumento']))
            ->defaultSort('emitido_at', 'desc')
            ->columns([
                TextColumn::make('numero')->label('Certificado')->fontFamily('mono')->weight('medium')->searchable()->sortable(),
                TextColumn::make('instrumento.descripcion')->label('Equipo')->searchable()->wrap()
                    ->description(fn (Certificado $record) => collect([
                        $record->instrumento?->numero_serie ? 'S/N '.$record->instrumento->numero_serie : null,
                        $record->instrumento?->tag ? 'TAG '.$record->instrumento->tag : null,
                    ])->filter()->implode(' · ') ?: null),
                TextColumn::make('fecha_calibracion')->label('Calibrado')->date('d/m/Y')->sortable(),
                TextColumn::make('vigente_hasta')->label('Próxima calibración')->date('d/m/Y')->sortable()->placeholder('Sin fecha')
                    ->description(fn (Certificado $record) => CertificadoResource::textoDias($record)),
                TextColumn::make('estado_vigencia')->label('Estado')->badge()->state(fn (Certificado $record) => $record->vigencia()),
                TextColumn::make('codigo_verificacion')->label('Verificación')->fontFamily('mono')->copyable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('estado')
                    ->options(EstadoCertificado::class)
                    ->default(EstadoCertificado::Emitido->value),
            ])
            ->recordActions([
                Action::make('pdf')
                    ->label('PDF')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->hidden(fn (Certificado $record) => $record->estaAnulado())
                    ->url(fn (Certificado $record) => route('filament.portal.certificados.pdf', $record), shouldOpenInNewTab: true),
                Action::make('verificar')
                    ->label('Verificar')
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->color('gray')
                    ->url(fn (Certificado $record) => route('verificacion.ver', $record->codigo_verificacion), shouldOpenInNewTab: true),
            ])
            ->toolbarActions([
                BulkAction::make('zip')
                    ->label('Descargar en ZIP')
                    ->icon(Heroicon::OutlinedArchiveBoxArrowDown)
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records) => DescargarCertificadosZip::entregar($records->modelKeys())),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListCertificadosPortal::route('/')];
    }
}
