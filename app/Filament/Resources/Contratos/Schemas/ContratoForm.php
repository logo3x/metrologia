<?php

namespace App\Filament\Resources\Contratos\Schemas;

use App\Models\Contrato;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ContratoForm
{
    /**
     * @param  bool  $conCliente  false dentro de la ficha del cliente, donde el
     *                            cliente ya está dado.
     */
    public static function configure(Schema $schema, bool $conCliente = true): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('cliente_id')
                    ->label('Cliente')
                    ->relationship(
                        'cliente',
                        'nombre',
                        // Los activos, más el que ya tiene el contrato aunque esté inactivo.
                        modifyQueryUsing: fn (Builder $query, ?Contrato $record) => $query
                            ->where(fn (Builder $q) => $q->where('activo', true)->when($record, fn ($q) => $q->orWhere('id', $record->cliente_id))),
                    )
                    ->searchable()
                    ->preload()
                    ->required()
                    ->visible($conCliente)
                    ->columnSpanFull(),
                TextInput::make('codigo')
                    ->label('Código')
                    ->required()
                    ->maxLength(50)
                    ->unique(ignoreRecord: true),
                TextInput::make('nombre')->required()->maxLength(255),
                TextInput::make('zona')
                    ->maxLength(100)
                    ->datalist(fn () => Contrato::zonasExistentes())
                    ->helperText('Elija una existente o escriba una nueva.'),
                Toggle::make('activo')->default(true)->inline(false),
                DatePicker::make('fecha_inicio')->label('Inicio'),
                DatePicker::make('fecha_fin')->label('Fin')->afterOrEqual('fecha_inicio'),
                Textarea::make('descripcion')->label('Descripción')->rows(3)->columnSpanFull(),
            ]);
    }
}
