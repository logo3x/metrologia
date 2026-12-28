<?php

namespace App\Filament\Resources\EnlacesCortos;

use App\Enums\GrupoMenu;
use App\Filament\Resources\EnlacesCortos\Pages\ManageEnlacesCortos;
use App\Filament\Resources\RecursoBase;
use App\Models\EnlaceCorto;
use App\Services\Certificados\CodigoQr;
use App\Services\EnlacesCortos\EnlacesCortos;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Enlaces cortos propios (/e/{código}) con su QR y contador de visitas. Los
 * del sistema (p. ej. el seguimiento de una OT) también se listan aquí.
 */
class EnlaceCortoResource extends RecursoBase
{
    protected static ?string $model = EnlaceCorto::class;

    protected static ?string $modelLabel = 'enlace corto';

    protected static ?string $pluralModelLabel = 'enlaces cortos';

    protected static ?string $slug = 'enlaces-cortos';

    protected static string|UnitEnum|null $navigationGroup = GrupoMenu::Administracion;

    protected static ?int $navigationSort = 7;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static ?string $recordTitleAttribute = 'codigo';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('titulo')->label('Para qué es')->placeholder('Afiche de recepción, folleto de servicios...')->maxLength(150),
            TextInput::make('destino')
                ->label('Dirección de destino')
                ->placeholder('https://...')
                ->required()
                ->url()
                ->regex('#^https?://#i')
                ->maxLength(2000),
            TextInput::make('codigo')
                ->label('Código propio (opcional)')
                ->helperText(fn () => 'Quedaría '.EnlacesCortos::base().'/e/CODIGO. Vacío: se genera uno de 6 caracteres sin letras que se confundan.')
                ->regex(EnlacesCortos::FORMATO_CODIGO_PROPIO.'i')
                ->validationMessages(['regex' => 'De 3 a 30 letras, números o guiones, sin espacios ni tildes.'])
                ->dehydrateStateUsing(fn (?string $state) => filled($state) ? mb_strtoupper(trim($state)) : null)
                ->unique(ignoreRecord: true)
                ->maxLength(30)
                ->visibleOn('create'),
            DateTimePicker::make('vence_at')->label('Vence')->helperText('Vacío: no vence.')->seconds(false),
            Toggle::make('activo')->default(true)->helperText('Inactivo, el enlace muestra «no disponible».')->visibleOn('edit'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('codigo')
                    ->label('Enlace')
                    ->fontFamily('mono')
                    ->weight('medium')
                    ->searchable()
                    ->formatStateUsing(fn (EnlaceCorto $record) => EnlacesCortos::impreso($record))
                    ->copyable()
                    ->copyableState(fn (EnlaceCorto $record) => EnlacesCortos::url($record))
                    ->copyMessage('Enlace copiado'),
                TextColumn::make('titulo')
                    ->label('Destino')
                    ->searchable(['titulo', 'destino'])
                    ->state(fn (EnlaceCorto $record) => $record->titulo ?? $record->destino)
                    ->description(fn (EnlaceCorto $record) => $record->titulo ? str($record->destino)->limit(70)->toString() : null)
                    ->wrap(),
                TextColumn::make('enlazable_type')->label('Origen')->badge()
                    ->state(fn (EnlaceCorto $record) => $record->enlazable_type ? 'Sistema' : 'Manual')
                    ->color(fn (string $state) => $state === 'Sistema' ? 'gray' : 'primary'),
                TextColumn::make('visitas')->numeric()->sortable()->alignCenter(),
                TextColumn::make('ultima_visita_at')->label('Última visita')->since()->sortable()->placeholder('Nunca'),
                TextColumn::make('vence_at')->label('Vence')->dateTime('d/m/Y H:i')->sortable()->placeholder('No vence')
                    ->color(fn (EnlaceCorto $record) => $record->estaVencido() ? 'danger' : null),
                IconColumn::make('activo')->boolean()->sortable(),
            ])
            ->filters([TernaryFilter::make('activo')])
            ->recordActions([
                Action::make('qr')
                    ->label('QR')
                    ->icon(Heroicon::OutlinedQrCode)
                    ->color('gray')
                    ->action(fn (EnlaceCorto $record) => self::descargarQr($record)),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    /** PNG del QR del enlace, para afiches e impresos. */
    public static function descargarQr(EnlaceCorto $enlace): StreamedResponse
    {
        $png = base64_decode(substr(CodigoQr::png(EnlacesCortos::url($enlace), 12), strlen('data:image/png;base64,')));

        return response()->streamDownload(fn () => print ($png), "qr-{$enlace->codigo}.png", ['Content-Type' => 'image/png']);
    }

    public static function getPages(): array
    {
        return ['index' => ManageEnlacesCortos::route('/')];
    }
}
