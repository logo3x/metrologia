<?php

namespace App\Filament\Resources\Instrumentos;

use App\Enums\GrupoMenu;
use App\Filament\Resources\Instrumentos\Pages\CreateInstrumento;
use App\Filament\Resources\Instrumentos\Pages\EditInstrumento;
use App\Filament\Resources\Instrumentos\Pages\ListInstrumentos;
use App\Filament\Resources\Instrumentos\RelationManagers\IngresosRelationManager;
use App\Filament\Resources\Instrumentos\Schemas\InstrumentoForm;
use App\Filament\Resources\Instrumentos\Tables\InstrumentosTable;
use App\Filament\Resources\RecursoBase;
use App\Models\Instrumento;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Registro maestro de instrumentos de los clientes (RF-02). */
class InstrumentoResource extends RecursoBase
{
    protected static ?string $model = Instrumento::class;

    protected static ?string $modelLabel = 'instrumento';

    protected static ?string $pluralModelLabel = 'instrumentos';

    protected static string|UnitEnum|null $navigationGroup = GrupoMenu::Recepcion;

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrench;

    protected static ?string $recordTitleAttribute = 'descripcion';

    public static function form(Schema $schema): Schema
    {
        return InstrumentoForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return InstrumentosTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->delAlcanceDe(auth()->user())->with(['cliente', 'magnitud', 'contrato', 'campo', 'certificadoVigente']);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['descripcion', 'numero_serie', 'tag'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->nombreCompleto();
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Cliente' => $record->cliente?->nombre];
    }

    public static function getRelations(): array
    {
        return [IngresosRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInstrumentos::route('/'),
            'create' => CreateInstrumento::route('/create'),
            'edit' => EditInstrumento::route('/{record}/edit'),
        ];
    }
}
