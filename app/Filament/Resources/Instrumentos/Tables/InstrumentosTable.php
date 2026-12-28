<?php

namespace App\Filament\Resources\Instrumentos\Tables;

use App\Enums\VigenciaCalibracion;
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
                    ->options([
                        'por_vencer' => 'Vence en 30 días',
                        'vencida' => 'Vencida',
                        'vigente' => 'Vigente',
                        'sin_certificado' => 'Sin certificado',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $ultimo = fn (Builder $q) => $q->emitidos()->ultimoDelEquipo();

                        return match ($data['value'] ?? null) {
                            'por_vencer' => $query->whereHas('certificados', fn (Builder $q) => $ultimo($q)
                                ->whereDate('vigente_hasta', '>=', today())
                                ->whereDate('vigente_hasta', '<=', today()->addDays(VigenciaCalibracion::DIAS_POR_VENCER))),
                            'vencida' => $query->whereHas('certificados', fn (Builder $q) => $ultimo($q)->whereDate('vigente_hasta', '<', today())),
                            'vigente' => $query->whereHas('certificados', fn (Builder $q) => $ultimo($q)->where(fn (Builder $v) => $v
                                ->whereNull('vigente_hasta')
                                ->orWhereDate('vigente_hasta', '>', today()->addDays(VigenciaCalibracion::DIAS_POR_VENCER)))),
                            'sin_certificado' => $query->whereDoesntHave('certificados', fn (Builder $q) => $q->emitidos()),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->hidden(fn (Instrumento $record) => $record->estaEnUso()),
            ]);
    }
}
