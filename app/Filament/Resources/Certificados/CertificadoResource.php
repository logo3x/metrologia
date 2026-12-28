<?php

namespace App\Filament\Resources\Certificados;

use App\Enums\EstadoCertificado;
use App\Enums\GrupoMenu;
use App\Enums\VigenciaCalibracion;
use App\Filament\Resources\Certificados\Pages\ListCertificados;
use App\Filament\Resources\Certificados\Pages\ViewCertificado;
use App\Filament\Resources\Certificados\Schemas\CertificadoInfolist;
use App\Filament\Resources\RecursoBase;
use App\Models\Certificado;
use App\Services\Certificados\Etiquetas;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Certificados emitidos (RF-10), etiquetas (RF-11) y vencimientos de calibración (RF-13). */
class CertificadoResource extends RecursoBase
{
    protected static ?string $model = Certificado::class;

    protected static ?string $modelLabel = 'certificado';

    protected static ?string $pluralModelLabel = 'certificados';

    protected static ?string $slug = 'certificados';

    protected static ?string $recordTitleAttribute = 'numero';

    protected static string|UnitEnum|null $navigationGroup = GrupoMenu::Certificacion;

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    /** Equipos de clientes con la calibración por vencer (30 días) o vencida. */
    public static function getNavigationBadge(): ?string
    {
        $cuantos = static::getEloquentQuery()->porVencer()->count();

        return $cuantos > 0 ? (string) $cuantos : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Calibraciones por vencer o vencidas';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->delAlcanceDe(auth()->user())
            ->with(['instrumento', 'cliente', 'firmante']);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CertificadoInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('emitido_at', 'desc')
            ->columns([
                TextColumn::make('numero')->label('Certificado')->fontFamily('mono')->weight('medium')->searchable()->sortable()
                    ->description(fn (Certificado $record) => $record->codigo_verificacion),
                TextColumn::make('instrumento.descripcion')
                    ->label('Equipo')
                    ->description(fn (Certificado $record) => $record->instrumento?->nombreCompleto())
                    ->wrap()
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('instrumento', fn (Builder $q) => $q
                        ->where('descripcion', 'like', "%{$search}%")
                        ->orWhere('numero_serie', 'like', "%{$search}%")
                        ->orWhere('tag', 'like', "%{$search}%"))),
                TextColumn::make('cliente.nombre')->label('Cliente')->wrap()->searchable(),
                TextColumn::make('fecha_calibracion')->label('Calibración')->date('d/m/Y')->sortable(),
                TextColumn::make('vigente_hasta')
                    ->label('Próxima calibración')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->sortable()
                    ->color(fn (Certificado $record) => $record->vigencia()->getColor())
                    ->description(fn (Certificado $record) => self::textoDias($record)),
                TextColumn::make('vigencia')
                    ->label('Estado')
                    ->state(fn (Certificado $record) => $record->vigencia())
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('cliente')->relationship('cliente', 'nombre')->searchable()->preload(),
                SelectFilter::make('estado')->options(EstadoCertificado::class),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    Action::make('pdf')
                        ->label('Descargar PDF')
                        ->icon(Heroicon::OutlinedArrowDownTray)
                        ->url(fn (Certificado $record) => route('filament.admin.certificados.pdf', $record)),
                    ...collect(Etiquetas::opciones())->map(fn (string $nombre, string $tamano) => Action::make("etiqueta_{$tamano}")
                        ->label("Etiqueta {$nombre}")
                        ->icon(Heroicon::OutlinedQrCode)
                        ->hidden(fn (Certificado $record) => $record->estaAnulado())
                        ->url(fn (Certificado $record) => route('filament.admin.certificados.etiqueta', [$record, $tamano]), shouldOpenInNewTab: true))
                        ->values()
                        ->all(),
                ]),
            ]);
    }

    /** «Faltan 12 días», «Vencida hace 3 días», «Vence hoy». */
    public static function textoDias(Certificado $certificado): ?string
    {
        $dias = $certificado->diasParaVencer();

        if ($dias === null || $certificado->estaAnulado()) {
            return null;
        }

        return match (true) {
            $dias < 0 => 'Vencida hace '.abs($dias).' '.($dias === -1 ? 'día' : 'días'),
            $dias === 0 => 'Vence hoy',
            $dias <= VigenciaCalibracion::DIAS_POR_VENCER => "Faltan {$dias} ".($dias === 1 ? 'día' : 'días'),
            default => null,
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCertificados::route('/'),
            'view' => ViewCertificado::route('/{record}'),
        ];
    }
}
