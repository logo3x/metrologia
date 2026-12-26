<?php

namespace App\Filament\Resources\Campos\Pages;

use App\Filament\Resources\Campos\CampoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCampos extends ManageRecords
{
    protected static string $resource = CampoResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
