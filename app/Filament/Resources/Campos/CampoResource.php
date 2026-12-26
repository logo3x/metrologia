<?php

namespace App\Filament\Resources\Campos;

use App\Enums\GrupoMenu;
use App\Filament\Resources\Campos\Pages\ManageCampos;
use App\Filament\Resources\Campos\Schemas\CampoForm;
use App\Filament\Resources\Campos\Tables\CamposTable;
use App\Filament\Resources\RecursoBase;
use App\Models\Campo;
use BackedEnum;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Campos: se administran en una sola página, con crear y editar en ventana. */
class CampoResource extends RecursoBase
{
    protected static ?string $model = Campo::class;

    protected static ?string $modelLabel = 'campo';

    protected static ?string $pluralModelLabel = 'campos';

    protected static string|UnitEnum|null $navigationGroup = GrupoMenu::Clientes;

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?string $recordTitleAttribute = 'nombre';

    public static function form(Schema $schema): Schema
    {
        return CampoForm::configure($schema, contratoId: fn (Get $get) => $get('contrato_id'));
    }

    public static function table(Table $table): Table
    {
        return CamposTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->delAlcanceDe(auth()->user());
    }

    public static function getPages(): array
    {
        return ['index' => ManageCampos::route('/')];
    }
}
