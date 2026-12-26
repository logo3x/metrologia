<?php

namespace App\Filament\Resources\Clientes\Tables;

use App\Enums\TipoCliente;
use App\Models\Cliente;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ClientesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('nombre')
            ->columns([
                TextColumn::make('nombre')->searchable()->sortable()->weight('medium'),
                TextColumn::make('tipo')->badge()->sortable(),
                TextColumn::make('numero_documento')
                    ->label('Documento')
                    ->state(fn (Cliente $record) => $record->documentoFormateado())
                    // Se busca con o sin puntos y guiones.
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(
                        'numero_documento',
                        'like',
                        '%'.preg_replace('/[\s.\-]+/', '', $search).'%',
                    )),
                TextColumn::make('ciudad')->sortable()->toggleable(),
                TextColumn::make('email')->label('Correo')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('telefono')->label('Teléfono')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('contratos_count')->label('Contratos')->counts('contratos')->sortable()->alignCenter(),
                IconColumn::make('activo')->boolean()->sortable(),
                TextColumn::make('updated_at')->label('Actualizado')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('tipo')->options(TipoCliente::class),
                TernaryFilter::make('activo'),
            ])
            ->recordActions([
                EditAction::make(),
                // Se oculta si está en uso aunque la política ya lo niegue:
                // Gate::before deja pasar al superadministrador y el borrado
                // fallaría por la llave foránea.
                DeleteAction::make()->hidden(fn (Cliente $record) => $record->estaEnUso()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->authorizeIndividualRecords('delete'),
                ]),
            ]);
    }
}
