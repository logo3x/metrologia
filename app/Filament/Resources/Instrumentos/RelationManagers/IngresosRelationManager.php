<?php

namespace App\Filament\Resources\Instrumentos\RelationManagers;

use App\Filament\Resources\OrdenesTrabajo\OrdenTrabajoResource;
use App\Models\ItemOrden;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Cada vez que el instrumento entró al laboratorio, con su orden y estado. */
class IngresosRelationManager extends RelationManager
{
    protected static string $relationship = 'itemsOrden';

    protected static ?string $title = 'Ingresos al laboratorio';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('orden'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('orden.codigo')->label('Orden')->weight('medium'),
                TextColumn::make('orden.recibido_at')->label('Recibido')->dateTime('d/m/Y H:i'),
                TextColumn::make('estado')->badge(),
                TextColumn::make('metrologo.name')->label('Metrólogo')->placeholder('Sin asignar'),
            ])
            ->recordActions([
                Action::make('ver')
                    ->label('Ver orden')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (ItemOrden $record) => OrdenTrabajoResource::getUrl('view', ['record' => $record->orden_trabajo_id])),
            ]);
    }
}
