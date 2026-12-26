<?php

namespace App\Filament\Resources\Clientes\RelationManagers;

use App\Models\ContactoCliente;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ContactosRelationManager extends RelationManager
{
    protected static string $relationship = 'contactos';

    protected static ?string $title = 'Contactos';

    protected static ?string $modelLabel = 'contacto';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('nombre')->required()->maxLength(255),
            TextInput::make('cargo')->maxLength(100),
            TextInput::make('email')->label('Correo')->email()->maxLength(255),
            TextInput::make('telefono')->label('Teléfono')->tel()->maxLength(50),
            Fieldset::make('Funciones')
                ->columns(3)
                ->schema([
                    Checkbox::make('es_solicitante')->label('Solicitante'),
                    Checkbox::make('es_calidad')->label('Calidad'),
                    Checkbox::make('es_facturacion')->label('Facturación'),
                ]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('nombre')
            ->columns([
                TextColumn::make('nombre')->searchable()->weight('medium'),
                TextColumn::make('cargo'),
                TextColumn::make('email')->label('Correo')->copyable(),
                TextColumn::make('telefono')->label('Teléfono'),
                TextColumn::make('funciones')
                    ->state(fn (ContactoCliente $record) => $record->funciones())
                    ->badge()
                    ->separator(', '),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
