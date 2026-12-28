<?php

namespace App\Services\Calibraciones;

use App\Enums\EstadoCalibracion;
use App\Enums\EstadoOrden;
use App\Enums\Permiso;
use App\Enums\ResultadoCalibracion;
use App\Models\Calibracion;
use App\Models\Certificado;
use App\Models\ItemOrden;
use App\Models\Patron;
use App\Models\User;
use App\Services\Certificados\Certificados;
use App\Services\Ordenes\FlujoDeEstados;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registro y revisión de calibraciones (RF-07, RF-08, RF-09).
 *
 * - Iniciarla pone el instrumento «En calibración».
 * - Solo el metrólogo que la hace la edita, y solo en curso o devuelta.
 * - Un patrón vencido, en mantenimiento o inactivo en la fecha de la
 *   calibración no se puede usar (bloqueo automático, RF-07).
 * - Enviarla a revisión la deja «En revisión»; aprobarla, «Listo para
 *   entrega». Devolverla exige motivo y la regresa a «En calibración».
 * - Quien la hizo nunca la aprueba, aunque tenga el permiso o sea
 *   superadministrador.
 * - Aprobada, ya no cambia y se emite su certificado firmado por quien la
 *   aprobó. La próxima calibración (opcional) es la vigencia del certificado.
 */
class Calibraciones
{
    /** Lecturas por punto: de 1 a 5. */
    public const MAXIMO_LECTURAS = 5;

    public function __construct(
        private readonly FlujoDeEstados $flujo,
        private readonly Certificados $certificados,
    ) {}

    public function iniciar(ItemOrden $item, User $metrologo): Calibracion
    {
        $this->exigirPermiso($metrologo, Permiso::RegistrarCalibraciones);

        if ($item->calibracion()->exists()) {
            throw ValidationException::withMessages(['item' => 'Este instrumento ya tiene su calibración.']);
        }

        if ($item->orden->estaAnulada() || $item->estado->paso() > EstadoOrden::EnCalibracion->paso()) {
            throw ValidationException::withMessages(['item' => 'Este instrumento no está para calibrar.']);
        }

        return DB::transaction(function () use ($item, $metrologo) {
            $calibracion = $item->calibracion()->create([
                'metrologo_id' => $metrologo->getKey(),
                'estado' => EstadoCalibracion::Borrador,
                'unidad' => $item->instrumento->magnitud?->unidad,
                'fecha_calibracion' => now()->toDateString(),
                'proxima_calibracion' => self::proximaSugerida($item, today())?->toDateString(),
            ]);

            $item->update(['metrologo_id' => $metrologo->getKey()]);
            $this->flujo->porCalibracion($item, EstadoOrden::EnCalibracion, $metrologo);

            return $calibracion;
        });
    }

    /**
     * @param  array{proxima_calibracion?: mixed, procedimiento?: ?string, temperatura_ambiente?: mixed, humedad_relativa?: mixed, unidad?: ?string, fecha_calibracion?: mixed, puntos?: array<int, array<string, mixed>>, resultado?: mixed, hoja_calculo?: ?string, observaciones?: ?string, patrones?: list<int>}  $datos
     */
    public function guardar(Calibracion $calibracion, User $quien, array $datos): Calibracion
    {
        $this->exigirQueLaEdite($calibracion, $quien);

        $fecha = Carbon::parse($datos['fecha_calibracion'] ?? $calibracion->fecha_calibracion ?? now())->startOfDay();

        if ($fecha->isFuture()) {
            throw ValidationException::withMessages(['fecha_calibracion' => 'La fecha de calibración no puede ser futura.']);
        }

        $proxima = array_key_exists('proxima_calibracion', $datos)
            ? (filled($datos['proxima_calibracion']) ? Carbon::parse($datos['proxima_calibracion'])->startOfDay() : null)
            : $calibracion->proxima_calibracion;

        if ($proxima !== null && $proxima->lte($fecha)) {
            throw ValidationException::withMessages(['proxima_calibracion' => 'La próxima calibración debe ser posterior a la fecha de calibración.']);
        }

        $patrones = Patron::query()->whereKey($datos['patrones'] ?? [])->get();
        $this->exigirPatronesUsables($patrones, $fecha);

        $resultado = $datos['resultado'] ?? null;
        $resultado = $resultado instanceof ResultadoCalibracion ? $resultado : ResultadoCalibracion::tryFrom((string) $resultado);

        DB::transaction(function () use ($calibracion, $datos, $fecha, $proxima, $patrones, $resultado) {
            $calibracion->update([
                'procedimiento' => $this->texto($datos['procedimiento'] ?? null),
                'temperatura_ambiente' => $this->numero($datos['temperatura_ambiente'] ?? null),
                'humedad_relativa' => $this->numero($datos['humedad_relativa'] ?? null),
                'unidad' => $this->texto($datos['unidad'] ?? null),
                'fecha_calibracion' => $fecha->toDateString(),
                'proxima_calibracion' => $proxima?->toDateString(),
                'puntos' => self::calcularPuntos($datos['puntos'] ?? []),
                'resultado' => $resultado,
                'hoja_calculo' => $datos['hoja_calculo'] ?? null,
                'observaciones' => $this->texto($datos['observaciones'] ?? null),
            ]);

            // Se guarda el certificado y vencimiento que tenía cada patrón ese día.
            $calibracion->patrones()->sync($patrones->mapWithKeys(fn (Patron $p) => [$p->getKey() => [
                'numero_certificado' => $p->numero_certificado,
                'vencimiento_al_usarlo' => $p->fecha_vencimiento->toDateString(),
            ]])->all());
        });

        return $calibracion->refresh();
    }

    public function enviarARevision(Calibracion $calibracion, User $quien): void
    {
        $this->exigirQueLaEdite($calibracion, $quien);

        $faltantes = array_filter([
            $calibracion->patrones()->doesntExist() ? 'los patrones usados' : null,
            empty($calibracion->puntos) && blank($calibracion->hoja_calculo) ? 'los puntos de medición o la hoja de cálculo' : null,
            $calibracion->resultado === null ? 'el resultado' : null,
            $calibracion->temperatura_ambiente === null || $calibracion->humedad_relativa === null ? 'las condiciones ambientales' : null,
        ]);

        if ($faltantes !== []) {
            throw ValidationException::withMessages(['calibracion' => 'Antes de enviarla a revisión registre '.implode(', ', $faltantes).'.']);
        }

        // Al enviarla se vuelve a comprobar: el patrón pudo pasar a mantenimiento.
        $this->exigirPatronesUsables($calibracion->patrones()->get(), $calibracion->fecha_calibracion);

        DB::transaction(function () use ($calibracion, $quien) {
            $calibracion->update([
                'estado' => EstadoCalibracion::EnRevision,
                'enviada_revision_at' => now(),
                'motivo_devolucion' => null,
            ]);

            $this->certificados->moverInstrumento($calibracion->item, EstadoOrden::EnRevision, $quien, publico: true);
        });
    }

    public function devolver(Calibracion $calibracion, User $revisor, string $motivo): void
    {
        $this->exigirQueLaRevise($calibracion, $revisor);
        $motivo = trim($motivo);

        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => 'Escriba qué hay que corregir.']);
        }

        DB::transaction(function () use ($calibracion, $revisor, $motivo) {
            $calibracion->update(['estado' => EstadoCalibracion::Devuelta, 'motivo_devolucion' => $motivo]);

            // El motivo técnico es interno; el cliente solo ve que volvió a calibración.
            $this->certificados->moverInstrumento($calibracion->item, EstadoOrden::EnCalibracion, $revisor, "Devuelta en revisión: {$motivo}");
        });
    }

    public function aprobar(Calibracion $calibracion, User $revisor): Certificado
    {
        $this->exigirQueLaRevise($calibracion, $revisor);

        return DB::transaction(function () use ($calibracion, $revisor) {
            $calibracion->update([
                'estado' => EstadoCalibracion::Aprobada,
                'aprobador_id' => $revisor->getKey(),
                'aprobada_at' => now(),
            ]);

            $this->certificados->moverInstrumento($calibracion->item, EstadoOrden::ListoParaEntrega, $revisor, 'Calibración aprobada en revisión técnica.', publico: true);

            return $this->certificados->emitir($calibracion, $revisor);
        });
    }

    /** Fecha + intervalo de calibración del instrumento, si lo tiene. */
    public static function proximaSugerida(ItemOrden $item, Carbon $fecha): ?Carbon
    {
        $meses = $item->instrumento?->intervalo_calibracion_meses;

        return $meses ? $fecha->copy()->addMonthsNoOverflow($meses) : null;
    }

    /**
     * Promedio, error (promedio − referencia) y desviación estándar de las
     * lecturas (repetibilidad) de cada punto. Se recalcula siempre aquí: lo
     * que venga calculado del navegador no cuenta.
     *
     * @param  array<int, array<string, mixed>>  $puntos
     * @return list<array{referencia: float, lecturas: list<float>, promedio: float, error: float, desviacion: ?float, incertidumbre: ?float, k: ?float}>
     */
    public static function calcularPuntos(array $puntos): array
    {
        $resultado = [];

        foreach (array_values($puntos) as $numero => $punto) {
            $referencia = self::aNumero($punto['referencia'] ?? null);
            $lecturas = collect($punto['lecturas'] ?? [])
                ->map(fn ($l) => is_array($l) ? ($l['valor'] ?? null) : $l)
                ->map(fn ($l) => self::aNumero($l))
                ->filter(fn ($l) => $l !== null)
                ->values();

            if ($referencia === null || $lecturas->isEmpty()) {
                throw ValidationException::withMessages(['puntos' => 'El punto '.($numero + 1).' necesita el valor de referencia y al menos una lectura.']);
            }

            if ($lecturas->count() > self::MAXIMO_LECTURAS) {
                throw ValidationException::withMessages(['puntos' => 'Máximo '.self::MAXIMO_LECTURAS.' lecturas por punto.']);
            }

            $promedio = $lecturas->avg();
            $desviacion = $lecturas->count() > 1
                ? sqrt($lecturas->map(fn ($l) => ($l - $promedio) ** 2)->sum() / ($lecturas->count() - 1))
                : null;

            $resultado[] = [
                'referencia' => $referencia,
                'lecturas' => $lecturas->all(),
                'promedio' => round($promedio, 6),
                'error' => round($promedio - $referencia, 6),
                'desviacion' => $desviacion === null ? null : round($desviacion, 6),
                'incertidumbre' => self::aNumero($punto['incertidumbre'] ?? null),
                'k' => self::aNumero($punto['k'] ?? null),
            ];
        }

        return $resultado;
    }

    /** Puede editarla: es su metrólogo y está en curso o devuelta. */
    public function puedeEditar(Calibracion $calibracion, ?User $user): bool
    {
        return $user !== null
            && $calibracion->estado->editable()
            && $calibracion->metrologo_id === $user->getKey()
            && $user->can(Permiso::RegistrarCalibraciones->value);
    }

    /** Puede revisarla: tiene el permiso, está en revisión y no la hizo él. */
    public function puedeRevisar(Calibracion $calibracion, ?User $user): bool
    {
        return $user !== null
            && $calibracion->estado === EstadoCalibracion::EnRevision
            && $calibracion->metrologo_id !== $user->getKey()
            && $user->can(Permiso::AprobarCalibraciones->value);
    }

    /** @param  Collection<int, Patron>  $patrones */
    private function exigirPatronesUsables($patrones, Carbon $fecha): void
    {
        $malos = $patrones->reject(fn (Patron $p) => $p->estadoEl($fecha)->usable());

        if ($malos->isNotEmpty()) {
            throw ValidationException::withMessages(['patrones' => 'No se puede usar: '.$malos
                ->map(fn (Patron $p) => "{$p->codigo} ({$p->estadoEl($fecha)->getLabel()})")
                ->implode(', ').'.']);
        }
    }

    private function exigirQueLaEdite(Calibracion $calibracion, User $quien): void
    {
        if (! $this->puedeEditar($calibracion, $quien)) {
            throw ValidationException::withMessages(['calibracion' => $calibracion->estado->editable()
                ? 'Solo el metrólogo que hace la calibración puede modificarla.'
                : 'La calibración está '.mb_strtolower($calibracion->estado->getLabel()).': ya no se modifica.']);
        }
    }

    private function exigirQueLaRevise(Calibracion $calibracion, User $revisor): void
    {
        if ($calibracion->metrologo_id === $revisor->getKey()) {
            throw ValidationException::withMessages(['calibracion' => 'Quien hizo la calibración no puede revisarla.']);
        }

        if (! $this->puedeRevisar($calibracion, $revisor)) {
            throw ValidationException::withMessages(['calibracion' => 'Esta calibración no está para revisión o usted no puede aprobarla.']);
        }
    }

    private function exigirPermiso(User $user, Permiso $permiso): void
    {
        if (! $user->can($permiso->value)) {
            throw ValidationException::withMessages(['calibracion' => 'No tiene permiso para esta acción.']);
        }
    }

    private static function aNumero(mixed $valor): ?float
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        // Acepta coma decimal: «1,25» es 1.25.
        $valor = str_replace(',', '.', trim((string) $valor));

        return is_numeric($valor) ? (float) $valor : null;
    }

    private function numero(mixed $valor): ?float
    {
        return self::aNumero($valor);
    }

    private function texto(mixed $valor): ?string
    {
        $valor = trim((string) $valor);

        return $valor === '' ? null : $valor;
    }
}
