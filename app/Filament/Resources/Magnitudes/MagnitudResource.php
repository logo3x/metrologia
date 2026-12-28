<?php

namespace App\Filament\Resources\Magnitudes;

use App\Enums\GrupoMenu;
use App\Enums\TipoHojaCalculo;
use App\Filament\Resources\Magnitudes\Pages\ManageMagnitudes;
use App\Filament\Resources\RecursoBase;
use App\Models\Magnitud;
use App\Services\Calibraciones\HojaDeCalculo;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Magnitudes que calibra el laboratorio y su hoja de cálculo. */
class MagnitudResource extends RecursoBase
{
    protected static ?string $model = Magnitud::class;

    protected static ?string $modelLabel = 'magnitud';

    protected static ?string $pluralModelLabel = 'magnitudes';

    protected static ?string $slug = 'magnitudes';

    protected static string|UnitEnum|null $navigationGroup = GrupoMenu::Laboratorio;

    protected static ?int $navigationSort = 8;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static ?string $recordTitleAttribute = 'nombre';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nombre')->required()->maxLength(100)->unique(ignoreRecord: true),
            TextInput::make('unidad')->label('Unidad habitual')->maxLength(30)->placeholder('psi, °C, g...'),
            Radio::make('tipo_hoja')
                ->label('Hoja de cálculo')
                ->options(TipoHojaCalculo::class)
                ->default(TipoHojaCalculo::Comparacion)
                ->required(),
            TextInput::make('lecturas_por_punto')
                ->label('Lecturas por punto (sugeridas)')
                ->helperText('En ascenso y descenso, por cada sentido.')
                ->integer()
                ->minValue(1)
                ->maxValue(HojaDeCalculo::MAXIMO_LECTURAS)
                ->default(3)
                ->required(),
            TextInput::make('procedimiento')->label('Procedimiento')->placeholder('PR-MET-001 Calibración de manómetros')->maxLength(150),
            Toggle::make('acreditada')
                ->label('En el alcance de la acreditación ONAC')
                ->helperText('Solo los certificados de magnitudes acreditadas mencionan la acreditación (con el número configurado en LAB_ONAC_NUMERO).'),
            Toggle::make('activo')->default(true)->helperText('Las inactivas no se ofrecen al registrar instrumentos.'),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nombre')
            ->columns([
                TextColumn::make('nombre')->searchable()->sortable()->weight('medium'),
                TextColumn::make('unidad'),
                TextColumn::make('tipo_hoja')->label('Hoja')->badge()->color('gray'),
                TextColumn::make('lecturas_por_punto')->label('Lecturas')->alignCenter(),
                IconColumn::make('acreditada')->label('ONAC')->boolean()->alignCenter(),
                TextColumn::make('instrumentos_count')->label('Instrumentos')->counts('instrumentos')->sortable()->alignCenter(),
                IconColumn::make('activo')->boolean()->sortable(),
            ])
            ->filters([TernaryFilter::make('activo')])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->hidden(fn (Magnitud $record) => $record->estaEnUso()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageMagnitudes::route('/')];
    }
}
