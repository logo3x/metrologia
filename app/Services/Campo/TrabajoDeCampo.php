<?php

namespace App\Services\Campo;

use App\Enums\EstadoCalibracion;
use App\Enums\EstadoOrden;
use App\Enums\Permiso;
use App\Enums\TipoHojaCalculo;
use App\Models\Calibracion;
use App\Models\ItemOrden;
use App\Models\Patron;
use App\Models\SincronizacionCampo;
use App\Models\User;
use App\Services\Calibraciones\Calibraciones;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Modo campo sin conexión (RF-15). El metrólogo descarga su trabajo al
 * navegador (IndexedDB), captura las mediciones en planta sin internet y
 * sincroniza al volver la señal.
 *
 * - Trabajo: sus calibraciones en curso o devueltas, y los instrumentos
 *   asignados a él (o de órdenes en sitio sin asignar) que aún no se calibran.
 * - Cada captura lleva un UUID: reenviarla no la aplica dos veces.
 * - Lleva también la versión de la calibración que se descargó. Si en el
 *   servidor cambió después, se rechaza como conflicto, salvo que el
 *   metrólogo decida sobrescribir.
 * - Se aplica con las mismas reglas del panel (Calibraciones::guardar):
 *   patrones usables, solo su metrólogo, hoja de cálculo recalculada aquí.
 *   Enviar a revisión se hace después, en el panel.
 */
class TrabajoDeCampo
{
    public const APLICADA = 'aplicada';

    public const YA_APLICADA = 'ya_aplicada';

    public const RECHAZADA = 'rechazada';

    public const CONFLICTO = 'conflicto';

    public const MAXIMO_ITEMS = 100;

    public function __construct(private readonly Calibraciones $calibraciones) {}

    /**
     * Lo que se descarga al dispositivo.
     *
     * @return array{usuario: array{id: int, nombre: string}, generado_at: string, items: list<array<string, mixed>>, patrones: list<array<string, mixed>>}
     */
    public function paraDescargar(User $metrologo): array
    {
        $items = ItemOrden::query()
            ->with(['orden.cliente', 'instrumento.magnitud', 'calibracion.patrones'])
            ->whereHas('orden', fn ($q) => $q->where('estado', '!=', EstadoOrden::Anulada->value))
            ->where(fn ($q) => $q
                // Sus calibraciones abiertas.
                ->whereHas('calibracion', fn ($c) => $c
                    ->where('metrologo_id', $metrologo->getKey())
                    ->whereIn('estado', [EstadoCalibracion::Borrador->value, EstadoCalibracion::Devuelta->value]))
                // O por calibrar: asignados a él, o de órdenes en sitio sin asignar.
                ->orWhere(fn ($s) => $s
                    ->whereDoesntHave('calibracion')
                    ->whereIn('estado', [EstadoOrden::Recibido->value, EstadoOrden::EnEvaluacion->value, EstadoOrden::EnCalibracion->value])
                    ->where(fn ($a) => $a
                        ->where('metrologo_id', $metrologo->getKey())
                        ->orWhere(fn ($e) => $e->whereNull('metrologo_id')->whereHas('orden', fn ($o) => $o->where('en_sitio', true))))))
            ->orderBy('id')
            ->limit(self::MAXIMO_ITEMS)
            ->get();

        $patrones = Patron::query()->where('activo', true)->with('magnitud')->orderBy('codigo')->get();

        return [
            'usuario' => ['id' => $metrologo->getKey(), 'nombre' => $metrologo->name],
            'generado_at' => now()->toIso8601String(),
            'items' => $items->map(fn (ItemOrden $item) => $this->item($item))->values()->all(),
            'patrones' => $patrones->map(fn (Patron $p) => [
                'id' => $p->getKey(),
                'codigo' => $p->codigo,
                'nombre' => $p->nombre,
                'magnitud_id' => $p->magnitud_id,
                'vence' => $p->fecha_vencimiento->toDateString(),
                'estado' => $p->estado()->getLabel(),
                'usable' => $p->estado()->usable(),
                'incertidumbre' => $p->incertidumbre,
            ])->values()->all(),
        ];
    }

    /**
     * Aplica una captura. Nunca lanza: devuelve el resultado para mostrarlo.
     *
     * @param  array{uuid?: mixed, item_id?: mixed, version?: mixed, capturado_at?: mixed, sobrescribir?: mixed, datos?: mixed}  $captura
     * @return array{uuid: string, estado: string, mensaje: string, calibracion_id?: int, version?: ?int}
     */
    public function aplicar(User $metrologo, array $captura): array
    {
        $uuid = (string) ($captura['uuid'] ?? '');
        $resultado = fn (string $estado, string $mensaje, ?Calibracion $calibracion = null) => array_filter([
            'uuid' => $uuid,
            'estado' => $estado,
            'mensaje' => $mensaje,
            'calibracion_id' => $calibracion?->getKey(),
            'version' => $calibracion?->updated_at?->getTimestamp(),
        ], fn ($valor) => $valor !== null);

        if (! preg_match('/^[0-9a-f-]{36}$/i', $uuid) || ! is_array($captura['datos'] ?? null)) {
            return $resultado(self::RECHAZADA, 'La captura llegó incompleta.');
        }

        if (! $metrologo->can(Permiso::RegistrarCalibraciones->value)) {
            return $resultado(self::RECHAZADA, 'Su cuenta no puede registrar calibraciones.');
        }

        if (! ItemOrden::query()->whereKey((int) ($captura['item_id'] ?? 0))->exists()) {
            return $resultado(self::RECHAZADA, 'El instrumento ya no existe en el sistema.');
        }

        $version = is_numeric($captura['version'] ?? null) ? (int) $captura['version'] : null;
        $sobrescribir = filter_var($captura['sobrescribir'] ?? false, FILTER_VALIDATE_BOOLEAN);

        try {
            // El instrumento queda bloqueado mientras se aplica: dos envíos de la
            // misma captura (o de dos dispositivos) se atienden uno tras otro, y
            // el segundo ve lo que dejó el primero. Ante un bloqueo mutuo de la
            // base, se reintenta.
            [$estado, $calibracion] = DB::transaction(function () use ($captura, $uuid, $metrologo, $version, $sobrescribir): array {
                $item = ItemOrden::query()->lockForUpdate()->findOrFail((int) $captura['item_id']);
                $aplicada = SincronizacionCampo::query()->where('uuid', $uuid)->first();

                if ($aplicada !== null) {
                    return [self::YA_APLICADA, $aplicada->calibracion];
                }

                $calibracion = $item->calibracion()->first();

                if ($calibracion !== null && ! $sobrescribir && $calibracion->updated_at?->getTimestamp() !== $version) {
                    return [self::CONFLICTO, $calibracion];
                }

                $calibracion ??= $this->calibraciones->iniciar($item, $metrologo);
                $calibracion = $this->calibraciones->guardar($calibracion, $metrologo, [
                    ...$this->datos($captura['datos']),
                    // La hoja adjunta no viaja al dispositivo: se conserva.
                    'hoja_calculo' => $calibracion->hoja_calculo,
                ]);
                $calibracion->forceFill(['sincronizada_campo' => true])->save();

                SincronizacionCampo::query()->create([
                    'uuid' => $uuid,
                    'user_id' => $metrologo->getKey(),
                    'item_orden_id' => $item->getKey(),
                    'calibracion_id' => $calibracion->getKey(),
                    'capturado_at' => $this->fecha($captura['capturado_at'] ?? null),
                ]);

                return [self::APLICADA, $calibracion];
            }, attempts: 3);
        } catch (ValidationException $e) {
            return $resultado(self::RECHAZADA, collect($e->errors())->flatten()->implode(' '), $this->calibracionDe($captura));
        } catch (Throwable $e) {
            report($e);

            return $resultado(self::RECHAZADA, 'No se pudo guardar. Intente de nuevo o regístrela en el panel.', $this->calibracionDe($captura));
        }

        if ($estado === self::YA_APLICADA) {
            return $resultado(self::YA_APLICADA, 'Esta captura ya se había sincronizado.', $calibracion);
        }

        if ($estado === self::CONFLICTO) {
            return $resultado(self::CONFLICTO, 'La calibración cambió en el servidor después de descargarla. Revise y decida si sobrescribe con lo capturado.', $calibracion);
        }

        activity('calibraciones')->causedBy($metrologo)->performedOn($calibracion)->event('sincronizada-campo')
            ->withProperties(['uuid' => $uuid, 'capturado_at' => $captura['capturado_at'] ?? null])
            ->log('Sincronizó una captura del modo campo');

        return $resultado(self::APLICADA, 'Sincronizada.', $calibracion->refresh());
    }

    /** @param  array<string, mixed>  $captura */
    private function calibracionDe(array $captura): ?Calibracion
    {
        return Calibracion::query()->where('item_orden_id', (int) ($captura['item_id'] ?? 0))->first();
    }

    /** @return array<string, mixed> */
    private function item(ItemOrden $item): array
    {
        $instrumento = $item->instrumento;
        $magnitud = $instrumento->magnitud;
        $calibracion = $item->calibracion;
        $tipo = $calibracion?->tipo_hoja ?? $magnitud?->tipo_hoja ?? TipoHojaCalculo::Comparacion;

        return [
            'id' => $item->getKey(),
            'orden' => $item->orden->codigo,
            'en_sitio' => (bool) $item->orden->en_sitio,
            'cliente' => $item->orden->cliente->nombre,
            'instrumento' => [
                'descripcion' => $instrumento->descripcion,
                'detalle' => $instrumento->identificacion(),
                'rango' => $instrumento->rango,
                'resolucion' => $instrumento->resolucion,
            ],
            'magnitud' => [
                'id' => $magnitud?->getKey(),
                'nombre' => $magnitud?->nombre,
                'unidad' => $calibracion?->unidad ?? $magnitud?->unidad,
                'con_descenso' => $tipo->conDescenso(),
                'hoja' => $tipo->getLabel(),
                'lecturas' => (int) ($magnitud?->lecturas_por_punto ?? 3),
            ],
            'calibracion' => $calibracion === null ? null : [
                'id' => $calibracion->getKey(),
                'estado' => $calibracion->estado->getLabel(),
                'motivo_devolucion' => $calibracion->motivo_devolucion,
                'version' => $calibracion->updated_at?->getTimestamp(),
                'datos' => [
                    'fecha_calibracion' => $calibracion->fecha_calibracion?->toDateString(),
                    'temperatura_ambiente' => $calibracion->temperatura_ambiente,
                    'humedad_relativa' => $calibracion->humedad_relativa,
                    'procedimiento' => $calibracion->procedimiento,
                    'unidad' => $calibracion->unidad,
                    'resolucion' => $calibracion->resolucion,
                    'incertidumbre_patron' => $calibracion->incertidumbre_patron,
                    'k_patron' => $calibracion->k_patron,
                    'factor_cobertura' => $calibracion->factor_cobertura,
                    'emp' => $calibracion->emp,
                    'contribuciones' => $calibracion->contribuciones ?? [],
                    'proxima_calibracion' => $calibracion->proxima_calibracion?->toDateString(),
                    'resultado' => $calibracion->resultado?->value,
                    'observaciones' => $calibracion->observaciones,
                    'patrones' => $calibracion->patrones->modelKeys(),
                    'puntos' => collect($calibracion->puntos ?? [])->map(fn (array $p) => [
                        'referencia' => $p['referencia'] ?? null,
                        'lecturas' => $p['lecturas'] ?? [],
                        'lecturas_descenso' => $p['lecturas_descenso'] ?? [],
                        'incertidumbre_patron' => $p['incertidumbre_patron'] ?? null,
                    ])->all(),
                ],
            ],
        ];
    }

    /**
     * Solo los campos que el modo campo puede tocar. El dispositivo devuelve
     * lo que descargó más lo que cambió, así no borra lo que se registró en
     * el panel (p. ej. otras contribuciones).
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function datos(array $datos): array
    {
        $permitidos = [
            'fecha_calibracion', 'temperatura_ambiente', 'humedad_relativa', 'procedimiento', 'unidad',
            'resolucion', 'incertidumbre_patron', 'k_patron', 'factor_cobertura', 'emp', 'contribuciones',
            'proxima_calibracion', 'resultado', 'observaciones', 'patrones', 'puntos',
        ];

        $limpios = array_intersect_key($datos, array_flip($permitidos));
        $limpios['patrones'] = array_values(array_map('intval', (array) ($limpios['patrones'] ?? [])));
        $limpios['puntos'] = array_values((array) ($limpios['puntos'] ?? []));

        return $limpios;
    }

    private function fecha(mixed $valor): ?Carbon
    {
        try {
            return filled($valor) ? Carbon::parse((string) $valor) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
