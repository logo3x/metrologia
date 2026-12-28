<?php

namespace App\Filament\Portal\Resources\Flota\Pages;

use App\Filament\Portal\Resources\Flota\FlotaResource;
use Filament\Resources\Pages\ViewRecord;

class ViewEquipo extends ViewRecord
{
    protected static string $resource = FlotaResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->descripcion;
    }

    public function getSubheading(): ?string
    {
        return $this->getRecord()->nombreCompleto();
    }
}
