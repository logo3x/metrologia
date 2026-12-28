<?php

use App\Enums\RolSistema;
use App\Filament\Resources\EnlacesCortos\EnlaceCortoResource;
use App\Filament\Resources\EnlacesCortos\Pages\ManageEnlacesCortos;
use App\Models\EnlaceCorto;
use App\Models\OrdenTrabajo;
use App\Models\User;
use App\Services\Certificados\CodigosDeVerificacion;
use App\Services\EnlacesCortos\EnlacesCortos;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    $this->enlaces = app(EnlacesCortos::class);
});

it('la base corta sale de LAB_URL_CORTA o de APP_URL, sin esquema', function (?string $configurada, string $esperada) {
    config(['laboratorio.url_corta' => $configurada, 'app.url' => 'https://metrologia.sytes.net/']);

    expect(EnlacesCortos::base())->toBe($esperada)
        ->and(EnlacesCortos::verificacion())->toBe("{$esperada}/v");
})->with([
    'sin configurar' => [null, 'metrologia.sytes.net'],
    'configurada' => ['https://lab.co/', 'lab.co'],
    'con la ruta antigua /v' => ['lab.co/v', 'lab.co'],
]);

it('crea un enlace con código sin caracteres que se confunden y redirige contando la visita', function () {
    $enlace = $this->enlaces->crear('https://www.confipetrol.com/servicios', 'Folleto');

    expect($enlace->codigo)->toHaveLength(EnlacesCortos::LARGO_CODIGO)
        ->and(str_split($enlace->codigo))->each(fn ($letra) => $letra->toBeIn(str_split(CodigosDeVerificacion::ALFABETO)));

    $this->get('/e/'.strtolower($enlace->codigo))->assertRedirect('https://www.confipetrol.com/servicios');
    $this->get('/e/'.$enlace->codigo)->assertRedirect();

    expect($enlace->fresh())->visitas->toBe(2)->ultima_visita_at->not->toBeNull();
});

it('un enlace inactivo, vencido o inexistente dice que no está disponible', function (Closure $estado) {
    $enlace = EnlaceCorto::factory()->create(['codigo' => 'AFICHE']);
    $estado($enlace);

    $this->get('/e/AFICHE')->assertNotFound()->assertSee('Este enlace no está disponible');

    expect($enlace->fresh()->visitas)->toBe(0);
})->with([
    'inactivo' => [fn (EnlaceCorto $e) => $e->update(['activo' => false])],
    'vencido' => [fn (EnlaceCorto $e) => $e->update(['vence_at' => now()->subMinute()])],
    'inexistente' => [fn (EnlaceCorto $e) => $e->update(['codigo' => 'OTRO'])],
]);

it('valida el destino y el código propio', function () {
    expect(fn () => $this->enlaces->crear('javascript:alert(1)'))->toThrow(ValidationException::class)
        ->and(fn () => $this->enlaces->crear('https://lab.co', codigo: 'con espacio'))->toThrow(ValidationException::class);

    $this->enlaces->crear('https://lab.co', codigo: 'feria-2026');

    expect(EnlaceCorto::query()->where('codigo', 'FERIA-2026')->exists())->toBeTrue()
        ->and(fn () => $this->enlaces->crear('https://lab.co/otro', codigo: 'Feria-2026'))->toThrow(ValidationException::class);
});

it('el enlace del sistema para un registro se crea una sola vez', function () {
    $orden = OrdenTrabajo::factory()->create();

    $primero = $this->enlaces->para($orden, 'https://lab.co/seguimiento');
    $segundo = $this->enlaces->para($orden, 'https://lab.co/seguimiento');

    expect($segundo->is($primero))->toBeTrue()
        ->and(User::factory()->conRol(RolSistema::Admin)->create()->can('delete', $primero))->toBeFalse();
});

it('/s/{código} abre el seguimiento con el código puesto', function () {
    $this->get('/s/met-2026-00001')->assertRedirect(route('seguimiento', ['codigo' => 'MET-2026-00001']));
});

it('administración crea enlaces desde el panel y recepción no entra', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Admin)->create());

    Livewire::test(ManageEnlacesCortos::class)
        ->callAction('create', ['destino' => 'https://www.confipetrol.com', 'titulo' => 'Sitio', 'codigo' => 'web'])
        ->assertHasNoActionErrors();

    expect(EnlaceCorto::query()->where('codigo', 'WEB')->first())->creado_por->toBe(auth()->id());

    Livewire::test(ManageEnlacesCortos::class)
        ->callAction('create', ['destino' => 'ftp://archivo'])
        ->assertHasActionErrors(['destino']);

    $this->actingAs(User::factory()->conRol(RolSistema::Recepcion)->create());
    $this->get(EnlaceCortoResource::getUrl('index'))->assertForbidden();
});
