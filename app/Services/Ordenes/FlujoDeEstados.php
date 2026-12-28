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
 * - Hacia adelante se puede saltar pasos (p. ej. sin cotización), salvo
 *   «Entregado», que solo sale de «Listo para entrega».
 * - Hacia atrás (una revisión que devuelve a calibración) exige un motivo.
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

    /** Estados a los que puede pasar un instrumento desde el suyo. @return list<EstadoOrden> */
    public function destinosPosibles(EstadoOrden $actual): array
    {
        return array_values(array_filter(
            EstadoOrden::flujo(),
            fn (EstadoOrden $destino) => $destino !== $actual
                && ($destino !== EstadoOrden::Entregado || $actual === EstadoOrden::ListoParaEntrega),
        ));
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
            throw ValidationException::withMessages(['estado' => "{$nombre}: solo se entrega lo que está listo para entrega."]);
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
