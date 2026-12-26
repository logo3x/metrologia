<?php

namespace App\Filament\Resources\Campos\Tables;

use App\Models\Campo;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class CamposTable
{
    public static function configure(Table $table, bool $conContrato = true): Table
    {
        return $table
            ->defaultSort('nombre')
            ->columns([
                TextColumn::make('nombre')->searchable()->sortable()->weight('medium'),
                TextColumn::make('codigo')->label('Código')->searchable()->sortable(),
                TextColumn::make('contrato.codigo')->label('Contrato')->sortable()->searchable()->visible($conContrato)
                    ->description(fn (Campo $record) => $record->contrato?->nombre),
                TextColumn::make('contrato.cliente.nombre')->label('Cliente')->sortable()->visible($conContrato),
                TextColumn::make('contrato.zona')->label('Zona')->toggleable()->visible($conContrato),
                TextColumn::make('ubicacion')->label('Ubicación')->toggleable(),
                IconColumn::make('activo')->boolean()->sortable(),
            ])
            ->filters([
                SelectFilter::make('contrato')->relationship('contrato', 'codigo')->searchable()->preload()->visible($conContrato),
                TernaryFilter::make('activo'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->hidden(fn (Campo $record) => $record->estaEnUso()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->authorizeIndividualRecords('delete'),
                ]),
            ]);
    }
}
