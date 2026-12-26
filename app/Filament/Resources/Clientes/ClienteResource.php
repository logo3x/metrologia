<?php

namespace App\Filament\Resources\Clientes;

use App\Enums\GrupoMenu;
use App\Filament\Resources\Clientes\Pages\CreateCliente;
use App\Filament\Resources\Clientes\Pages\EditCliente;
use App\Filament\Resources\Clientes\Pages\ListClientes;
use App\Filament\Resources\Clientes\RelationManagers\ContactosRelationManager;
use App\Filament\Resources\Clientes\RelationManagers\ContratosRelationManager;
use App\Filament\Resources\Clientes\Schemas\ClienteForm;
use App\Filament\Resources\Clientes\Tables\ClientesTable;
use App\Filament\Resources\RecursoBase;
use App\Models\Cliente;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ClienteResource extends RecursoBase
{
    protected static ?string $model = Cliente::class;

    protected static ?string $modelLabel = 'cliente';

    protected static ?string $pluralModelLabel = 'clientes';

    protected static string|UnitEnum|null $navigationGroup = GrupoMenu::Clientes;

    protected static ?int $navigationSort = 0;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $recordTitleAttribute = 'nombre';

    public static function form(Schema $schema): Schema
    {
        return ClienteForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ClientesTable::configure($table);
    }

    /** El listado solo trae lo del alcance de quien consulta (la política lo vuelve a comprobar). */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->delAlcanceDe(auth()->user());
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['nombre', 'numero_documento', 'email'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter(['Documento' => $record->documentoFormateado(), 'Tipo' => $record->tipo->getLabel()]);
    }

    public static function getRelations(): array
    {
        return [
            ContactosRelationManager::class,
            ContratosRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClientes::route('/'),
            'create' => CreateCliente::route('/create'),
            'edit' => EditCliente::route('/{record}/edit'),
        ];
    }
}
