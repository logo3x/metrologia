<?php

namespace App\Filament\Resources\Calibraciones;

use App\Enums\EstadoCalibracion;
use App\Enums\GrupoMenu;
use App\Filament\Resources\Calibraciones\Pages\EditCalibracion;
use App\Filament\Resources\Calibraciones\Pages\ListCalibraciones;
use App\Filament\Resources\Calibraciones\Pages\ViewCalibracion;
use App\Filament\Resources\Calibraciones\Schemas\CalibracionForm;
use App\Filament\Resources\Calibraciones\Schemas\CalibracionInfolist;
use App\Filament\Resources\RecursoBase;
use App\Models\Calibracion;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Calibraciones (RF-08) y su revisión técnica (RF-09). */
class CalibracionResource extends RecursoBase
{
    protected static ?string $model = Calibracion::class;

    protected static ?string $modelLabel = 'calibración';

    protected static ?string $pluralModelLabel = 'calibraciones';

    protected static ?string $slug = 'calibraciones';

    protected static string|UnitEnum|null $navigationGroup = GrupoMenu::Laboratorio;

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    /** Las que esperan revisión. */
    public static function getNavigationBadge(): ?string
    {
        $cuantas = Calibracion::query()->where('estado', EstadoCalibracion::EnRevision)->count();

        return $cuantas > 0 ? (string) $cuantas : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Esperando revisión';
    }

    public static function form(Schema $schema): Schema
    {
        return CalibracionForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CalibracionInfolist::configure($schema);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['item.instrumento', 'item.orden.cliente', 'metrologo', 'aprobador']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('item.instrumento.descripcion')
                    ->label('Instrumento')
                    ->weight('medium')
                    ->description(fn (Calibracion $record) => $record->item->instrumento->nombreCompleto())
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('item.instrumento', fn (Builder $q) => $q
                        ->where('descripcion', 'like', "%{$search}%")
                        ->orWhere('numero_serie', 'like', "%{$search}%")
                        ->orWhere('tag', 'like', "%{$search}%"))),
                TextColumn::make('item.orden.codigo')->label('Orden')->fontFamily('mono')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('item.orden', fn (Builder $q) => $q->where('codigo', 'like', "%{$search}%"))),
                TextColumn::make('item.orden.cliente.nombre')->label('Cliente')->wrap(),
                TextColumn::make('metrologo.name')->label('Metrólogo'),
                TextColumn::make('estado')->badge(),
                TextColumn::make('resultado')->badge()->placeholder('—')->toggleable(),
                TextColumn::make('updated_at')->label('Actualizada')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('estado')->options(EstadoCalibracion::class),
                SelectFilter::make('metrologo')->relationship('metrologo', 'name'),
            ])
            ->recordActions([
                EditAction::make()->label('Registrar'),
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCalibraciones::route('/'),
            'view' => ViewCalibracion::route('/{record}'),
            'edit' => EditCalibracion::route('/{record}/edit'),
        ];
    }
}
