<?php

namespace App\Filament\Resources\Certificados\Pages;

use App\Enums\EstadoCertificado;
use App\Enums\VigenciaCalibracion;
use App\Filament\Resources\Certificados\CertificadoResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListCertificados extends ListRecords
{
    protected static string $resource = CertificadoResource::class;

    public function getTabs(): array
    {
        return [
            'emitidos' => Tab::make('Emitidos')
                ->modifyQueryUsing(fn (Builder $query) => $query->emitidos()),
            'por_vencer' => Tab::make('Por vencer o vencidos')
                ->modifyQueryUsing(fn (Builder $query) => $query->porVencer(VigenciaCalibracion::DIAS_POR_VENCER)->reorder('vigente_hasta')),
            'anulados' => Tab::make('Anulados')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('estado', EstadoCertificado::Anulado->value)),
            'todos' => Tab::make('Todos'),
        ];
    }
}
