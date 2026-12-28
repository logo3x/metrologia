<?php

use App\Actions\Ordenes\GuardarRecepcion;
use App\Enums\EstadoCalibracion;
use App\Enums\RolSistema;
use App\Filament\Resources\Calibraciones\CalibracionResource;
use App\Filament\Resources\Calibraciones\Pages\EditCalibracion;
use App\Filament\Resources\Calibraciones\Pages\ListCalibraciones;
use App\Filament\Resources\Calibraciones\Pages\ViewCalibracion;
use App\Models\Calibracion;
use App\Models\Cliente;
use App\Models\Instrumento;
use App\Models\Patron;
use App\Models\User;
use App\Services\Calibraciones\Calibraciones;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    Mail::fake();
    Storage::fake('local');

    $this->metrologo = User::factory()->conRol(RolSistema::Metrologo)->create();
    $this->director = User::factory()->conRol(RolSistema::DirectorTecnico)->create();
    $cliente = Cliente::factory()->create();
    $instrumento = Instrumento::factory()->create(['cliente_id' => $cliente->id]);
    $this->orden = app(GuardarRecepcion::class)->crear(User::factory()->conRol(RolSistema::Recepcion)->create(), [
        'cliente_id' => $cliente->id,
        'items' => [['instrumento_id' => $instrumento->id]],
    ]);
    $this->item = $this->orden->items()->first();
    $this->patron = Patron::factory()->create();
});

it('el metrólogo inicia la calibración desde el listado', function () {
    $this->actingAs($this->metrologo);

    Livewire::test(ListCalibraciones::class)
        ->callAction('iniciar', ['item' => $this->item->id])
        ->assertHasNoActionErrors();

    $calibracion = Calibracion::sole();
    expect($calibracion->metrologo_id)->toBe($this->metrologo->id);
    $this->get(CalibracionResource::getUrl('edit', ['record' => $calibracion]))->assertOk();
});

it('recepción no entra a las calibraciones', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Recepcion)->create())
        ->get(CalibracionResource::getUrl('index'))
        ->assertForbidden();
});

it('registra los datos y la envía a revisión desde la pantalla', function () {
    $this->actingAs($this->metrologo);
    $calibracion = app(Calibraciones::class)->iniciar($this->item, $this->metrologo);

    Livewire::test(EditCalibracion::class, ['record' => $calibracion->getRouteKey()])
        ->fillForm([
            'fecha_calibracion' => today()->toDateString(),
            'temperatura_ambiente' => 23,
            'humedad_relativa' => 50,
            'unidad' => 'psi',
            'patrones' => [$this->patron->id],
            'resolucion' => 0.1,
            'incertidumbre_patron' => 0.05,
            'emp' => 1,
            'puntos' => [['referencia' => 100, 'lecturas' => [['valor' => 100.2], ['valor' => 100.4]]]],
            'resultado' => 'conforme',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->callAction('enviarRevision');

    expect($calibracion->fresh())
        ->estado->toBe(EstadoCalibracion::EnRevision)
        ->puntos->{0}->promedio->toBe(100.3);
});

it('muestra el error del servicio en el formulario', function () {
    $this->actingAs($this->metrologo);
    $calibracion = app(Calibraciones::class)->iniciar($this->item, $this->metrologo);
    $vencido = Patron::factory()->vencido()->create();

    Livewire::test(EditCalibracion::class, ['record' => $calibracion->getRouteKey()])
        ->fillForm(['patrones' => [$vencido->id]])
        ->call('save')
        ->assertHasFormErrors(['patrones']);
});

it('solo un revisor distinto al metrólogo ve aprobar y devolver', function () {
    $servicio = app(Calibraciones::class);
    $calibracion = $servicio->iniciar($this->item, $this->metrologo);
    $servicio->guardar($calibracion, $this->metrologo, [
        'fecha_calibracion' => today()->toDateString(),
        'temperatura_ambiente' => 23,
        'humedad_relativa' => 50,
        'patrones' => [$this->patron->id],
        'puntos' => [['referencia' => 1, 'lecturas' => [1]]],
        'resultado' => 'no_aplica',
    ]);
    $servicio->enviarARevision($calibracion->refresh(), $this->metrologo);

    $this->actingAs($this->metrologo);
    Livewire::test(ViewCalibracion::class, ['record' => $calibracion->getRouteKey()])
        ->assertActionHidden('aprobar')
        ->assertActionHidden('devolver');

    $this->actingAs($this->director);
    Livewire::test(ViewCalibracion::class, ['record' => $calibracion->getRouteKey()])
        ->assertActionVisible('devolver')
        ->callAction('aprobar');

    expect($calibracion->fresh()->estado)->toBe(EstadoCalibracion::Aprobada);
});

it('la ficha muestra los parámetros de la hoja de cálculo', function () {
    $servicio = app(Calibraciones::class);
    $calibracion = $servicio->iniciar($this->item, $this->metrologo);
    $servicio->guardar($calibracion, $this->metrologo, [
        'fecha_calibracion' => today()->toDateString(),
        'temperatura_ambiente' => '23,5',
        'humedad_relativa' => 50,
        'patrones' => [$this->patron->id],
        'resolucion' => '0,25',
        'incertidumbre_patron' => '0,075',
        'emp' => '3,5',
        'puntos' => [['referencia' => 1, 'lecturas' => [1]]],
        'resultado' => null,
    ]);

    $this->actingAs($this->metrologo);
    Livewire::test(ViewCalibracion::class, ['record' => $calibracion->getRouteKey()])
        ->assertSee(['23,5', '0,25', '0,075', '3,5']);
});

it('descarga la hoja de cálculo solo para el personal del laboratorio', function () {
    $calibracion = Calibracion::factory()->create(['item_orden_id' => $this->item->id, 'hoja_calculo' => 'calibraciones/hoja.xlsx']);
    Storage::disk('local')->put('calibraciones/hoja.xlsx', UploadedFile::fake()->create('hoja.xlsx', 5)->getContent());

    $this->actingAs($this->director)
        ->get(route('filament.admin.calibraciones.hoja', $calibracion))
        ->assertOk()
        ->assertDownload("hoja-{$this->orden->codigo}-{$calibracion->id}.xlsx");

    $portal = User::factory()->create(['cliente_id' => $this->orden->cliente_id]);
    $this->actingAs($portal)->get(route('filament.admin.calibraciones.hoja', $calibracion))->assertForbidden();
});
