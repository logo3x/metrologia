<?php

namespace App\Filament\Resources\OrdenesTrabajo\Tables;

use App\Enums\EstadoCotizacion;
use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOrden;
use App\Models\OrdenTrabajo;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OrdenesTrabajoTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('recibido_at', 'desc')
            ->columns([
                TextColumn::make('codigo')->label('Código')->searchable()->sortable()->weight('bold')->copyable()->fontFamily('mono'),
                TextColumn::make('cliente.nombre')->label('Cliente')->searchable()->sortable()->wrap()
                    ->description(fn (OrdenTrabajo $record) => $record->contrato?->codigo),
                TextColumn::make('items_count')->label('Instrumentos')->counts('items')->alignCenter()->sortable(),
                TextColumn::make('estado')->badge()->sortable(),
                IconColumn::make('en_sitio')->label('En sitio')->boolean()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('estado_cotizacion')->label('Cotización')->badge()->toggleable(),
                TextColumn::make('estado_facturacion')->label('Facturación')->badge()->toggleable(),
                TextColumn::make('recibido_at')->label('Recibido')->dateTime('d/m/Y H:i')->sortable()
                    ->description(fn (OrdenTrabajo $record) => $record->recibidoPor?->name),
            ])
            ->filters([
                SelectFilter::make('estado')->options(EstadoOrden::class)->multiple(),
                SelectFilter::make('cliente')->relationship('cliente', 'nombre')->searchable()->preload(),
                SelectFilter::make('estado_cotizacion')->label('Cotización')->options(EstadoCotizacion::class),
                SelectFilter::make('estado_facturacion')->label('Facturación')->options(EstadoFacturacion::class),
                Filter::make('recibido')
                    ->schema([DatePicker::make('desde'), DatePicker::make('hasta')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['desde'] ?? null, fn (Builder $q, $desde) => $q->whereDate('recibido_at', '>=', $desde))
                        ->when($data['hasta'] ?? null, fn (Builder $q, $hasta) => $q->whereDate('recibido_at', '<=', $hasta))),
            ])
            ->recordActions([ViewAction::make()]);
    }
}
