<?php

namespace App\Http\Controllers\Publico;

use App\Actions\Ordenes\GuardarRecepcion;
use App\Enums\EstadoOrden;
use App\Http\Controllers\Controller;
use App\Models\HistorialEstadoOrden;
use App\Models\ItemOrden;
use App\Models\OrdenTrabajo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * Seguimiento sin login (RF-05 y RF-06). Se consulta con el código de la OT
 * más el documento del cliente o el correo que recibió el aviso; si no
 * coinciden, la respuesta es la misma que si la orden no existiera (no se
 * revela qué códigos existen). La orden consultada queda abierta en la
 * sesión del navegador; las fotos se sirven con enlaces firmados que vencen.
 */
class SeguimientoController extends Controller
{
    public const SESION = 'seguimiento.ordenes';

    private const MENSAJE_NO_ENCONTRADA = 'No encontramos una orden con esos datos. Revise el código y el documento o correo.';

    public function formulario(): View
    {
        return view('publico.seguimiento.formulario');
    }

    /** URL corta impresa (/s/{código}): abre el formulario con el código puesto. */
    public function corto(string $codigo): RedirectResponse
    {
        return redirect()->route('seguimiento', ['codigo' => mb_strtoupper($codigo)]);
    }

    public function consultar(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'codigo' => ['required', 'string', 'max:20'],
            'dato' => ['required', 'string', 'max:150'],
        ], [], ['codigo' => 'código', 'dato' => 'documento o correo']);

        $codigo = strtoupper(trim($datos['codigo']));
        $orden = OrdenTrabajo::query()->with(['cliente', 'contacto'])->where('codigo', $codigo)->first();

        if ($orden === null || ! $orden->coincideConDatoDeSeguridad($datos['dato'])) {
            return back()->withInput($request->only('codigo'))->withErrors(['codigo' => self::MENSAJE_NO_ENCONTRADA]);
        }

        $request->session()->put(self::SESION, array_values(array_unique([...$request->session()->get(self::SESION, []), $orden->codigo])));

        return redirect()->route('seguimiento.orden', $orden->codigo);
    }

    public function orden(Request $request, string $codigo): View|RedirectResponse
    {
        $orden = $this->ordenAbierta($request, $codigo);

        if ($orden === null) {
            return redirect()->route('seguimiento')->withErrors(['codigo' => 'Para ver la orden, consulte otra vez con su documento o correo.']);
        }

        $orden->load(['cliente', 'items.instrumento', 'items.calibracion.certificado', 'historial' => fn ($q) => $q->where('publico', true)]);

        // Fecha en que la orden llegó a cada paso (la primera vez).
        $fechas = $orden->historial
            ->whereNull('item_orden_id')
            ->sortBy('created_at')
            ->groupBy(fn (HistorialEstadoOrden $h) => $h->estado->value)
            ->map(fn ($pasos) => $pasos->first()->created_at);

        return view('publico.seguimiento.orden', [
            'orden' => $orden,
            'pasos' => EstadoOrden::flujo(),
            'fechas' => $fechas,
            'fotos' => $orden->items->mapWithKeys(fn (ItemOrden $item) => [
                $item->getKey() => collect($item->fotos ?? [])->keys()->map(fn (int $indice) => URL::temporarySignedRoute(
                    'seguimiento.foto',
                    now()->addMinutes(30),
                    ['codigo' => $orden->codigo, 'item' => $item->getKey(), 'indice' => $indice],
                )),
            ]),
        ]);
    }

    /** Foto de recepción reducida. Además de la firma, la orden debe estar abierta en esta sesión. */
    public function foto(Request $request, string $codigo, ItemOrden $item, int $indice): Response
    {
        $orden = $this->ordenAbierta($request, $codigo);
        $ruta = $item->fotos[$indice] ?? null;
        $disco = Storage::disk(GuardarRecepcion::DISCO);

        abort_unless($orden && $item->orden_trabajo_id === $orden->getKey() && $ruta && $disco->exists($ruta), 404);

        $imagen = @imagecreatefromstring($disco->get($ruta));
        abort_if($imagen === false, 404);

        $reducida = imagesx($imagen) > 800 ? imagescale($imagen, 800) : $imagen;
        ob_start();
        imagejpeg($reducida, null, 70);

        return response((string) ob_get_clean(), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=1800',
        ]);
    }

    private function ordenAbierta(Request $request, string $codigo): ?OrdenTrabajo
    {
        $codigo = strtoupper($codigo);

        if (! in_array($codigo, $request->session()->get(self::SESION, []), true)) {
            return null;
        }

        return OrdenTrabajo::query()->where('codigo', $codigo)->first();
    }
}
