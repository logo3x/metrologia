<?php

namespace App\Filament\Resources\Calibraciones\Pages;

use App\Enums\EstadoCalibracion;
use App\Enums\EstadoOrden;
use App\Filament\Resources\Calibraciones\CalibracionResource;
use App\Models\ItemOrden;
use App\Services\Calibraciones\Calibraciones;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListCalibraciones extends ListRecords
{
    protected static string $resource = CalibracionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('iniciar')
                ->label('Iniciar calibración')
                ->icon(Heroicon::OutlinedPlay)
                ->visible(fn () => CalibracionResource::canCreate())
                ->schema([
                    Select::make('item')
                        ->label('Instrumento por calibrar')
                        ->options(fn () => ItemOrden::query()
                            ->whereDoesntHave('calibracion')
                            ->whereIn('estado', [EstadoOrden::Recibido->value, EstadoOrden::EnEvaluacion->value, EstadoOrden::EnCalibracion->value])
                            ->whereHas('orden', fn (Builder $q) => $q->where('estado', '!=', EstadoOrden::Anulada->value))
                            ->with(['instrumento', 'orden'])
                            ->get()
                            ->mapWithKeys(fn (ItemOrden $i) => [$i->id => "{$i->orden->codigo} · {$i->instrumento->nombreCompleto()}"]))
                        ->searchable()
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $calibracion = app(Calibraciones::class)->iniciar(ItemOrden::findOrFail($data['item']), auth()->user());

                    $this->redirect(CalibracionResource::getUrl('edit', ['record' => $calibracion]));
                }),
        ];
    }

    public function getTabs(): array
    {
        return [
            'mias' => Tab::make('Mis calibraciones')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('metrologo_id', auth()->id())->where('estado', '!=', EstadoCalibracion::Aprobada->value)),
            'revision' => Tab::make('Por revisar')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('estado', EstadoCalibracion::EnRevision->value)),
            'curso' => Tab::make('En curso')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('estado', [EstadoCalibracion::Borrador->value, EstadoCalibracion::Devuelta->value])),
            'aprobadas' => Tab::make('Aprobadas')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('estado', EstadoCalibracion::Aprobada->value)),
            'todas' => Tab::make('Todas'),
        ];
    }
}
