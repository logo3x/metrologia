<?php

namespace App\Filament\Resources\Contratos\Tables;

use App\Models\Contrato;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ContratosTable
{
    public static function configure(Table $table, bool $conCliente = true): Table
    {
        return $table
            ->defaultSort('codigo')
            ->columns([
                TextColumn::make('codigo')->label('Código')->searchable()->sortable()->weight('medium'),
                TextColumn::make('nombre')->searchable()->sortable()->wrap(),
                TextColumn::make('cliente.nombre')->label('Cliente')->searchable()->sortable()->visible($conCliente),
                TextColumn::make('zona')->sortable()->toggleable(),
                TextColumn::make('fecha_fin')->label('Fin')->date('d/m/Y')->sortable()->toggleable(),
                TextColumn::make('campos_count')->label('Campos')->counts('campos')->sortable()->alignCenter(),
                IconColumn::make('activo')->boolean()->sortable(),
            ])
            ->filters([
                SelectFilter::make('cliente')->relationship('cliente', 'nombre')->searchable()->preload()->visible($conCliente),
                SelectFilter::make('zona')->options(fn () => array_combine(Contrato::zonasExistentes(), Contrato::zonasExistentes())),
                TernaryFilter::make('activo'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->hidden(fn (Contrato $record) => $record->estaEnUso()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->authorizeIndividualRecords('delete'),
                ]),
            ]);
    }
}
