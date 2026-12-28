<?php

namespace App\Filament\Resources\Calibraciones\Schemas;

use App\Enums\ResultadoCalibracion;
use App\Enums\TipoHojaCalculo;
use App\Models\Calibracion;
use App\Models\Patron;
use App\Services\Calibraciones\Calibraciones;
use App\Services\Calibraciones\HojaDeCalculo;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Registro de la calibración (RF-08) con la hoja de cálculo de su magnitud.
 * Los cálculos que se ven al escribir son de guía: el servidor los recalcula
 * al guardar (App\Services\Calibraciones\HojaDeCalculo).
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
                Section::make('Hoja de cálculo')
                    ->description(fn (Calibracion $record) => ($record->tipo_hoja ?? TipoHojaCalculo::Comparacion)->getLabel()
                        .'. Presupuesto de incertidumbre según la GUM: repetibilidad, resolución, patrón'
                        .(($record->tipo_hoja ?? TipoHojaCalculo::Comparacion)->conDescenso() ? ', histéresis' : '')
                        .' y otras contribuciones; U = k · u combinada.')
                    ->columns(5)
                    ->schema([
                        TextInput::make('resolucion')
                            ->label('Resolución del instrumento')
                            ->numeric()
                            ->minValue(0)
                            ->live(onBlur: true)
                            ->helperText(fn (Calibracion $record) => $record->item->instrumento->resolucion ? 'Registrada: '.$record->item->instrumento->resolucion : null),
                        TextInput::make('incertidumbre_patron')
                            ->label('U del patrón')
                            ->numeric()
                            ->minValue(0)
                            ->live(onBlur: true)
                            ->helperText('De su certificado, en la unidad de medida. Se puede cambiar por punto.'),
                        TextInput::make('k_patron')->label('k del patrón')->numeric()->minValue(1)->maxValue(4)->default(2)->live(onBlur: true),
                        TextInput::make('factor_cobertura')->label('k de este certificado')->numeric()->minValue(1)->maxValue(4)->default(2)->live(onBlur: true)
                            ->helperText('2 ≈ 95 %.'),
                        TextInput::make('emp')
                            ->label('Error máximo permitido (EMP)')
                            ->numeric()
                            ->minValue(0)
                            ->live(onBlur: true)
                            ->helperText('Solo si el cliente pidió declaración de conformidad.'),
                        Repeater::make('contribuciones')
                            ->label('Otras contribuciones (u estándar)')
                            ->addActionLabel('Agregar contribución')
                            ->defaultItems(0)
                            ->collapsible()
                            ->columns(3)
                            ->columnSpanFull()
                            ->schema([
                                TextInput::make('descripcion')->label('Fuente')->placeholder('Deriva del patrón, temperatura...')->required()->maxLength(100),
                                TextInput::make('valor')->label('u estándar')->numeric()->minValue(0)->required()->live(onBlur: true),
                                Toggle::make('relativa')->label('En % del valor de referencia')->inline(false)->live(),
                            ]),
                    ]),
                Section::make('Puntos de medición')
                    ->description(fn (Calibracion $record) => ($record->tipo_hoja ?? TipoHojaCalculo::Comparacion)->conDescenso()
                        ? 'Por cada punto: valor del patrón y de 1 a 5 lecturas subiendo y bajando. Lecturas sugeridas por sentido: '.self::lecturasSugeridas($record).'.'
                        : 'Por cada punto: valor del patrón (referencia) y de 1 a 5 lecturas del instrumento. Lecturas sugeridas: '.self::lecturasSugeridas($record).'.')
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
                                    ->label(fn (Calibracion $record) => ($record->tipo_hoja ?? TipoHojaCalculo::Comparacion)->conDescenso() ? 'Subiendo' : 'Lecturas')
                                    ->simple(TextInput::make('valor')->numeric()->required()->live(onBlur: true))
                                    ->minItems(1)
                                    ->maxItems(Calibraciones::MAXIMO_LECTURAS)
                                    ->defaultItems(fn (Calibracion $record) => self::lecturasSugeridas($record))
                                    ->addActionLabel('Lectura')
                                    ->columnSpan(fn (Calibracion $record) => ($record->tipo_hoja ?? TipoHojaCalculo::Comparacion)->conDescenso() ? 1 : 2),
                                Repeater::make('lecturas_descenso')
                                    ->label('Bajando')
                                    ->simple(TextInput::make('valor')->numeric()->required()->live(onBlur: true))
                                    ->minItems(1)
                                    ->maxItems(Calibraciones::MAXIMO_LECTURAS)
                                    ->defaultItems(fn (Calibracion $record) => self::lecturasSugeridas($record))
                                    ->addActionLabel('Lectura')
                                    ->visible(fn (Calibracion $record) => ($record->tipo_hoja ?? TipoHojaCalculo::Comparacion)->conDescenso()),
                                TextInput::make('incertidumbre_patron')->label('U del patrón aquí')->numeric()->minValue(0)->placeholder('La general')->live(onBlur: true),
                                TextEntry::make('calculo')
                                    ->label('Cálculo')
                                    ->columnSpan(2)
                                    ->state(fn (Get $get, Calibracion $record) => self::vistaPrevia($get, $record)),
                            ]),
                    ]),
                Section::make('Resultado')
                    ->columns(2)
                    ->schema([
                        ToggleButtons::make('resultado')
                            ->label('Declaración de conformidad')
                            ->options(ResultadoCalibracion::class)
                            ->inline()
                            ->helperText('Con EMP y puntos la decide la regla de decisión (conforme solo si |error| + U ≤ EMP). Sin EMP, elija «Sin declaración de conformidad».')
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

    private static function lecturasSugeridas(Calibracion $record): int
    {
        return max(1, min(Calibraciones::MAXIMO_LECTURAS, (int) ($record->item->instrumento->magnitud?->lecturas_por_punto ?? 3)));
    }

    /** «Prom. 10,02 · error +0,02 · U ±0,031 (k=2) · Conforme», o qué falta. */
    private static function vistaPrevia(Get $get, Calibracion $record): string
    {
        try {
            $hoja = HojaDeCalculo::desdeDatos([
                'resolucion' => $get('../../resolucion'),
                'incertidumbre_patron' => $get('../../incertidumbre_patron'),
                'k_patron' => $get('../../k_patron'),
                'factor_cobertura' => $get('../../factor_cobertura'),
                'emp' => $get('../../emp'),
                'contribuciones' => $get('../../contribuciones') ?? [],
            ], $record->tipo_hoja ?? TipoHojaCalculo::Comparacion);

            $punto = $hoja->calcular([[
                'referencia' => $get('referencia'),
                'lecturas' => $get('lecturas') ?? [],
                'lecturas_descenso' => $get('lecturas_descenso') ?? [],
                'incertidumbre_patron' => $get('incertidumbre_patron'),
            ]])[0];
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->first() ?? 'Faltan datos';
        }

        $formato = fn (?float $n) => $n === null ? '—' : rtrim(rtrim(number_format($n, 6, ',', '.'), '0'), ',');

        return collect([
            'Prom. '.$formato($punto['promedio']),
            'error '.($punto['error'] > 0 ? '+' : '').($formato($punto['error']) ?: '0'),
            $punto['histeresis'] !== null ? 'histéresis '.$formato($punto['histeresis']) : null,
            $punto['incertidumbre'] !== null ? 'U ±'.$formato($punto['incertidumbre']).' (k='.$formato($punto['k']).')' : 'U: faltan resolución o patrón',
            HojaDeCalculo::etiquetaConformidad($punto['conformidad']),
        ])->filter()->implode(' · ');
    }
}
