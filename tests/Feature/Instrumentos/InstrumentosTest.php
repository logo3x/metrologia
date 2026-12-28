<?php

use App\Actions\Ordenes\GuardarRecepcion;
use App\Enums\RolSistema;
use App\Filament\Resources\Instrumentos\InstrumentoResource;
use App\Filament\Resources\Instrumentos\Pages\CreateInstrumento;
use App\Filament\Resources\Magnitudes\MagnitudResource;
use App\Filament\Resources\PuntosInspeccion\PuntoInspeccionResource;
use App\Models\Cliente;
use App\Models\Instrumento;
use App\Models\Magnitud;
use App\Models\PuntoInspeccion;
use App\Models\User;
use Database\Seeders\CatalogosLaboratorioSeeder;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    $this->cliente = Cliente::factory()->create();
    $this->magnitud = Magnitud::factory()->create();
});

it('guarda serie y TAG en mayúsculas y sin espacios sobrantes', function () {
    $instrumento = Instrumento::factory()->create(['numero_serie' => '  ab-123 ', 'tag' => ' ']);

    expect($instrumento->numero_serie)->toBe('AB-123')
        ->and($instrumento->tag)->toBeNull();
});

it('registra un instrumento desde el formulario', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Recepcion)->create());

    Livewire::test(CreateInstrumento::class)
        ->fillForm([
            'cliente_id' => $this->cliente->id,
            'magnitud_id' => $this->magnitud->id,
            'descripcion' => 'Manómetro',
            'marca' => 'WIKA',
            'numero_serie' => 'sn-1',
            'rango' => '0 a 300 psi',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Instrumento::first()->numero_serie)->toBe('SN-1');
});

it('no repite la serie dentro del mismo cliente, aunque cambien mayúsculas', function () {
    Instrumento::factory()->create(['cliente_id' => $this->cliente->id, 'numero_serie' => 'SN-1']);
    $this->actingAs(User::factory()->conRol(RolSistema::Recepcion)->create());

    Livewire::test(CreateInstrumento::class)
        ->fillForm([
            'cliente_id' => $this->cliente->id,
            'magnitud_id' => $this->magnitud->id,
            'descripcion' => 'Manómetro',
            'numero_serie' => ' sn-1',
        ])
        ->call('create')
        ->assertHasFormErrors(['numero_serie']);

    // En otro cliente sí puede existir.
    expect(Instrumento::factory()->create(['numero_serie' => 'SN-1'])->exists)->toBeTrue();
});

it('no se borra un instrumento que ya pasó por el laboratorio, ni su cliente', function () {
    Mail::fake();
    $admin = User::factory()->conRol(RolSistema::Admin)->create();
    $instrumento = Instrumento::factory()->create(['cliente_id' => $this->cliente->id]);

    expect($admin->can('delete', $instrumento))->toBeTrue()
        ->and($this->cliente->estaEnUso())->toBeTrue();

    app(GuardarRecepcion::class)->crear($admin, ['cliente_id' => $this->cliente->id, 'items' => [['instrumento_id' => $instrumento->id]]]);

    expect($admin->can('delete', $instrumento->fresh()))->toBeFalse();
});

it('una cuenta del portal no entra a los instrumentos del laboratorio', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Cliente)->create(['cliente_id' => $this->cliente->id]));

    $this->get(InstrumentoResource::getUrl('index'))->assertForbidden();
});

it('los instrumentos se ven solo dentro del alcance', function () {
    $propio = Instrumento::factory()->create(['cliente_id' => $this->cliente->id]);
    $ajeno = Instrumento::factory()->create();
    $portal = User::factory()->conRol(RolSistema::Cliente)->create(['cliente_id' => $this->cliente->id]);

    expect(Instrumento::delAlcanceDe($portal)->pluck('id')->all())->toBe([$propio->id])
        ->and($ajeno->esDelAlcanceDe($portal))->toBeFalse();
});

it('los catálogos del laboratorio son solo para administradores', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Recepcion)->create());
    $this->get(MagnitudResource::getUrl('index'))->assertForbidden();

    $this->actingAs(User::factory()->conRol(RolSistema::Admin)->create());
    $this->get(MagnitudResource::getUrl('index'))->assertOk();
    $this->get(PuntoInspeccionResource::getUrl('index'))->assertOk();
});

it('la siembra de catálogos es idempotente y respeta lo editado', function () {
    $this->seed(CatalogosLaboratorioSeeder::class);
    PuntoInspeccion::where('nombre', 'Estuche')->update(['activo' => false]);
    $this->seed(CatalogosLaboratorioSeeder::class);

    expect(PuntoInspeccion::count())->toBe(count(CatalogosLaboratorioSeeder::PUNTOS))
        ->and(PuntoInspeccion::nombresActivos())->not->toContain('Estuche');
});

it('no se borra una magnitud con instrumentos', function () {
    Instrumento::factory()->create(['magnitud_id' => $this->magnitud->id]);

    expect(User::factory()->conRol(RolSistema::Admin)->create()->can('delete', $this->magnitud))->toBeFalse();
});
