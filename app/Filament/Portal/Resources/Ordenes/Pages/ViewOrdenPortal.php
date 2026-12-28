<?php

namespace App\Filament\Portal\Resources\Ordenes\Pages;

use App\Filament\Portal\Resources\Ordenes\OrdenPortalResource;
use Filament\Resources\Pages\ViewRecord;

class ViewOrdenPortal extends ViewRecord
{
    protected static string $resource = OrdenPortalResource::class;

    public function getTitle(): string
    {
        return 'Orden '.$this->getRecord()->codigo;
    }
}
