<?php

namespace App\Filament\Resources\OrdenesTrabajo\RelationManagers;

use App\Models\HistorialEstadoOrden;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Línea de tiempo de la OT: solo lectura, nunca se edita. */
class HistorialRelationManager extends RelationManager
{
    protected static string $relationship = 'historial';

    protected static ?string $title = 'Línea de tiempo';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['usuario', 'item.instrumento']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Fecha')->dateTime('d/m/Y H:i')
                    ->description(fn (HistorialEstadoOrden $record) => $record->created_at?->diffForHumans()),
                TextColumn::make('estado')->badge(),
                TextColumn::make('item.instrumento.descripcion')
                    ->label('Instrumento')
                    ->placeholder('Toda la orden')
                    ->description(fn (HistorialEstadoOrden $record) => $record->item?->instrumento?->numero_serie),
                TextColumn::make('comentario')->wrap()->placeholder('—'),
                IconColumn::make('publico')->label('Lo ve el cliente')->boolean(),
                TextColumn::make('usuario.name')->label('Quién')->placeholder('Sistema'),
            ])
            ->paginated([10, 25, 50]);
    }
}
