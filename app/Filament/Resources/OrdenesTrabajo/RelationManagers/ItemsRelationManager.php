<?php

namespace App\Filament\Resources\OrdenesTrabajo\RelationManagers;

use App\Actions\Ordenes\GuardarRecepcion;
use App\Enums\EstadoOrden;
use App\Enums\ResultadoInspeccion;
use App\Enums\RolSistema;
use App\Filament\Resources\Calibraciones\CalibracionResource;
use App\Filament\Resources\Certificados\CertificadoResource;
use App\Models\Calibracion;
use App\Models\ItemOrden;
use App\Models\OrdenTrabajo;
use App\Models\User;
use App\Services\Calibraciones\Calibraciones;
use App\Services\Ordenes\FlujoDeEstados;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/** Instrumentos de la OT, cada uno con su estado (RF-06). */
class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Instrumentos';

    public function isReadOnly(): bool
    {
        return false;
    }

    private function puedeCambiarEstado(): bool
    {
        return (bool) auth()->user()?->can('cambiarEstado', $this->getOwnerRecord());
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['instrumento.magnitud', 'metrologo', 'calibracion.certificado']))
            ->columns([
                TextColumn::make('instrumento.descripcion')
                    ->label('Instrumento')
                    ->weight('medium')
                    ->description(fn (ItemOrden $record) => trim($record->instrumento->marca.' '.$record->instrumento->modelo) ?: null),
                TextColumn::make('instrumento.numero_serie')->label('Serie')->placeholder('—'),
                TextColumn::make('instrumento.tag')->label('TAG')->placeholder('—')->toggleable(),
                TextColumn::make('instrumento.magnitud.nombre')->label('Magnitud')->badge()->color('gray'),
                TextColumn::make('metrologo.name')->label('Metrólogo')->placeholder('Sin asignar'),
                TextColumn::make('novedades')
                    ->label('Recepción')
                    ->state(fn (ItemOrden $record) => count($record->novedades()) === 0 ? 'Sin novedad' : count($record->novedades()).' con novedad')
                    ->badge()
                    ->color(fn (ItemOrden $record) => count($record->novedades()) === 0 ? 'success' : 'danger'),
                TextColumn::make('estado')->badge(),
            ])
            ->recordActions([
                $this->verRecepcionAction(),
                Action::make('calibracion')
                    ->label(fn (ItemOrden $record) => $record->calibracion ? 'Calibración' : 'Calibrar')
                    ->icon(Heroicon::OutlinedWrenchScrewdriver)
                    ->color(fn (ItemOrden $record) => $record->calibracion ? 'gray' : 'primary')
                    ->visible(fn (ItemOrden $record) => $record->calibracion
                        ? auth()->user()->can('view', $record->calibracion)
                        : auth()->user()->can('create', Calibracion::class)
                            && ! $this->getOwnerRecord()->estaAnulada()
                            && $record->estado->paso() <= EstadoOrden::EnCalibracion->paso())
                    ->requiresConfirmation(fn (ItemOrden $record) => $record->calibracion === null)
                    ->modalHeading('Iniciar calibración')
                    ->modalDescription('Queda a su nombre y el instrumento pasa a «En calibración».')
                    ->action(function (ItemOrden $record) {
                        $calibracion = $record->calibracion ?? app(Calibraciones::class)->iniciar($record, auth()->user());

                        return redirect(CalibracionResource::getUrl(
                            auth()->user()->can('update', $calibracion) ? 'edit' : 'view',
                            ['record' => $calibracion],
                        ));
                    }),
                Action::make('certificado')
                    ->label(fn (ItemOrden $record) => $record->calibracion?->certificado?->numero ?? 'Certificado')
                    ->icon(Heroicon::OutlinedDocumentCheck)
                    ->color('success')
                    ->visible(fn (ItemOrden $record) => $record->calibracion?->certificado !== null && CertificadoResource::canViewAny())
                    ->url(fn (ItemOrden $record) => $record->calibracion?->certificado
                        ? CertificadoResource::getUrl('view', ['record' => $record->calibracion->certificado])
                        : null),
                Action::make('cambiarEstado')
                    ->label('Cambiar estado')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (ItemOrden $record) => $this->puedeCambiarEstado()
                        && app(FlujoDeEstados::class)->destinosPosibles($record->estado) !== [])
                    ->schema(fn (ItemOrden $record) => $this->formularioDeEstado(
                        collect(app(FlujoDeEstados::class)->destinosPosibles($record->estado))
                            ->mapWithKeys(fn (EstadoOrden $e) => [$e->value => $e->getLabel()])->all(),
                    ))
                    ->action(fn (array $data, ItemOrden $record) => $this->cambiar(new Collection([$record]), $data)),
                Action::make('asignar')
                    ->label('Metrólogo')
                    ->icon(Heroicon::OutlinedUserCircle)
                    ->color('gray')
                    ->visible(fn () => $this->puedeCambiarEstado())
                    ->fillForm(fn (ItemOrden $record) => ['metrologo_id' => $record->metrologo_id])
                    ->schema([
                        Select::make('metrologo_id')
                            ->label('Metrólogo')
                            ->options(fn () => User::query()->where('activo', true)
                                ->role([RolSistema::Metrologo->value, RolSistema::DirectorTecnico->value])
                                ->orderBy('name')->pluck('name', 'id'))
                            ->placeholder('Sin asignar'),
                    ])
                    ->action(function (array $data, ItemOrden $record): void {
                        $record->update(['metrologo_id' => $data['metrologo_id'] ?: null]);
                        Notification::make()->title('Metrólogo asignado')->success()->send();
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('cambiarEstadoVarios')
                    ->label('Cambiar estado')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn () => $this->puedeCambiarEstado())
                    ->schema($this->formularioDeEstado(collect([EstadoOrden::Recibido, EstadoOrden::EnEvaluacion, EstadoOrden::EnCalibracion, EstadoOrden::Entregado])
                        ->mapWithKeys(fn (EstadoOrden $e) => [$e->value => $e->getLabel()])->all()))
                    ->action(fn (array $data, Collection $records) => $this->cambiar($records, $data))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    /**
     * @param  array<string, string>  $opciones
     * @return array<int, mixed>
     */
    private function formularioDeEstado(array $opciones): array
    {
        return [
            Select::make('estado')->label('Nuevo estado')->options($opciones)->required(),
            Textarea::make('comentario')
                ->rows(2)
                ->maxLength(1000)
                ->helperText('Obligatorio si devuelve el instrumento a un paso anterior.'),
            Toggle::make('publico')
                ->label('El cliente puede ver el comentario')
                ->default(true),
        ];
    }

    /** @param  Collection<int, ItemOrden>  $items */
    private function cambiar(Collection $items, array $data): void
    {
        /** @var OrdenTrabajo $orden */
        $orden = $this->getOwnerRecord();
        $items = $items->filter(fn (ItemOrden $item) => $item->orden_trabajo_id === $orden->getKey())->values();

        app(FlujoDeEstados::class)->cambiar(
            $items,
            EstadoOrden::from($data['estado']),
            auth()->user(),
            $data['comentario'] ?? null,
            (bool) ($data['publico'] ?? true),
        );

        Notification::make()->title('Estado actualizado')->success()->send();
    }

    private function verRecepcionAction(): Action
    {
        return Action::make('verRecepcion')
            ->label('Recepción')
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->modalHeading(fn (ItemOrden $record) => $record->instrumento->nombreCompleto())
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Cerrar')
            ->schema([
                RepeatableEntry::make('checklist')
                    ->label('Inspección visual')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('punto')->hiddenLabel(),
                        TextEntry::make('resultado')->hiddenLabel()->badge()
                            ->formatStateUsing(fn (string $state) => ResultadoInspeccion::from($state)->getLabel())
                            ->color(fn (string $state) => ResultadoInspeccion::from($state)->getColor()),
                        TextEntry::make('nota')->hiddenLabel()->placeholder(''),
                    ]),
                TextEntry::make('accesorios')->placeholder('Ninguno'),
                TextEntry::make('observaciones_recepcion')->label('Novedades')->placeholder('Sin novedades'),
                ImageEntry::make('fotos')
                    ->disk(GuardarRecepcion::DISCO)
                    ->visibility('private')
                    ->imageHeight(140)
                    ->placeholder('Sin fotos'),
            ]);
    }
}
