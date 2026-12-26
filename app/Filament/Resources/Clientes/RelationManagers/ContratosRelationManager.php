<?php

namespace App\Filament\Resources\Clientes\RelationManagers;

use App\Filament\Resources\Contratos\ContratoResource;
use App\Filament\Resources\Contratos\Schemas\ContratoForm;
use App\Filament\Resources\Contratos\Tables\ContratosTable;
use Filament\Actions\CreateAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class ContratosRelationManager extends RelationManager
{
    protected static string $relationship = 'contratos';

    protected static ?string $title = 'Contratos';

    protected static ?string $modelLabel = 'contrato';

    public function form(Schema $schema): Schema
    {
        return ContratoForm::configure($schema, conCliente: false);
    }

    public function table(Table $table): Table
    {
        return ContratosTable::configure($table, conCliente: false)
            ->headerActions([CreateAction::make()])
            ->recordUrl(fn ($record) => ContratoResource::getUrl('edit', ['record' => $record]));
    }
}
