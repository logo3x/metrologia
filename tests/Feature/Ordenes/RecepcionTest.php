<?php

use App\Actions\Ordenes\GuardarRecepcion;
use App\Enums\EstadoOrden;
use App\Enums\RolSistema;
use App\Mail\OrdenRecibida;
use App\Models\Cliente;
use App\Models\Instrumento;
use App\Models\OrdenTrabajo;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    Mail::fake();
    Storage::fake('local');

    $this->recepcion = User::factory()->conRol(RolSistema::Recepcion)->create();
    $this->cliente = Cliente::factory()->create(['email' => 'compras@cliente.com']);
    $this->instrumento = Instrumento::factory()->create(['cliente_id' => $this->cliente->id]);
});

function recibir(User $quien, Cliente $cliente, array $items, array $extra = []): OrdenTrabajo
{
    return app(GuardarRecepcion::class)->crear($quien, [
        'cliente_id' => $cliente->id,
        'items' => $items,
        ...$extra,
    ]);
}

function itemDe(Instrumento $instrumento, array $extra = []): array
{
    return [
        'instrumento_id' => $instrumento->id,
        'checklist' => [['punto' => 'Pantalla o carátula', 'resultado' => 'novedad', 'nota' => 'Rayada']],
        ...$extra,
    ];
}

it('crea la orden con código consecutivo del año, sus instrumentos y la línea de tiempo', function () {
    $otro = Instrumento::factory()->create(['cliente_id' => $this->cliente->id]);

    $primera = recibir($this->recepcion, $this->cliente, [itemDe($this->instrumento), itemDe($otro)]);
    $segunda = recibir($this->recepcion, $this->cliente, [itemDe($this->instrumento)]);

    $anio = now()->year;
    expect($primera->codigo)->toBe("MET-{$anio}-00001")
        ->and($segunda->codigo)->toBe("MET-{$anio}-00002")
        ->and($primera->estado)->toBe(EstadoOrden::Recibido)
        ->and($primera->recibido_por)->toBe($this->recepcion->id)
        ->and($primera->items)->toHaveCount(2)
        ->and($primera->items->first()->novedades())->toBe(['Pantalla o carátula'])
        ->and($primera->historial()->count())->toBe(1);
});

it('avisa al contacto de la orden y, si no tiene correo, al cliente', function () {
    $contacto = $this->cliente->contactos()->create(['nombre' => 'Ana', 'email' => 'ana@cliente.com']);

    recibir($this->recepcion, $this->cliente, [itemDe($this->instrumento)], ['contacto_id' => $contacto->id]);
    recibir($this->recepcion, $this->cliente, [itemDe($this->instrumento)]);

    Mail::assertQueued(OrdenRecibida::class, fn (OrdenRecibida $correo) => $correo->hasTo('ana@cliente.com'));
    Mail::assertQueued(OrdenRecibida::class, fn (OrdenRecibida $correo) => $correo->hasTo('compras@cliente.com'));
});

it('no envía aviso si nadie tiene correo', function () {
    $this->cliente->update(['email' => null]);

    recibir($this->recepcion, $this->cliente, [itemDe($this->instrumento)]);

    Mail::assertNothingQueued();
});

it('rechaza recepciones inválidas', function (Closure $preparar, string $campo) {
    $datos = $preparar->call($this);

    expect(fn () => app(GuardarRecepcion::class)->crear($this->recepcion, $datos))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey($campo));

    expect(OrdenTrabajo::count())->toBe(0);
})->with([
    'sin instrumentos' => [fn () => ['cliente_id' => $this->cliente->id, 'items' => []], 'items'],
    'instrumento de otro cliente' => [fn () => ['cliente_id' => $this->cliente->id, 'items' => [itemDe(Instrumento::factory()->create())]], 'items'],
    'instrumento repetido' => [fn () => ['cliente_id' => $this->cliente->id, 'items' => [itemDe($this->instrumento), itemDe($this->instrumento)]], 'items'],
    'instrumento inactivo' => [fn () => ['cliente_id' => $this->cliente->id, 'items' => [itemDe(Instrumento::factory()->inactivo()->create(['cliente_id' => $this->cliente->id]))]], 'items'],
    'contacto de otro cliente' => [fn () => ['cliente_id' => $this->cliente->id, 'contacto_id' => Cliente::factory()->create()->contactos()->create(['nombre' => 'X'])->id, 'items' => [itemDe($this->instrumento)]], 'contacto_id'],
    'metrólogo que no es metrólogo' => [fn () => ['cliente_id' => $this->cliente->id, 'items' => [itemDe($this->instrumento, ['metrologo_id' => $this->recepcion->id])]], 'items'],
    'checklist sin resultado' => [fn () => ['cliente_id' => $this->cliente->id, 'items' => [itemDe($this->instrumento, ['checklist' => [['punto' => 'Golpes', 'resultado' => '']]])]], 'items'],
    'cliente inactivo' => [fn () => ['cliente_id' => Cliente::factory()->create(['activo' => false])->id, 'items' => []], 'cliente_id'],
]);

it('no gasta el consecutivo si la recepción falla', function () {
    try {
        recibir($this->recepcion, $this->cliente, [itemDe(Instrumento::factory()->create())]);
    } catch (ValidationException) {
    }

    expect(recibir($this->recepcion, $this->cliente, [itemDe($this->instrumento)])->codigo)->toEndWith('-00001');
});

it('corrige la recepción quitando instrumentos y sus fotos', function () {
    Storage::disk('local')->put('recepcion/a.jpg', 'x');
    Storage::disk('local')->put('recepcion/b.jpg', 'x');
    $otro = Instrumento::factory()->create(['cliente_id' => $this->cliente->id]);
    $orden = recibir($this->recepcion, $this->cliente, [
        itemDe($this->instrumento, ['fotos' => ['recepcion/a.jpg']]),
        itemDe($otro, ['fotos' => ['recepcion/b.jpg']]),
    ]);

    app(GuardarRecepcion::class)->actualizar($this->recepcion, $orden, [
        'items' => [itemDe($this->instrumento, ['fotos' => ['recepcion/a.jpg'], 'accesorios' => 'Estuche'])],
    ]);

    expect($orden->items()->pluck('instrumento_id')->all())->toBe([$this->instrumento->id])
        ->and($orden->items()->first()->accesorios)->toBe('Estuche');
    Storage::disk('local')->assertExists('recepcion/a.jpg');
    Storage::disk('local')->assertMissing('recepcion/b.jpg');
});

it('no deja corregir la recepción cuando algo ya avanzó', function () {
    $orden = recibir($this->recepcion, $this->cliente, [itemDe($this->instrumento)]);
    $orden->items()->update(['estado' => EstadoOrden::EnCalibracion]);

    expect(fn () => app(GuardarRecepcion::class)->actualizar($this->recepcion, $orden, ['items' => [itemDe($this->instrumento)]]))
        ->toThrow(ValidationException::class);
});
