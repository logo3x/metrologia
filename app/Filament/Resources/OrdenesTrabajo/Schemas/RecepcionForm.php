<?php

namespace App\Filament\Resources\OrdenesTrabajo\Schemas;

use App\Actions\Ordenes\GuardarRecepcion;
use App\Enums\ResultadoInspeccion;
use App\Enums\RolSistema;
use App\Filament\Resources\Instrumentos\Schemas\InstrumentoForm;
use App\Models\Campo;
use App\Models\Cliente;
use App\Models\ContactoCliente;
use App\Models\Contrato;
use App\Models\Instrumento;
use App\Models\OrdenTrabajo;
use App\Models\PuntoInspeccion;
use App\Models\User;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

/**
 * Recepción (RF-03): quién entrega, para qué contrato, y por cada
 * instrumento su checklist visual, accesorios, novedades y fotos. El
 * instrumento que no exista se registra aquí mismo.
 */
class RecepcionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Entrega')
                    ->columns(3)
                    ->schema([
                        Select::make('cliente_id')
                            ->label('Cliente')
                            ->options(fn () => Cliente::query()->where('activo', true)->orderBy('nombre')->pluck('nombre', 'id'))
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                $set('contacto_id', null);
                                $set('contrato_id', null);
                                $set('campo_id', null);
                                $set('items', []);
                            })
                            // El cliente no cambia al corregir: el código y los instrumentos ya son suyos.
                            ->disabled(fn (mixed $record) => $record instanceof OrdenTrabajo)
                            ->columnSpan(2),
                        Select::make('contacto_id')
                            ->label('Contacto')
                            ->options(fn (Get $get) => ContactoCliente::query()->where('cliente_id', $get('cliente_id') ?? 0)
                                ->orderBy('nombre')->get()->mapWithKeys(fn (ContactoCliente $c) => [$c->id => $c->email ? "{$c->nombre} ({$c->email})" : $c->nombre]))
                            ->helperText('Recibe el aviso con el código. Sin contacto, se usa el correo del cliente.'),
                        Select::make('contrato_id')
                            ->label('Contrato')
                            ->options(fn (Get $get) => Contrato::query()->where('cliente_id', $get('cliente_id') ?? 0)->where('activo', true)
                                ->orderBy('codigo')->get()->mapWithKeys(fn (Contrato $c) => [$c->id => "{$c->codigo} · {$c->nombre}"]))
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('campo_id', null)),
                        Select::make('campo_id')
                            ->label('Campo')
                            ->options(fn (Get $get) => Campo::query()->where('contrato_id', $get('contrato_id') ?? 0)->where('activo', true)
                                ->orderBy('nombre')->pluck('nombre', 'id'))
                            ->disabled(fn (Get $get) => blank($get('contrato_id'))),
                        Toggle::make('en_sitio')->label('Servicio en sitio (campo)')->inline(false),
                        TextInput::make('entregado_por')->label('Entregó (nombre)')->maxLength(150),
                        TextInput::make('documento_entregado_por')->label('Cédula de quien entregó')->maxLength(20),
                        Textarea::make('observaciones')->rows(2)->columnSpan(1),
                    ]),
                Section::make('Instrumentos')
                    ->description('Cada instrumento con su inspección visual y fotos. Desde el celular, «Fotos» abre la cámara.')
                    ->schema([
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->addActionLabel('Agregar instrumento')
                            ->minItems(1)
                            ->defaultItems(0)
                            ->collapsible()
                            ->reorderable(false)
                            ->itemLabel(fn (array $state) => filled($state['instrumento_id'] ?? null)
                                ? Instrumento::find($state['instrumento_id'])?->nombreCompleto()
                                : 'Instrumento nuevo')
                            ->disabled(fn (Get $get) => blank($get('cliente_id')))
                            ->columns(3)
                            ->schema(self::item()),
                    ]),
            ]);
    }

    /** @return array<int, mixed> */
    private static function item(): array
    {
        return [
            Select::make('instrumento_id')
                ->label('Instrumento')
                ->options(fn (Get $get) => Instrumento::query()
                    ->where('cliente_id', $get('../../cliente_id') ?? 0)
                    ->where('activo', true)
                    ->orderBy('descripcion')
                    ->get()
                    ->mapWithKeys(fn (Instrumento $i) => [$i->id => $i->nombreCompleto()]))
                ->searchable()
                ->required()
                ->distinct()
                ->live()
                ->createOptionForm(InstrumentoForm::componentes(
                    clienteId: fn (Get $get, mixed $livewire) => data_get($livewire, 'data.cliente_id'),
                    conCliente: false,
                ))
                ->createOptionModalHeading('Registrar instrumento')
                ->createOptionUsing(fn (array $data, Get $get) => Instrumento::create([
                    ...$data,
                    'cliente_id' => $get('../../cliente_id'),
                    'activo' => true,
                ])->getKey())
                ->columnSpan(2),
            Select::make('metrologo_id')
                ->label('Metrólogo')
                ->options(fn () => User::query()->where('activo', true)
                    ->role([RolSistema::Metrologo->value, RolSistema::DirectorTecnico->value])
                    ->orderBy('name')->pluck('name', 'id'))
                ->placeholder('Sin asignar'),
            Repeater::make('checklist')
                ->label('Inspección visual')
                ->default(fn () => PuntoInspeccion::nombresActivos()
                    ->map(fn (string $punto) => ['punto' => $punto, 'resultado' => ResultadoInspeccion::Bien->value, 'nota' => null])
                    ->all())
                ->addable(false)
                ->deletable(false)
                ->reorderable(false)
                ->compact()
                ->columns(3)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('punto')->hiddenLabel()->readOnly(),
                    ToggleButtons::make('resultado')
                        ->hiddenLabel()
                        ->options(ResultadoInspeccion::class)
                        ->inline()
                        ->required(),
                    TextInput::make('nota')->hiddenLabel()->placeholder('Nota (opcional)')->maxLength(255),
                ]),
            TextInput::make('accesorios')->placeholder('Estuche, cable USB, manual...')->maxLength(500),
            Textarea::make('observaciones_recepcion')->label('Novedades')->rows(2)->columnSpan(2),
            FileUpload::make('fotos')
                ->label('Fotos')
                ->image()
                ->multiple()
                ->maxFiles(10)
                ->maxSize(10240)
                ->automaticallyResizeImagesToWidth('1600')
                ->disk(GuardarRecepcion::DISCO)
                ->directory(fn () => 'recepcion/'.now()->format('Y/m'))
                ->visibility('private')
                ->panelLayout('grid')
                ->reorderable()
                ->downloadable()
                ->columnSpanFull(),
        ];
    }
}
