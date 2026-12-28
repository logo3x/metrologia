<?php

namespace App\Filament\Resources\Patrones;

use App\Enums\GrupoMenu;
use App\Filament\Resources\Patrones\Pages\ManagePatrones;
use App\Filament\Resources\RecursoBase;
use App\Models\Magnitud;
use App\Models\Patron;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Patrones de referencia del laboratorio (RF-07). El menú avisa cuántos
 * están vencidos o vencen en los próximos 30 días.
 */
class PatronResource extends RecursoBase
{
    protected static ?string $model = Patron::class;

    protected static ?string $modelLabel = 'patrón';

    protected static ?string $pluralModelLabel = 'patrones';

    protected static ?string $slug = 'patrones';

    protected static string|UnitEnum|null $navigationGroup = GrupoMenu::Laboratorio;

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?string $recordTitleAttribute = 'codigo';

    public static function getNavigationBadge(): ?string
    {
        $cuantos = Patron::query()->requierenAtencion()->count();

        return $cuantos > 0 ? (string) $cuantos : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return Patron::query()->where('activo', true)->whereDate('fecha_vencimiento', '<', today())->exists() ? 'danger' : 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Vencidos o por vencer en 30 días';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                TextInput::make('codigo')->label('Código interno')->required()->maxLength(50)->unique(ignoreRecord: true),
                TextInput::make('nombre')->required()->maxLength(150)->columnSpan(2),
                Select::make('magnitud_id')
                    ->label('Magnitud')
                    ->options(fn () => Magnitud::query()->orderBy('nombre')->pluck('nombre', 'id'))
                    ->required(),
                TextInput::make('marca')->maxLength(100),
                TextInput::make('modelo')->maxLength(100),
                TextInput::make('numero_serie')->label('Número de serie')->maxLength(100),
                TextInput::make('rango')->maxLength(100),
                TextInput::make('incertidumbre')->label('Incertidumbre (del certificado)')->maxLength(100),
                TextInput::make('numero_certificado')->label('N.º de certificado')->maxLength(100),
                TextInput::make('laboratorio_calibrador')->label('Laboratorio que lo calibró')->maxLength(150)->columnSpan(2),
                DatePicker::make('fecha_calibracion')->label('Calibrado el'),
                DatePicker::make('fecha_vencimiento')->label('Vence el')->required()->after('fecha_calibracion'),
                FileUpload::make('archivo_certificado')
                    ->label('Certificado (PDF)')
                    ->acceptedFileTypes(['application/pdf'])
                    ->maxSize(10240)
                    ->disk('local')
                    ->directory('patrones')
                    ->visibility('private')
                    ->downloadable()
                    ->columnSpan(2),
                Toggle::make('en_mantenimiento')->label('En mantenimiento')->inline(false)
                    ->helperText('Mientras lo esté, no se puede usar.'),
                Toggle::make('activo')->default(true)->inline(false),
                Textarea::make('observaciones')->rows(2)->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('fecha_vencimiento')
            ->columns([
                TextColumn::make('codigo')->label('Código')->searchable()->sortable()->weight('bold'),
                TextColumn::make('nombre')->searchable()->wrap()
                    ->description(fn (Patron $record) => trim($record->marca.' '.$record->modelo.' '.($record->numero_serie ? 'S/N '.$record->numero_serie : '')) ?: null),
                TextColumn::make('magnitud.nombre')->label('Magnitud')->badge()->color('gray'),
                TextColumn::make('numero_certificado')->label('Certificado')->toggleable(),
                TextColumn::make('fecha_vencimiento')->label('Vence')->date('d/m/Y')->sortable()
                    ->description(fn (Patron $record) => $record->fecha_vencimiento->diffForHumans()),
                TextColumn::make('estado')
                    ->state(fn (Patron $record) => $record->estado())
                    ->badge(),
            ])
            ->filters([
                Filter::make('atencion')->label('Vencidos o por vencer')->query(fn (Builder $query) => $query->requierenAtencion()),
                SelectFilter::make('magnitud')->relationship('magnitud', 'nombre')->preload(),
                TernaryFilter::make('activo'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->hidden(fn (Patron $record) => $record->estaEnUso()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePatrones::route('/')];
    }
}
