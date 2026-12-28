<?php

namespace App\Filament\Resources\Instrumentos\Pages;

use App\Filament\Resources\Instrumentos\InstrumentoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListInstrumentos extends ListRecords
{
    protected static string $resource = InstrumentoResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
