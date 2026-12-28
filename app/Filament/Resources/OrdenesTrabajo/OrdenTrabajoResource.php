<?php

namespace App\Filament\Resources\OrdenesTrabajo;

use App\Enums\EstadoOrden;
use App\Enums\GrupoMenu;
use App\Filament\Resources\OrdenesTrabajo\Pages\CreateOrdenTrabajo;
use App\Filament\Resources\OrdenesTrabajo\Pages\EditOrdenTrabajo;
use App\Filament\Resources\OrdenesTrabajo\Pages\ListOrdenesTrabajo;
use App\Filament\Resources\OrdenesTrabajo\Pages\ViewOrdenTrabajo;
use App\Filament\Resources\OrdenesTrabajo\RelationManagers\HistorialRelationManager;
use App\Filament\Resources\OrdenesTrabajo\RelationManagers\ItemsRelationManager;
use App\Filament\Resources\OrdenesTrabajo\Schemas\OrdenTrabajoInfolist;
use App\Filament\Resources\OrdenesTrabajo\Schemas\RecepcionForm;
use App\Filament\Resources\OrdenesTrabajo\Tables\OrdenesTrabajoTable;
use App\Filament\Resources\RecursoBase;
use App\Models\OrdenTrabajo;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Órdenes de trabajo (RF-04): recepción, estados por instrumento y cobro. */
class OrdenTrabajoResource extends RecursoBase
{
    protected static ?string $model = OrdenTrabajo::class;

    protected static ?string $modelLabel = 'orden de trabajo';

    protected static ?string $pluralModelLabel = 'órdenes de trabajo';

    protected static ?string $slug = 'ordenes-trabajo';

    protected static string|UnitEnum|null $navigationGroup = GrupoMenu::Recepcion;

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $recordTitleAttribute = 'codigo';

    public static function form(Schema $schema): Schema
    {
        return RecepcionForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return OrdenTrabajoInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OrdenesTrabajoTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->delAlcanceDe(auth()->user())->with(['cliente', 'contrato', 'recibidoPor']);
    }

    /** Órdenes abiertas (ni entregadas ni anuladas). */
    public static function getNavigationBadge(): ?string
    {
        $abiertas = static::getEloquentQuery()->whereNotIn('estado', [EstadoOrden::Entregado->value, EstadoOrden::Anulada->value])->count();

        return $abiertas > 0 ? (string) $abiertas : null;
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['codigo'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Cliente' => $record->cliente?->nombre, 'Estado' => $record->estado?->getLabel()];
    }

    public static function getRelations(): array
    {
        return [ItemsRelationManager::class, HistorialRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrdenesTrabajo::route('/'),
            'create' => CreateOrdenTrabajo::route('/create'),
            'view' => ViewOrdenTrabajo::route('/{record}'),
            'edit' => EditOrdenTrabajo::route('/{record}/edit'),
        ];
    }
}
