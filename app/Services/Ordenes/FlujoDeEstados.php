<?php

namespace App\Services\Ordenes;

use App\Enums\EstadoOrden;
use App\Models\ItemOrden;
use App\Models\OrdenTrabajo;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cambios de estado de los instrumentos de una OT (RF-06). Reglas:
 *
 * - A mano se mueve entre «Recibido», «En evaluación» y «En calibración»,
 *   saltando pasos hacia adelante (p. ej. sin cotización); hacia atrás exige
 *   un motivo.
 * - «En revisión» y «Listo para entrega» solo los pone la calibración
 *   (enviarla a revisión y aprobarla). Mientras está en revisión, el
 *   instrumento no se mueve a mano.
 * - «Entregado» solo sale de «Listo para entrega» y ya no cambia.
 * - La OT va en el estado del instrumento más atrasado.
 * - Una OT anulada no cambia más.
 *
 * Cada cambio queda en la línea de tiempo con quién, cuándo y por qué.
 */
class FlujoDeEstados
{
    /** @param  Collection<int, ItemOrden>  $items */
    public function cambiar(Collection $items, EstadoOrden $nuevo, User $quien, ?string $comentario = null, bool $publico = true): void
    {
        $comentario = filled($comentario) ? trim($comentario) : null;

        if ($nuevo === EstadoOrden::Anulada) {
            throw ValidationException::withMessages(['estado' => 'Para anular use «Anular orden».']);
        }

        foreach ($items as $item) {
            $this->validar($item, $nuevo, $comentario);
        }

        DB::transaction(function () use ($items, $nuevo, $quien, $comentario, $publico) {
            foreach ($items as $item) {
                $item->update(['estado' => $nuevo]);

                $item->orden->historial()->create([
                    'item_orden_id' => $item->getKey(),
                    'estado' => $nuevo,
                    'comentario' => $comentario,
                    'publico' => $publico,
                    'usuario_id' => $quien->getKey(),
                ]);
            }

            $items->pluck('orden')->unique('id')->each(fn (OrdenTrabajo $orden) => $this->recalcular($orden, $quien));
        });
    }

    public function anular(OrdenTrabajo $orden, User $quien, string $motivo): void
    {
        $motivo = trim($motivo);

        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => 'Escriba el motivo de la anulación.']);
        }

        if ($orden->estaAnulada() || $orden->estado === EstadoOrden::Entregado) {
            throw ValidationException::withMessages(['motivo' => 'Esta orden ya no se puede anular.']);
        }

        DB::transaction(function () use ($orden, $quien, $motivo) {
            $orden->update(['estado' => EstadoOrden::Anulada, 'motivo_anulacion' => $motivo]);

            $orden->historial()->create([
                'estado' => EstadoOrden::Anulada,
                'comentario' => $motivo,
                'publico' => true,
                'usuario_id' => $quien->getKey(),
            ]);
        });
    }

    /** Estados a los que se puede pasar a mano un instrumento desde el suyo. @return list<EstadoOrden> */
    public function destinosPosibles(EstadoOrden $actual): array
    {
        $manuales = [EstadoOrden::Recibido, EstadoOrden::EnEvaluacion, EstadoOrden::EnCalibracion];

        return match ($actual) {
            EstadoOrden::EnRevision, EstadoOrden::Entregado, EstadoOrden::Anulada => [],
            EstadoOrden::ListoParaEntrega => [EstadoOrden::Entregado],
            default => array_values(array_filter($manuales, fn (EstadoOrden $destino) => $destino !== $actual)),
        };
    }

    /**
     * Movimiento que hace la calibración (iniciarla, enviarla a revisión,
     * devolverla o aprobarla). No pasa por las reglas de los cambios a mano,
     * pero deja el mismo rastro en la línea de tiempo.
     */
    public function porCalibracion(ItemOrden $item, EstadoOrden $nuevo, User $quien, ?string $comentario = null, bool $publico = true): void
    {
        if ($item->orden->estaAnulada()) {
            throw ValidationException::withMessages(['estado' => 'La orden está anulada.']);
        }

        if ($item->estado === $nuevo) {
            return;
        }

        DB::transaction(function () use ($item, $nuevo, $quien, $comentario, $publico) {
            $item->update(['estado' => $nuevo]);

            $item->orden->historial()->create([
                'item_orden_id' => $item->getKey(),
                'estado' => $nuevo,
                'comentario' => $comentario,
                'publico' => $publico,
                'usuario_id' => $quien->getKey(),
            ]);

            $this->recalcular($item->orden, $quien);
        });
    }

    private function validar(ItemOrden $item, EstadoOrden $nuevo, ?string $comentario): void
    {
        $nombre = $item->instrumento->nombreCompleto();

        if ($item->orden->estaAnulada()) {
            throw ValidationException::withMessages(['estado' => 'La orden está anulada.']);
        }

        if ($item->estado === $nuevo) {
            throw ValidationException::withMessages(['estado' => "{$nombre} ya está en «{$nuevo->getLabel()}»."]);
        }

        if (! in_array($nuevo, $this->destinosPosibles($item->estado), true)) {
            throw ValidationException::withMessages(['estado' => match (true) {
                $nuevo === EstadoOrden::Entregado => "{$nombre}: solo se entrega lo que está listo para entrega.",
                in_array($nuevo, [EstadoOrden::EnRevision, EstadoOrden::ListoParaEntrega], true) => "{$nombre}: ese paso lo da la calibración (enviarla a revisión o aprobarla).",
                default => "{$nombre}: desde «{$item->estado->getLabel()}» no se puede pasar a «{$nuevo->getLabel()}» a mano.",
            }]);
        }

        if ($nuevo->paso() < $item->estado->paso() && $comentario === null) {
            throw ValidationException::withMessages(['comentario' => 'Para devolver un instrumento a un paso anterior escriba el motivo.']);
        }
    }

    /** La OT queda en el estado de su instrumento más atrasado. */
    private function recalcular(OrdenTrabajo $orden, User $quien): void
    {
        $orden->refresh();
        $estados = $orden->items()->pluck('estado');

        if ($estados->isEmpty()) {
            return;
        }

        $masAtrasado = $estados->sortBy(fn (EstadoOrden $e) => $e->paso())->first();

        if ($masAtrasado === $orden->estado) {
            return;
        }

        $orden->update(['estado' => $masAtrasado]);

        $orden->historial()->create([
            'estado' => $masAtrasado,
            'comentario' => null,
            'publico' => true,
            'usuario_id' => $quien->getKey(),
        ]);
    }
}
