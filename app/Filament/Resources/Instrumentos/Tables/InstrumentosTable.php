<?php

namespace App\Filament\Resources\Instrumentos\Tables;

use App\Filament\Resources\Certificados\CertificadoResource;
use App\Models\Instrumento;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InstrumentosTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('descripcion')
                    ->label('Instrumento')
                    ->searchable()
                    ->sortable()
                    ->weight('medium')
                    ->description(fn (Instrumento $record) => trim($record->marca.' '.$record->modelo) ?: null),
                TextColumn::make('numero_serie')->label('Serie')->searchable()->sortable()->copyable(),
                TextColumn::make('tag')->label('TAG')->searchable()->toggleable(),
                TextColumn::make('magnitud.nombre')->label('Magnitud')->sortable()->badge()->color('gray'),
                TextColumn::make('cliente.nombre')->label('Cliente')->searchable()->sortable()->wrap(),
                TextColumn::make('contrato.codigo')->label('Contrato')->toggleable(isToggledHiddenByDefault: true)
                    ->description(fn (Instrumento $record) => $record->campo?->nombre),
                TextColumn::make('rango')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('certificadoVigente.vigente_hasta')
                    ->label('Próxima calibración')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->color(fn (Instrumento $record) => $record->vigenciaCalibracion()->getColor())
                    ->icon(fn (Instrumento $record) => $record->certificadoVigente?->vigente_hasta ? $record->vigenciaCalibracion()->getIcon() : null)
                    ->description(fn (Instrumento $record) => $record->certificadoVigente ? CertificadoResource::textoDias($record->certificadoVigente) : null),
                TextColumn::make('items_orden_count')->label('Ingresos')->counts('itemsOrden')->sortable()->alignCenter(),
                IconColumn::make('activo')->boolean()->sortable(),
            ])
            ->filters([
                SelectFilter::make('cliente')->relationship('cliente', 'nombre')->searchable()->preload(),
                SelectFilter::make('magnitud')->relationship('magnitud', 'nombre')->preload(),
                TernaryFilter::make('activo'),
                SelectFilter::make('calibracion')
                    ->label('Calibración')
                    ->options(Instrumento::FILTRO_VIGENCIA)
                    ->query(fn (Builder $query, array $data): Builder => $query->conVigencia($data['value'] ?? null)),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->hidden(fn (Instrumento $record) => $record->estaEnUso()),
            ]);
    }
}
