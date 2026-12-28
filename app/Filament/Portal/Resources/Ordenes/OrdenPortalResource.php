<?php

namespace App\Filament\Portal\Resources\Ordenes;

use App\Filament\Portal\Resources\Ordenes\Pages\ListOrdenesPortal;
use App\Filament\Portal\Resources\Ordenes\Pages\ViewOrdenPortal;
use App\Filament\Portal\Resources\RecursoDelPortal;
use App\Models\OrdenTrabajo;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Órdenes de trabajo del cliente con el estado de cada equipo (lo mismo que el seguimiento público). */
class OrdenPortalResource extends RecursoDelPortal
{
    protected static ?string $model = OrdenTrabajo::class;

    protected static ?string $modelLabel = 'orden';

    protected static ?string $pluralModelLabel = 'órdenes';

    protected static ?string $slug = 'ordenes';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $recordTitleAttribute = 'codigo';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('recibido_at', 'desc')
            ->columns([
                TextColumn::make('codigo')->label('Orden')->fontFamily('mono')->weight('medium')->searchable()->sortable(),
                TextColumn::make('recibido_at')->label('Recibida')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('items_count')->label('Equipos')->counts('items')->alignCenter(),
                TextColumn::make('estado')->badge(),
                IconColumn::make('en_sitio')->label('En sitio')->boolean()->alignCenter()->toggleable(),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(4)
            ->components([
                Section::make()
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('estado')->badge(),
                        TextEntry::make('recibido_at')->label('Recibida')->dateTime('d/m/Y H:i'),
                        TextEntry::make('contrato.codigo')->label('Contrato')->placeholder('—'),
                        TextEntry::make('campo.nombre')->label('Campo')->placeholder('—'),
                    ]),
                Section::make('Equipos')
                    ->columnSpanFull()
                    ->schema([
                        ViewEntry::make('items')->hiddenLabel()->view('filament.portal.items-orden'),
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrdenesPortal::route('/'),
            'view' => ViewOrdenPortal::route('/{record}'),
        ];
    }
}
