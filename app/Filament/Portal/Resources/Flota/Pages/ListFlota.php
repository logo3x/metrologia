<?php

namespace App\Filament\Portal\Resources\Flota\Pages;

use App\Filament\Portal\Resources\Flota\FlotaResource;
use Filament\Resources\Pages\ListRecords;

class ListFlota extends ListRecords
{
    protected static string $resource = FlotaResource::class;

    public function getSubheading(): ?string
    {
        return 'Seleccione equipos para descargar sus certificados en un ZIP.';
    }
}
