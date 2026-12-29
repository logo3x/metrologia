<?php

use App\Enums\EstadoPatron;
use App\Enums\RolSistema;
use App\Filament\Resources\Patrones\Pages\ManagePatrones;
use App\Filament\Resources\Patrones\PatronResource;
use App\Mail\PatronesPorVencer;
use App\Models\Calibracion;
use App\Models\Patron;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
});

it('calcula el estado del patrón para una fecha', function () {
    $patron = Patron::factory()->create(['fecha_vencimiento' => '2027-03-31']);

    expect($patron->estadoEl(now()->parse('2027-01-01')))->toBe(EstadoPatron::Vigente)
        ->and($patron->estadoEl(now()->parse('2027-03-15')))->toBe(EstadoPatron::PorVencer)
        ->and($patron->estadoEl(now()->parse('2027-03-31')))->toBe(EstadoPatron::PorVencer)
        ->and($patron->estadoEl(now()->parse('2027-04-01')))->toBe(EstadoPatron::Vencido)
        ->and($patron->estadoEl(now()->parse('2027-04-01'))->usable())->toBeFalse();

    $patron->en_mantenimiento = true;
    expect($patron->estadoEl(now()->parse('2027-01-01')))->toBe(EstadoPatron::EnMantenimiento);
});

it('lista en atención solo los vencidos o por vencer activos', function () {
    $vencido = Patron::factory()->vencido()->create();
    $porVencer = Patron::factory()->porVencer()->create();
    Patron::factory()->create();
    Patron::factory()->vencido()->create(['activo' => false]);

    expect(Patron::query()->requierenAtencion()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$vencido->id, $porVencer->id])->sort()->values()->all());
});

it('el metrólogo consulta los patrones pero no los gestiona', function () {
    $metrologo = User::factory()->conRol(RolSistema::Metrologo)->create();
    $patron = Patron::factory()->create();

    expect($metrologo->can('viewAny', Patron::class))->toBeTrue()
        ->and($metrologo->can('create', Patron::class))->toBeFalse()
        ->and($metrologo->can('update', $patron))->toBeFalse()
        ->and(User::factory()->conRol(RolSistema::Recepcion)->create()->can('viewAny', Patron::class))->toBeFalse();

    $this->actingAs($metrologo)->get(PatronResource::getUrl('index'))->assertOk()->assertSee($patron->codigo);
});

it('no deja borrar un patrón usado en una calibración', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Admin)->create());
    $usado = Patron::factory()->create();
    Calibracion::factory()->create()->patrones()->attach($usado, ['vencimiento_al_usarlo' => $usado->fecha_vencimiento]);
    $libre = Patron::factory()->create();

    Livewire::test(ManagePatrones::class)
        ->assertActionHidden(TestAction::make(DeleteAction::class)->table($usado))
        ->assertActionVisible(TestAction::make(DeleteAction::class)->table($libre));
});

it('avisa por notificación y correo a quienes administran los patrones', function () {
    Mail::fake();
    config(['mail.default' => 'graph']);
    $director = User::factory()->conRol(RolSistema::DirectorTecnico)->create();
    $metrologo = User::factory()->conRol(RolSistema::Metrologo)->create();
    Patron::factory()->vencido()->create(['codigo' => 'PAT-901']);

    $this->artisan('patrones:avisar')->assertSuccessful();

    expect($director->notifications()->count())->toBe(1)
        ->and($metrologo->notifications()->count())->toBe(0);
    Mail::assertQueued(PatronesPorVencer::class, fn (PatronesPorVencer $correo) => $correo->hasTo($director->email));
    Mail::assertNotQueued(PatronesPorVencer::class, fn (PatronesPorVencer $correo) => $correo->hasTo($metrologo->email));
});

it('no avisa nada si todos los patrones están vigentes', function () {
    Mail::fake();
    Patron::factory()->create();

    $this->artisan('patrones:avisar')->expectsOutput('Todos los patrones están vigentes.')->assertSuccessful();

    Mail::assertNothingQueued();
});

it('el correo de patrones sale con el tema de MetroLab: tablas enmarcadas en todos los lados', function () {
    $patron = Patron::factory()->create(['fecha_vencimiento' => today()->addDays(10)]);

    $html = (new PatronesPorVencer([$patron->id]))->render();

    expect($html)->toContain($patron->codigo)
        ->toMatch('/<td[^>]*style="[^"]*border: 1px solid #cbd5e1/');
});
