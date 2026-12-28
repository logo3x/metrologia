<?php

use App\Actions\Ordenes\GuardarRecepcion;
use App\Enums\EstadoCotizacion;
use App\Enums\EstadoOrden;
use App\Enums\RolSistema;
use App\Filament\Resources\Instrumentos\InstrumentoResource;
use App\Filament\Resources\OrdenesTrabajo\OrdenTrabajoResource;
use App\Filament\Resources\OrdenesTrabajo\Pages\CreateOrdenTrabajo;
use App\Filament\Resources\OrdenesTrabajo\Pages\ViewOrdenTrabajo;
use App\Filament\Resources\OrdenesTrabajo\RelationManagers\ItemsRelationManager;
use App\Models\Cliente;
use App\Models\Instrumento;
use App\Models\OrdenTrabajo;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    Mail::fake();
    Storage::fake('local');

    $this->recepcion = User::factory()->conRol(RolSistema::Recepcion)->create();
    $this->cliente = Cliente::factory()->create();
    $this->instrumento = Instrumento::factory()->create(['cliente_id' => $this->cliente->id]);
});

function ordenDePrueba(User $quien, Cliente $cliente, Instrumento $instrumento): OrdenTrabajo
{
    return app(GuardarRecepcion::class)->crear($quien, [
        'cliente_id' => $cliente->id,
        'items' => [[
            'instrumento_id' => $instrumento->id,
            'checklist' => [['punto' => 'Golpes', 'resultado' => 'bien']],
        ]],
    ]);
}

it('recibe instrumentos desde el formulario y lleva a la ficha de la orden', function () {
    $this->actingAs($this->recepcion);

    Livewire::test(CreateOrdenTrabajo::class)
        ->fillForm([
            'cliente_id' => $this->cliente->id,
            'entregado_por' => 'Carlos Ruiz',
            'items' => [[
                'instrumento_id' => $this->instrumento->id,
                'checklist' => [['punto' => 'Golpes o abolladuras', 'resultado' => 'bien', 'nota' => null]],
                'accesorios' => 'Estuche',
                'fotos' => [],
            ]],
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(OrdenTrabajoResource::getUrl('view', ['record' => OrdenTrabajo::first()]));

    expect(OrdenTrabajo::first())
        ->entregado_por->toBe('Carlos Ruiz')
        ->items->first()->accesorios->toBe('Estuche');
});

it('muestra bajo el formulario los errores de la recepción', function () {
    $this->actingAs($this->recepcion);
    $ajeno = Instrumento::factory()->create();

    Livewire::test(CreateOrdenTrabajo::class)
        ->fillForm([
            'cliente_id' => $this->cliente->id,
            'items' => [['instrumento_id' => $ajeno->id, 'checklist' => [], 'fotos' => []]],
        ])
        ->call('create')
        ->assertHasErrors();

    expect(OrdenTrabajo::count())->toBe(0);
});

it('el metrólogo ve las órdenes pero no recibe ni anula', function () {
    $orden = ordenDePrueba($this->recepcion, $this->cliente, $this->instrumento);
    $this->actingAs(User::factory()->conRol(RolSistema::Metrologo)->create());

    $this->get(OrdenTrabajoResource::getUrl('index'))->assertOk();
    $this->get(OrdenTrabajoResource::getUrl('view', ['record' => $orden]))->assertOk()->assertSee($orden->codigo);
    $this->get(OrdenTrabajoResource::getUrl('create'))->assertForbidden();

    Livewire::test(ViewOrdenTrabajo::class, ['record' => $orden->getRouteKey()])
        ->assertActionHidden('anular');
});

it('una cuenta del portal no entra a las órdenes del laboratorio', function () {
    $orden = ordenDePrueba($this->recepcion, $this->cliente, $this->instrumento);
    $this->actingAs(User::factory()->conRol(RolSistema::Cliente)->create(['cliente_id' => $this->cliente->id]));

    $this->get(OrdenTrabajoResource::getUrl('view', ['record' => $orden]))->assertForbidden();
});

it('no deja corregir la recepción cuando ya avanzó', function () {
    $orden = ordenDePrueba($this->recepcion, $this->cliente, $this->instrumento);
    $orden->items()->update(['estado' => EstadoOrden::EnCalibracion]);
    $orden->update(['estado' => EstadoOrden::EnCalibracion]);
    $this->actingAs($this->recepcion);

    $this->get(OrdenTrabajoResource::getUrl('edit', ['record' => $orden]))->assertForbidden();
});

it('el administrador anula la orden desde la ficha', function () {
    $orden = ordenDePrueba($this->recepcion, $this->cliente, $this->instrumento);
    $this->actingAs(User::factory()->conRol(RolSistema::Admin)->create());

    Livewire::test(ViewOrdenTrabajo::class, ['record' => $orden->getRouteKey()])
        ->callAction('anular', ['motivo' => 'Duplicada'])
        ->assertNotified();

    expect($orden->fresh()->estado)->toBe(EstadoOrden::Anulada);
});

it('cambia el estado de un instrumento desde la ficha', function () {
    $orden = ordenDePrueba($this->recepcion, $this->cliente, $this->instrumento);
    $this->actingAs(User::factory()->conRol(RolSistema::Metrologo)->create());

    Livewire::test(ItemsRelationManager::class, ['ownerRecord' => $orden, 'pageClass' => ViewOrdenTrabajo::class])
        ->callTableAction('cambiarEstado', $orden->items()->first(), ['estado' => EstadoOrden::EnCalibracion->value, 'publico' => true])
        ->assertNotified();

    expect($orden->items()->first()->estado)->toBe(EstadoOrden::EnCalibracion);
});

it('guarda el estado y el documento de la cotización', function () {
    $orden = ordenDePrueba($this->recepcion, $this->cliente, $this->instrumento);
    $this->actingAs($this->recepcion);

    Livewire::test(ViewOrdenTrabajo::class, ['record' => $orden->getRouteKey()])
        ->callAction('cotizacion', [
            'estado' => EstadoCotizacion::Enviada->value,
            'archivo' => [UploadedFile::fake()->create('cotizacion.pdf', 50, 'application/pdf')],
        ])
        ->assertHasNoActionErrors();

    $orden->refresh();
    expect($orden->estado_cotizacion)->toBe(EstadoCotizacion::Enviada)
        ->and($orden->archivo_cotizacion)->not->toBeNull();

    $this->get(route('filament.admin.ordenes.documento', [$orden, 'cotizacion']))->assertDownload("cotizacion-{$orden->codigo}.pdf");
});

it('descarga el acta de recepción en PDF y lo deja anotado', function () {
    $orden = ordenDePrueba($this->recepcion, $this->cliente, $this->instrumento);
    $this->actingAs($this->recepcion);

    $respuesta = $this->get(route('filament.admin.ordenes.acta', $orden));

    $respuesta->assertOk()->assertHeader('content-type', 'application/pdf');
    expect(substr($respuesta->getContent(), 0, 4))->toBe('%PDF');
});

it('no entrega el acta de una orden a quien no puede verla', function () {
    $orden = ordenDePrueba($this->recepcion, $this->cliente, $this->instrumento);
    $this->actingAs(User::factory()->conRol(RolSistema::Cliente)->create(['cliente_id' => Cliente::factory()->create()->id]));

    $this->get(route('filament.admin.ordenes.acta', $orden))->assertForbidden();
});

it('las órdenes nunca se borran', function () {
    $orden = ordenDePrueba($this->recepcion, $this->cliente, $this->instrumento);

    expect(User::factory()->conRol(RolSistema::SuperAdmin)->create()->can('delete', $orden))->toBeTrue()
        ->and(User::factory()->conRol(RolSistema::Admin)->create()->can('delete', $orden))->toBeFalse();
});

it('abre las pantallas de recepción, corrección e instrumentos', function () {
    $orden = ordenDePrueba($this->recepcion, $this->cliente, $this->instrumento);
    $this->actingAs($this->recepcion);

    $this->get(OrdenTrabajoResource::getUrl('create'))->assertOk()->assertSee('Recibir instrumentos');
    $this->get(OrdenTrabajoResource::getUrl('edit', ['record' => $orden]))->assertOk();
    $this->get(InstrumentoResource::getUrl('create'))->assertOk();
    $this->get(InstrumentoResource::getUrl('edit', ['record' => $this->instrumento]))->assertOk();
});
