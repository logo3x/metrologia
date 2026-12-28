<?php

namespace App\Actions\Ordenes;

use App\Enums\EstadoOrden;
use App\Enums\ResultadoInspeccion;
use App\Enums\RolSistema;
use App\Mail\OrdenRecibida;
use App\Models\Campo;
use App\Models\Cliente;
use App\Models\ContactoCliente;
use App\Models\Contrato;
use App\Models\Instrumento;
use App\Models\ItemOrden;
use App\Models\OrdenTrabajo;
use App\Models\User;
use App\Services\Ordenes\Consecutivos;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Recepción de instrumentos (RF-03 y RF-04): crea la OT con su código de
 * rastreo, la recepción de cada instrumento y el primer paso de la línea de
 * tiempo, y avisa al cliente por correo. También corrige la recepción
 * mientras nada ha avanzado.
 *
 * Datos que recibe:
 *
 * @phpstan-type DatosItem array{instrumento_id: int, metrologo_id?: ?int, checklist?: list<array{punto: string, resultado: string, nota?: ?string}>, accesorios?: ?string, observaciones_recepcion?: ?string, fotos?: list<string>}
 * @phpstan-type DatosRecepcion array{cliente_id: int, contacto_id?: ?int, contrato_id?: ?int, campo_id?: ?int, en_sitio?: bool, entregado_por?: ?string, documento_entregado_por?: ?string, observaciones?: ?string, items: list<DatosItem>}
 */
class GuardarRecepcion
{
    public const DISCO = 'local';

    public function __construct(private readonly Consecutivos $consecutivos) {}

    /** @param  DatosRecepcion  $datos */
    public function crear(User $quien, array $datos): OrdenTrabajo
    {
        $cliente = Cliente::query()->where('activo', true)->find($datos['cliente_id'] ?? 0);

        if ($cliente === null) {
            throw ValidationException::withMessages(['cliente_id' => 'Elija un cliente activo.']);
        }

        $encabezado = $this->encabezado($cliente, $datos);
        $items = $this->items($cliente, $datos['items'] ?? []);

        $orden = DB::transaction(function () use ($quien, $cliente, $encabezado, $items) {
            $orden = OrdenTrabajo::create([
                ...$encabezado,
                'codigo' => $this->consecutivos->codigoDeOrden(),
                'cliente_id' => $cliente->getKey(),
                'estado' => EstadoOrden::Recibido,
                'recibido_por' => $quien->getKey(),
                'recibido_at' => now(),
            ]);

            foreach ($items as $item) {
                $orden->items()->create([...$item, 'estado' => EstadoOrden::Recibido]);
            }

            $orden->historial()->create([
                'estado' => EstadoOrden::Recibido,
                'comentario' => $orden->items()->count() === 1 ? 'Se recibió 1 instrumento.' : 'Se recibieron '.$orden->items()->count().' instrumentos.',
                'publico' => true,
                'usuario_id' => $quien->getKey(),
            ]);

            return $orden;
        });

        if ($correo = $orden->correoDeAviso()) {
            Mail::to($correo)->queue(new OrdenRecibida($orden));
        }

        return $orden;
    }

    /** @param  DatosRecepcion  $datos */
    public function actualizar(User $quien, OrdenTrabajo $orden, array $datos): OrdenTrabajo
    {
        if (! $orden->recepcionEditable()) {
            throw ValidationException::withMessages(['items' => 'La orden ya avanzó: la recepción no se puede cambiar.']);
        }

        // El cliente no cambia: los instrumentos y el código ya son suyos.
        $encabezado = $this->encabezado($orden->cliente, $datos);
        $items = collect($this->items($orden->cliente, $datos['items'] ?? []))->keyBy('instrumento_id');

        DB::transaction(function () use ($quien, $orden, $encabezado, $items) {
            $orden->update($encabezado);

            $actuales = $orden->items()->get()->keyBy('instrumento_id');
            $fotosQueQuedan = $items->pluck('fotos')->flatten()->all();

            // Los que se quitaron: fuera, con sus fotos.
            $actuales->diffKeys($items)->each(function (ItemOrden $item) use ($fotosQueQuedan): void {
                $this->borrarFotos(array_diff($item->fotos ?? [], $fotosQueQuedan));
                $item->delete();
            });

            foreach ($items as $instrumentoId => $datosItem) {
                $item = $actuales->get($instrumentoId);

                if ($item === null) {
                    $orden->items()->create([...$datosItem, 'estado' => EstadoOrden::Recibido]);

                    continue;
                }

                $this->borrarFotos(array_diff($item->fotos ?? [], $fotosQueQuedan));
                $item->update($datosItem);
            }

            activity('ordenes')->performedOn($orden)->causedBy($quien)->event('recepcion')
                ->log('Corrigió la recepción');
        });

        return $orden->refresh();
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function encabezado(Cliente $cliente, array $datos): array
    {
        $contacto = filled($datos['contacto_id'] ?? null) ? ContactoCliente::find($datos['contacto_id']) : null;
        $contrato = filled($datos['contrato_id'] ?? null) ? Contrato::find($datos['contrato_id']) : null;
        $campo = filled($datos['campo_id'] ?? null) ? Campo::find($datos['campo_id']) : null;

        $errores = array_filter([
            'contacto_id' => $contacto && $contacto->cliente_id !== $cliente->getKey() ? 'El contacto no es de este cliente.' : null,
            'contrato_id' => $contrato && $contrato->cliente_id !== $cliente->getKey() ? 'El contrato no es de este cliente.' : null,
            'campo_id' => $campo && $campo->contrato_id !== $contrato?->getKey() ? 'El campo no es del contrato elegido.' : null,
        ]);

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }

        return [
            'contacto_id' => $contacto?->getKey(),
            'contrato_id' => $contrato?->getKey(),
            'campo_id' => $campo?->getKey(),
            'en_sitio' => (bool) ($datos['en_sitio'] ?? false),
            'entregado_por' => $this->texto($datos['entregado_por'] ?? null),
            'documento_entregado_por' => User::normalizarDocumento($this->texto($datos['documento_entregado_por'] ?? null)),
            'observaciones' => $this->texto($datos['observaciones'] ?? null),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function items(Cliente $cliente, array $items): array
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Agregue al menos un instrumento.']);
        }

        $ids = array_map(fn (array $i) => (int) ($i['instrumento_id'] ?? 0), $items);

        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['items' => 'Un instrumento está repetido en la orden.']);
        }

        $instrumentos = Instrumento::query()->whereKey($ids)->get()->keyBy('id');
        $metrologos = User::query()->where('activo', true)
            ->role([RolSistema::Metrologo->value, RolSistema::DirectorTecnico->value])
            ->pluck('id')->all();

        return array_map(function (array $item) use ($cliente, $instrumentos, $metrologos) {
            $instrumento = $instrumentos->get((int) ($item['instrumento_id'] ?? 0));

            if ($instrumento === null || $instrumento->cliente_id !== $cliente->getKey()) {
                throw ValidationException::withMessages(['items' => 'Hay un instrumento que no es de este cliente.']);
            }

            if (! $instrumento->activo) {
                throw ValidationException::withMessages(['items' => "{$instrumento->nombreCompleto()} está inactivo."]);
            }

            $metrologo = filled($item['metrologo_id'] ?? null) ? (int) $item['metrologo_id'] : null;

            if ($metrologo !== null && ! in_array($metrologo, $metrologos, true)) {
                throw ValidationException::withMessages(['items' => 'El metrólogo asignado no es válido.']);
            }

            return [
                'instrumento_id' => $instrumento->getKey(),
                'metrologo_id' => $metrologo,
                'checklist' => $this->checklist($item['checklist'] ?? []),
                'accesorios' => $this->texto($item['accesorios'] ?? null),
                'observaciones_recepcion' => $this->texto($item['observaciones_recepcion'] ?? null),
                'fotos' => array_values(array_filter(Arr::wrap($item['fotos'] ?? []), 'is_string')),
            ];
        }, $items);
    }

    /**
     * @param  list<array<string, mixed>>  $checklist
     * @return list<array{punto: string, resultado: string, nota: ?string}>
     */
    private function checklist(array $checklist): array
    {
        return collect($checklist)
            ->filter(fn ($linea) => is_array($linea) && filled($linea['punto'] ?? null))
            ->map(function (array $linea) {
                // Del formulario llega el enum; de otras fuentes, el texto.
                $resultado = $linea['resultado'] ?? null;
                $resultado = $resultado instanceof ResultadoInspeccion ? $resultado : ResultadoInspeccion::tryFrom((string) $resultado);

                if ($resultado === null) {
                    throw ValidationException::withMessages(['items' => "Falta el resultado de «{$linea['punto']}» en el checklist."]);
                }

                return [
                    'punto' => trim((string) $linea['punto']),
                    'resultado' => $resultado->value,
                    'nota' => $this->texto($linea['nota'] ?? null),
                ];
            })
            ->values()
            ->all();
    }

    /** @param  array<int, string>  $rutas */
    private function borrarFotos(array $rutas): void
    {
        if ($rutas !== []) {
            Storage::disk(self::DISCO)->delete(array_values($rutas));
        }
    }

    private function texto(mixed $valor): ?string
    {
        $valor = trim((string) $valor);

        return $valor === '' ? null : $valor;
    }
}
