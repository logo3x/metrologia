<?php

namespace App\Filament\Resources\Contratos\RelationManagers;

use App\Filament\Resources\Campos\Schemas\CampoForm;
use App\Filament\Resources\Campos\Tables\CamposTable;
use Filament\Actions\CreateAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class CamposRelationManager extends RelationManager
{
    protected static string $relationship = 'campos';

    protected static ?string $title = 'Campos';

    protected static ?string $modelLabel = 'campo';

    public function form(Schema $schema): Schema
    {
        return CampoForm::configure($schema, contratoId: fn () => $this->getOwnerRecord()->getKey(), conContrato: false);
    }

    public function table(Table $table): Table
    {
        return CamposTable::configure($table, conContrato: false)
            ->headerActions([CreateAction::make()]);
    }
}
