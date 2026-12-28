<?php

namespace App\Filament\Resources\Instrumentos\Pages;

use App\Filament\Resources\Instrumentos\InstrumentoResource;
use App\Models\Instrumento;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditInstrumento extends EditRecord
{
    protected static string $resource = InstrumentoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->hidden(fn (Instrumento $record) => $record->estaEnUso()),
        ];
    }
}
