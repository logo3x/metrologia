<?php

namespace App\Filament\Resources\Instrumentos\Schemas;

use App\Models\Campo;
use App\Models\Cliente;
use App\Models\Contrato;
use App\Models\Instrumento;
use App\Models\Magnitud;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class InstrumentoForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components(self::componentes(
            clienteId: fn (Get $get, mixed $livewire) => $get('cliente_id'),
        ));
    }

    /**
     * Campos del instrumento. Se reutilizan para registrarlo sin salir de la
     * recepción; ahí el cliente ya viene dado por la orden.
     *
     * @param  Closure(Get, mixed): mixed  $clienteId  De dónde sale el cliente (recibe Get y el componente Livewire).
     * @param  bool  $conCliente  false dentro de la recepción.
     * @return array<int, mixed>
     */
    public static function componentes(Closure $clienteId, bool $conCliente = true): array
    {
        return [
            Section::make('Dueño')
                ->columns(3)
                ->schema([
                    Select::make('cliente_id')
                        ->label('Cliente')
                        ->options(fn (mixed $record) => Cliente::query()
                            ->where(fn ($q) => $q->where('activo', true)->when($record instanceof Instrumento, fn ($q) => $q->orWhere('id', $record->cliente_id)))
                            ->orderBy('nombre')->pluck('nombre', 'id'))
                        ->searchable()
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('contrato_id', null))
                        ->visible($conCliente),
                    Select::make('contrato_id')
                        ->label('Contrato')
                        ->options(fn (Get $get, mixed $livewire) => Contrato::query()
                            ->where('cliente_id', $clienteId($get, $livewire) ?? 0)->where('activo', true)
                            ->orderBy('codigo')->get()->mapWithKeys(fn (Contrato $c) => [$c->id => "{$c->codigo} · {$c->nombre}"]))
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('campo_id', null))
                        ->placeholder('Sin contrato'),
                    Select::make('campo_id')
                        ->label('Campo')
                        ->options(fn (Get $get) => Campo::query()
                            ->where('contrato_id', $get('contrato_id') ?? 0)->where('activo', true)
                            ->orderBy('nombre')->pluck('nombre', 'id'))
                        ->searchable()
                        ->disabled(fn (Get $get) => blank($get('contrato_id')))
                        ->placeholder('Sin campo'),
                ]),
            Section::make('Instrumento')
                ->columns(3)
                ->schema([
                    Select::make('magnitud_id')
                        ->label('Magnitud')
                        ->options(fn (mixed $record) => Magnitud::query()
                            ->where(fn ($q) => $q->where('activo', true)->when($record instanceof Instrumento, fn ($q) => $q->orWhere('id', $record->magnitud_id)))
                            ->orderBy('nombre')->pluck('nombre', 'id'))
                        ->required(),
                    TextInput::make('descripcion')
                        ->label('Tipo de instrumento')
                        ->placeholder('Manómetro, termómetro digital...')
                        ->required()
                        ->maxLength(150)
                        ->columnSpan(2),
                    TextInput::make('marca')->maxLength(100),
                    TextInput::make('modelo')->maxLength(100),
                    TextInput::make('numero_serie')
                        ->label('Número de serie')
                        ->maxLength(100)
                        // Único por cliente, comparado ya en mayúsculas y sin
                        // espacios, como lo guarda el modelo.
                        ->rule(fn (mixed $record, Get $get, mixed $livewire) => function (string $attribute, mixed $value, Closure $fail) use ($record, $get, $livewire, $clienteId) {
                            $serie = mb_strtoupper(trim((string) $value));
                            $cliente = $clienteId($get, $livewire);

                            if ($serie !== '' && $cliente && Instrumento::withTrashed()
                                ->where('cliente_id', $cliente)
                                ->where('numero_serie', $serie)
                                ->when($record instanceof Instrumento, fn ($q) => $q->whereKeyNot($record->getKey()))
                                ->exists()) {
                                $fail('Este cliente ya tiene un instrumento con esa serie.');
                            }
                        }),
                    TextInput::make('tag')->label('TAG o código interno del cliente')->maxLength(100),
                    TextInput::make('rango')->label('Rango de medición')->placeholder('0 a 300 psi')->maxLength(100),
                    TextInput::make('resolucion')->label('Resolución')->placeholder('1 psi')->maxLength(50),
                    TextInput::make('intervalo_calibracion_meses')
                        ->label('Intervalo de calibración (meses)')
                        ->numeric()->integer()->minValue(1)->maxValue(120)
                        ->helperText('Solo si el cliente lo pide: con él se sugiere la próxima calibración.'),
                    Toggle::make('activo')->default(true)->inline(false)->visible($conCliente),
                    Textarea::make('observaciones')->rows(2)->columnSpanFull(),
                ]),
        ];
    }
}
