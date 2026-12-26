<?php

namespace App\Filament\Resources\Usuarios\Tables;

use App\Enums\RolSistema;
use App\Models\User;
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

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Nombre')->searchable()->sortable()->weight('medium'),
                TextColumn::make('documento_identidad')
                    ->label('Cédula')
                    // Se busca con o sin puntos.
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(
                        'documento_identidad',
                        'like',
                        '%'.(User::normalizarDocumento($search) ?? $search).'%',
                    )),
                TextColumn::make('email')->label('Correo')->searchable()->sortable(),
                TextColumn::make('roles.name')
                    ->label('Rol')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => RolSistema::etiqueta($state)),
                TextColumn::make('cliente.nombre')->label('Cliente')->placeholder('—')->sortable(),
                IconColumn::make('activo')->boolean()->sortable(),
                TextColumn::make('last_login_at')->label('Último ingreso')->since()->sortable()->placeholder('Nunca'),
                TextColumn::make('email_verified_at')->label('Correo verificado')->dateTime('d/m/Y H:i')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Creado')->dateTime('d/m/Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->label('Actualizado')->dateTime('d/m/Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('rol')
                    ->options(collect(RolSistema::cases())->mapWithKeys(fn (RolSistema $r) => [$r->value => $r->getLabel()]))
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['value'],
                        fn (Builder $q, string $rol) => $q->whereHas('roles', fn (Builder $r) => $r->where('name', $rol)),
                    )),
                SelectFilter::make('cliente')->relationship('cliente', 'nombre')->searchable()->preload(),
                TernaryFilter::make('activo'),
            ])
            ->recordActions([
                EditAction::make(),
                // Nadie se borra a sí mismo, ni el superadministrador (al que
                // Gate::before le deja pasar la política).
                DeleteAction::make()->hidden(fn (User $record) => $record->is(auth()->user())),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords('delete')
                        ->action(fn ($records) => $records->reject(fn (User $u) => $u->is(auth()->user()))->each->delete()),
                ]),
            ]);
    }
}
