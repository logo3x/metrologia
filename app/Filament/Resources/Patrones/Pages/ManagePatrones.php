<?php

namespace App\Filament\Resources\Patrones\Pages;

use App\Filament\Resources\Patrones\PatronResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePatrones extends ManageRecords
{
    protected static string $resource = PatronResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->modalWidth('4xl')];
    }
}
