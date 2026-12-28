<?php

use App\Actions\Ordenes\GuardarRecepcion;
use App\Enums\EstadoOrden;
use App\Enums\RolSistema;
use App\Models\Cliente;
use App\Models\Instrumento;
use App\Models\User;
use App\Services\Ordenes\FlujoDeEstados;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    Mail::fake();

    $this->usuario = User::factory()->conRol(RolSistema::Metrologo)->create();
    $cliente = Cliente::factory()->create();
    $this->orden = app(GuardarRecepcion::class)->crear(User::factory()->conRol(RolSistema::Recepcion)->create(), [
        'cliente_id' => $cliente->id,
        'items' => [
            ['instrumento_id' => Instrumento::factory()->create(['cliente_id' => $cliente->id])->id],
            ['instrumento_id' => Instrumento::factory()->create(['cliente_id' => $cliente->id])->id],
        ],
    ]);
    [$this->a, $this->b] = $this->orden->items()->orderBy('id')->get()->all();
    $this->flujo = app(FlujoDeEstados::class);
});

it('la orden va en el estado del instrumento más atrasado', function () {
    $this->flujo->cambiar(collect([$this->a]), EstadoOrden::EnCalibracion, $this->usuario);
    expect($this->orden->fresh()->estado)->toBe(EstadoOrden::Recibido);

    $this->flujo->cambiar(collect([$this->b]), EstadoOrden::EnEvaluacion, $this->usuario);
    expect($this->orden->fresh()->estado)->toBe(EstadoOrden::EnEvaluacion);
});

it('deja saltar pasos hacia adelante y lo anota en la línea de tiempo', function () {
    $this->flujo->cambiar(collect([$this->a, $this->b]), EstadoOrden::EnCalibracion, $this->usuario, 'Sin cotización: cliente interno');

    expect($this->orden->fresh()->estado)->toBe(EstadoOrden::EnCalibracion)
        ->and($this->orden->historial()->where('item_orden_id', $this->a->id)->first()->comentario)->toBe('Sin cotización: cliente interno')
        ->and($this->orden->historial()->whereNull('item_orden_id')->where('estado', EstadoOrden::EnCalibracion)->exists())->toBeTrue();
});

it('exige motivo para devolver un instrumento a un paso anterior', function () {
    $this->flujo->cambiar(collect([$this->a]), EstadoOrden::EnCalibracion, $this->usuario);

    expect(fn () => $this->flujo->cambiar(collect([$this->a->fresh()]), EstadoOrden::EnEvaluacion, $this->usuario))
        ->toThrow(ValidationException::class);

    $this->flujo->cambiar(collect([$this->a->fresh()]), EstadoOrden::EnEvaluacion, $this->usuario, 'Falta aprobar la cotización');
    expect($this->a->fresh()->estado)->toBe(EstadoOrden::EnEvaluacion);
});

it('en revisión y listo para entrega solo los pone la calibración', function (EstadoOrden $destino) {
    expect(fn () => $this->flujo->cambiar(collect([$this->a]), $destino, $this->usuario))
        ->toThrow(ValidationException::class);
})->with([EstadoOrden::EnRevision, EstadoOrden::ListoParaEntrega]);

it('solo entrega lo que está listo para entrega, y lo entregado ya no cambia', function () {
    expect(fn () => $this->flujo->cambiar(collect([$this->a]), EstadoOrden::Entregado, $this->usuario))
        ->toThrow(ValidationException::class);

    foreach ([$this->a, $this->b] as $item) {
        $this->flujo->porCalibracion($item, EstadoOrden::ListoParaEntrega, $this->usuario);
    }
    $this->flujo->cambiar($this->orden->items()->get(), EstadoOrden::Entregado, $this->usuario);

    expect($this->orden->fresh()->estado)->toBe(EstadoOrden::Entregado)
        ->and($this->flujo->destinosPosibles(EstadoOrden::Entregado))->toBe([]);
});

it('anula la orden con motivo y después no la deja cambiar', function () {
    $this->flujo->anular($this->orden, $this->usuario, 'El cliente retiró los equipos');

    expect($this->orden->fresh()->estado)->toBe(EstadoOrden::Anulada)
        ->and($this->orden->fresh()->motivo_anulacion)->toBe('El cliente retiró los equipos')
        ->and(fn () => $this->flujo->cambiar(collect([$this->a->fresh()]), EstadoOrden::EnCalibracion, $this->usuario))->toThrow(ValidationException::class)
        ->and(fn () => $this->flujo->anular($this->orden->fresh(), $this->usuario, 'otra vez'))->toThrow(ValidationException::class);
});

it('no anula sin motivo', function () {
    expect(fn () => $this->flujo->anular($this->orden, $this->usuario, '   '))->toThrow(ValidationException::class);
});

it('el historial no se puede editar ni borrar', function () {
    $paso = $this->orden->historial()->first();

    $paso->update(['comentario' => 'cambiado']);
    $paso->delete();

    expect($paso->fresh())->not->toBeNull()
        ->and($paso->fresh()->comentario)->not->toBe('cambiado');
});
