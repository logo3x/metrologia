<?php

namespace App\Filament\Resources\Calibraciones\Schemas;

use App\Enums\ResultadoCalibracion;
use App\Models\Calibracion;
use App\Models\Patron;
use App\Services\Calibraciones\Calibraciones;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Registro de la calibración (RF-08). Los cálculos que se ven al escribir
 * son de guía: el servidor los recalcula al guardar.
 */
class CalibracionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Condiciones')
                    ->columns(4)
                    ->schema([
                        DatePicker::make('fecha_calibracion')->label('Fecha de calibración')->required()->maxDate(today()),
                        TextInput::make('temperatura_ambiente')->label('Temperatura (°C)')->numeric()->step(0.01)->minValue(-20)->maxValue(80),
                        TextInput::make('humedad_relativa')->label('Humedad relativa (%)')->numeric()->step(0.01)->minValue(0)->maxValue(100),
                        TextInput::make('unidad')->label('Unidad de medida')->maxLength(30),
                        TextInput::make('procedimiento')->label('Procedimiento')->placeholder('PR-MET-001')->maxLength(150)->columnSpan(2),
                        DatePicker::make('proxima_calibracion')
                            ->label('Próxima calibración (sugerida)')
                            ->after('fecha_calibracion')
                            ->validationMessages(['after' => 'Debe ser posterior a la fecha de calibración.'])
                            ->helperText(fn (Calibracion $record) => $record->item->instrumento->intervalo_calibracion_meses
                                ? "Intervalo del equipo: {$record->item->instrumento->intervalo_calibracion_meses} meses. Opcional; sin fecha no hay avisos de vencimiento."
                                : 'Opcional. Con fecha, el cliente recibe avisos 30 y 15 días antes.')
                            ->columnSpan(2),
                        Select::make('patrones')
                            ->label('Patrones usados')
                            ->multiple()
                            ->required()
                            ->options(fn (Calibracion $record) => Patron::query()
                                ->where('activo', true)
                                ->orderByRaw('magnitud_id = ? desc', [$record->item->instrumento->magnitud_id])
                                ->orderBy('codigo')
                                ->get()
                                ->mapWithKeys(fn (Patron $p) => [$p->id => "{$p->codigo} · {$p->nombre} (vence {$p->fecha_vencimiento->format('d/m/Y')}, {$p->estado()->getLabel()})"]))
                            ->helperText('Un patrón vencido o en mantenimiento en la fecha de calibración no se acepta.')
                            ->columnSpan(2),
                    ]),
                Section::make('Puntos de medición')
                    ->description('Por cada punto: valor del patrón (referencia) y de 1 a 5 lecturas del instrumento. Error = promedio − referencia; repetibilidad = desviación estándar de las lecturas.')
                    ->schema([
                        Repeater::make('puntos')
                            ->hiddenLabel()
                            ->addActionLabel('Agregar punto')
                            ->defaultItems(0)
                            ->reorderable()
                            ->columns(6)
                            ->itemLabel(fn (array $state) => filled($state['referencia'] ?? null) ? 'Punto '.$state['referencia'] : null)
                            ->schema([
                                TextInput::make('referencia')->label('Referencia')->numeric()->required()->live(onBlur: true),
                                Repeater::make('lecturas')
                                    ->label('Lecturas')
                                    ->simple(TextInput::make('valor')->numeric()->required()->live(onBlur: true))
                                    ->minItems(1)
                                    ->maxItems(Calibraciones::MAXIMO_LECTURAS)
                                    ->defaultItems(1)
                                    ->addActionLabel('Lectura')
                                    ->columnSpan(2),
                                TextInput::make('incertidumbre')->label('U expandida')->numeric(),
                                TextInput::make('k')->label('k')->numeric()->default(2),
                                TextEntry::make('calculo')
                                    ->label('Cálculo')
                                    ->state(fn (Get $get) => self::vistaPrevia($get('referencia'), $get('lecturas'))),
                            ]),
                    ]),
                Section::make('Resultado')
                    ->columns(2)
                    ->schema([
                        ToggleButtons::make('resultado')
                            ->label('Declaración de conformidad')
                            ->options(ResultadoCalibracion::class)
                            ->inline()
                            ->columnSpanFull(),
                        FileUpload::make('hoja_calculo')
                            ->label('Hoja de cálculo (Excel o PDF)')
                            ->acceptedFileTypes([
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                'application/vnd.ms-excel',
                                'application/pdf',
                                'text/csv',
                            ])
                            ->maxSize(20480)
                            ->disk('local')
                            ->directory('calibraciones')
                            ->visibility('private')
                            ->downloadable(),
                        Textarea::make('observaciones')->rows(3),
                    ]),
            ]);
    }

    /** «Prom. 10,02 · error +0,02 · s 0,01», o qué falta. */
    private static function vistaPrevia(mixed $referencia, mixed $lecturas): string
    {
        try {
            $punto = Calibraciones::calcularPuntos([['referencia' => $referencia, 'lecturas' => $lecturas ?? []]])[0];
        } catch (ValidationException) {
            return 'Falta referencia o lectura';
        }

        $formato = fn (?float $n) => $n === null ? '—' : rtrim(rtrim(number_format($n, 6, ',', '.'), '0'), ',');

        return 'Prom. '.$formato($punto['promedio'])
            .' · error '.($punto['error'] > 0 ? '+' : '').$formato($punto['error'])
            .' · s '.$formato($punto['desviacion']);
    }
}
