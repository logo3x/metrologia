<?php

namespace App\Filament\Resources\PuntosInspeccion\Pages;

use App\Filament\Resources\PuntosInspeccion\PuntoInspeccionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePuntosInspeccion extends ManageRecords
{
    protected static string $resource = PuntoInspeccionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
