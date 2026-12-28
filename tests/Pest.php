<?php

use App\Actions\Ordenes\GuardarRecepcion;
use App\Enums\RolSistema;
use App\Models\Certificado;
use App\Models\Cliente;
use App\Models\Instrumento;
use App\Models\ItemOrden;
use App\Models\OrdenTrabajo;
use App\Models\Patron;
use App\Models\User;
use App\Services\Calibraciones\Calibraciones;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => Http::preventStrayRequests())
    ->in('Feature');

/**
 * Recorre el flujo real hasta emitir un certificado: recepción, calibración,
 * revisión y aprobación (genera el PDF de verdad). Requiere los permisos
 * sembrados y Storage::fake('local').
 *
 * @param  array{proxima?: ?string, instrumento?: array<string, mixed>, cliente?: array<string, mixed>}  $opciones
 * @return array{certificado: Certificado, metrologo: User, director: User, orden: OrdenTrabajo, item: ItemOrden}
 */
function emitirCertificadoDePrueba(array $opciones = []): array
{
    $metrologo = User::factory()->conRol(RolSistema::Metrologo)->create();
    $director = User::factory()->conRol(RolSistema::DirectorTecnico)->create();
    $cliente = Cliente::factory()->create($opciones['cliente'] ?? []);
    $instrumento = Instrumento::factory()->create(['cliente_id' => $cliente->id, ...($opciones['instrumento'] ?? [])]);
    $orden = app(GuardarRecepcion::class)->crear(User::factory()->conRol(RolSistema::Recepcion)->create(), [
        'cliente_id' => $cliente->id,
        'items' => [['instrumento_id' => $instrumento->id]],
    ]);
    $item = $orden->items()->first();
    $servicio = app(Calibraciones::class);

    $calibracion = $servicio->iniciar($item, $metrologo);
    $servicio->guardar($calibracion, $metrologo, [
        'fecha_calibracion' => today()->toDateString(),
        'proxima_calibracion' => array_key_exists('proxima', $opciones) ? $opciones['proxima'] : today()->addYear()->toDateString(),
        'temperatura_ambiente' => 23,
        'humedad_relativa' => 50,
        'patrones' => [Patron::factory()->create()->id],
        'resolucion' => 0.1,
        'incertidumbre_patron' => 0.05,
        'emp' => 1,
        'puntos' => [['referencia' => 100, 'lecturas' => [100.1, 100.3]]],
        'resultado' => 'conforme',
    ]);
    $servicio->enviarARevision($calibracion->refresh(), $metrologo);
    $certificado = $servicio->aprobar($calibracion->refresh(), $director);

    return ['certificado' => $certificado, 'metrologo' => $metrologo, 'director' => $director, 'orden' => $orden, 'item' => $item->fresh()];
}
