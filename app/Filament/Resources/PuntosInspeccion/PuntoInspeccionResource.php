<?php

namespace App\Filament\Resources\PuntosInspeccion;

use App\Enums\GrupoMenu;
use App\Filament\Resources\PuntosInspeccion\Pages\ManagePuntosInspeccion;
use App\Filament\Resources\RecursoBase;
use App\Models\PuntoInspeccion;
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

/**
 * Puntos del checklist de recepción (RF-03). Cada recepción guarda su propia
 * copia: cambiar o quitar un punto no altera las actas ya hechas.
 */
class PuntoInspeccionResource extends RecursoBase
{
    protected static ?string $model = PuntoInspeccion::class;

    protected static ?string $modelLabel = 'punto de inspección';

    protected static ?string $pluralModelLabel = 'puntos de inspección';

    protected static ?string $slug = 'puntos-de-inspeccion';

    protected static string|UnitEnum|null $navigationGroup = GrupoMenu::Laboratorio;

    protected static ?int $navigationSort = 9;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static ?string $recordTitleAttribute = 'nombre';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nombre')->required()->maxLength(100)->unique(ignoreRecord: true),
            TextInput::make('orden')->numeric()->integer()->minValue(0)->default(100)->helperText('Menor sale primero en el checklist.'),
            Toggle::make('activo')->default(true),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('orden')
            ->reorderable('orden')
            ->columns([
                TextColumn::make('nombre')->searchable()->weight('medium'),
                TextColumn::make('orden')->sortable(),
                IconColumn::make('activo')->boolean(),
            ])
            ->filters([TernaryFilter::make('activo')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePuntosInspeccion::route('/')];
    }
}
