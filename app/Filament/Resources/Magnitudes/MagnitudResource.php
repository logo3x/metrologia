<?php

namespace App\Filament\Resources\Magnitudes;

use App\Enums\GrupoMenu;
use App\Filament\Resources\Magnitudes\Pages\ManageMagnitudes;
use App\Filament\Resources\RecursoBase;
use App\Models\Magnitud;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Magnitudes que calibra el laboratorio. */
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
