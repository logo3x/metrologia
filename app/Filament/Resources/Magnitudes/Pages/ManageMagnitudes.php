<?php

namespace App\Filament\Resources\Magnitudes\Pages;

use App\Filament\Resources\Magnitudes\MagnitudResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageMagnitudes extends ManageRecords
{
    protected static string $resource = MagnitudResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
