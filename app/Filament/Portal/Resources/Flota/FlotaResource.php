<?php

namespace App\Filament\Portal\Resources\Flota;

use App\Filament\Portal\Acciones\DescargarCertificadosZip;
use App\Filament\Portal\Resources\Flota\Pages\ListFlota;
use App\Filament\Portal\Resources\Flota\Pages\ViewEquipo;
use App\Filament\Portal\Resources\RecursoDelPortal;
use App\Filament\Resources\Certificados\CertificadoResource;
use App\Models\Certificado;
use App\Models\Contrato;
use App\Models\Instrumento;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Radio;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Flota de equipos del cliente (RF-14): todos los instrumentos que ha
 * calibrado con el laboratorio, con el semáforo de su calibración, y la
 * descarga de sus certificados en ZIP.
 */
class FlotaResource extends RecursoDelPortal
{
    protected static ?string $model = Instrumento::class;

    protected static ?string $modelLabel = 'equipo';

    protected static ?string $pluralModelLabel = 'mis equipos';

    protected static ?string $navigationLabel = 'Mis equipos';

    protected static ?string $slug = 'equipos';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?string $recordTitleAttribute = 'descripcion';

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['certificadoVigente', 'magnitud', 'contrato', 'campo']))
            ->defaultSort('descripcion')
            ->columns([
                TextColumn::make('descripcion')
                    ->label('Equipo')
                    ->weight('medium')
                    ->searchable(['descripcion', 'marca', 'modelo'])
                    ->sortable()
                    ->description(fn (Instrumento $record) => trim($record->marca.' '.$record->modelo) ?: null),
                TextColumn::make('numero_serie')->label('Serie')->searchable()->placeholder('—')
                    ->description(fn (Instrumento $record) => $record->tag ? 'TAG '.$record->tag : null),
                TextColumn::make('magnitud.nombre')->label('Magnitud')->badge()->color('gray'),
                TextColumn::make('contrato.codigo')->label('Contrato')->placeholder('—')->toggleable()
                    ->description(fn (Instrumento $record) => $record->campo?->nombre),
                TextColumn::make('certificadoVigente.numero')->label('Último certificado')->fontFamily('mono')->placeholder('—')
                    ->description(fn (Instrumento $record) => $record->certificadoVigente ? 'Calibrado el '.$record->certificadoVigente->fecha_calibracion->format('d/m/Y') : null),
                TextColumn::make('certificadoVigente.vigente_hasta')
                    ->label('Próxima calibración')
                    ->date('d/m/Y')
                    ->placeholder(fn (Instrumento $record) => $record->certificadoVigente ? 'Sin fecha' : '—')
                    ->description(fn (Instrumento $record) => $record->certificadoVigente ? CertificadoResource::textoDias($record->certificadoVigente) : null),
                TextColumn::make('semaforo')
                    ->label('Estado')
                    ->state(fn (Instrumento $record) => $record->vigenciaCalibracion())
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('calibracion')
                    ->label('Calibración')
                    ->options(Instrumento::FILTRO_VIGENCIA)
                    ->query(fn (Builder $query, array $data): Builder => $query->conVigencia($data['value'] ?? null)),
                SelectFilter::make('magnitud')->relationship('magnitud', 'nombre')->preload(),
                SelectFilter::make('contrato_id')
                    ->label('Contrato')
                    ->options(fn () => Contrato::query()->where('cliente_id', auth()->user()?->cliente_id ?? 0)->orderBy('codigo')->pluck('codigo', 'id')),
                TernaryFilter::make('activo')->label('En uso')->default(true),
            ])
            ->recordActions([
                Action::make('certificado')
                    ->label('Certificado')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('gray')
                    ->visible(fn (Instrumento $record) => $record->certificadoVigente !== null)
                    ->url(fn (Instrumento $record) => route('filament.portal.certificados.pdf', $record->certificadoVigente), shouldOpenInNewTab: true),
                ViewAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('zip')
                    ->label('Descargar certificados (ZIP)')
                    ->icon(Heroicon::OutlinedArchiveBoxArrowDown)
                    ->color('primary')
                    ->modalHeading('Descargar certificados en ZIP')
                    ->modalSubmitActionLabel('Descargar')
                    ->schema([
                        Radio::make('alcance')
                            ->label('Qué certificados')
                            ->options([
                                'ultimo' => 'El último certificado de cada equipo',
                                'todos' => 'Todo el historial de certificados de los equipos',
                            ])
                            ->default('ultimo')
                            ->required(),
                    ])
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, array $data) => DescargarCertificadosZip::entregar(self::certificadosDe($records, $data['alcance'] ?? 'ultimo'))),
            ]);
    }

    /**
     * @param  Collection<int, Instrumento>  $equipos
     * @return list<int>
     */
    public static function certificadosDe(Collection $equipos, string $alcance): array
    {
        if ($alcance === 'todos') {
            return Certificado::query()->emitidos()->whereIn('instrumento_id', $equipos->modelKeys())->pluck('id')->all();
        }

        return $equipos->map(fn (Instrumento $equipo) => $equipo->certificadoVigente?->getKey())->filter()->values()->all();
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Equipo')
                    ->columns(3)
                    ->columnSpan(2)
                    ->schema([
                        TextEntry::make('descripcion')->label('Equipo'),
                        TextEntry::make('marca')->placeholder('—')->helperText(fn (Instrumento $record) => $record->modelo),
                        TextEntry::make('magnitud.nombre')->label('Magnitud'),
                        TextEntry::make('numero_serie')->label('Serie')->placeholder('—')->copyable(),
                        TextEntry::make('tag')->label('TAG')->placeholder('—'),
                        TextEntry::make('rango')->label('Rango')->placeholder('—')->helperText(fn (Instrumento $record) => $record->resolucion ? 'Resolución '.$record->resolucion : null),
                        TextEntry::make('contrato.codigo')->label('Contrato')->placeholder('—'),
                        TextEntry::make('campo.nombre')->label('Campo')->placeholder('—'),
                    ]),
                Section::make('Calibración')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('semaforo')->label('Estado')->badge()
                            ->state(fn (Instrumento $record) => $record->vigenciaCalibracion()),
                        TextEntry::make('certificadoVigente.numero')->label('Último certificado')->fontFamily('mono')->placeholder('Aún sin certificado')
                            ->url(fn (Instrumento $record) => $record->certificadoVigente ? route('filament.portal.certificados.pdf', $record->certificadoVigente) : null, shouldOpenInNewTab: true),
                        TextEntry::make('certificadoVigente.vigente_hasta')->label('Próxima calibración')->date('d/m/Y')->placeholder('—')
                            ->helperText(fn (Instrumento $record) => $record->certificadoVigente ? CertificadoResource::textoDias($record->certificadoVigente) : null),
                    ]),
                Section::make('Historial de certificados')
                    ->columnSpanFull()
                    ->schema([
                        ViewEntry::make('certificados')->hiddenLabel()->view('filament.portal.historial-certificados'),
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFlota::route('/'),
            'view' => ViewEquipo::route('/{record}'),
        ];
    }
}
