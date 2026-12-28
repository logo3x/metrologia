<?php

use App\Actions\Ordenes\GuardarRecepcion;
use App\Enums\EstadoCalibracion;
use App\Enums\RolSistema;
use App\Models\Calibracion;
use App\Models\Cliente;
use App\Models\Instrumento;
use App\Models\Patron;
use App\Models\SincronizacionCampo;
use App\Models\User;
use App\Services\Calibraciones\Calibraciones;
use App\Services\Campo\TrabajoDeCampo;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    Mail::fake();

    $this->metrologo = User::factory()->conRol(RolSistema::Metrologo)->create();
    $cliente = Cliente::factory()->create();
    $instrumento = Instrumento::factory()->create(['cliente_id' => $cliente->id]);
    $this->orden = app(GuardarRecepcion::class)->crear(User::factory()->conRol(RolSistema::Recepcion)->create(), [
        'cliente_id' => $cliente->id,
        'items' => [['instrumento_id' => $instrumento->id]],
    ]);
    $this->item = $this->orden->items()->first();
    $this->item->update(['metrologo_id' => $this->metrologo->id]);
    $this->patron = Patron::factory()->create(['magnitud_id' => $instrumento->magnitud_id]);
    $this->campo = app(TrabajoDeCampo::class);
});

function capturaDeCampo(int $itemId, int $patronId, array $extra = []): array
{
    return [
        'uuid' => (string) Str::uuid(),
        'item_id' => $itemId,
        'version' => null,
        'capturado_at' => now()->subHour()->toIso8601String(),
        'datos' => [
            'fecha_calibracion' => today()->toDateString(),
            'temperatura_ambiente' => '22,5',
            'humedad_relativa' => '55',
            'patrones' => [$patronId],
            'resolucion' => '0,01',
            'incertidumbre_patron' => '0,02',
            'emp' => '0,5',
            'puntos' => [['referencia' => '10', 'lecturas' => ['10,01', '10,03', '10,02']]],
            'resultado' => null,
        ],
        ...$extra,
    ];
}

it('descarga solo el trabajo del metrólogo con el token para sincronizar', function () {
    $otro = User::factory()->conRol(RolSistema::Metrologo)->create();

    $this->actingAs($this->metrologo)->getJson(route('filament.admin.campo.datos'))
        ->assertOk()
        ->assertJsonPath('items.0.id', $this->item->id)
        ->assertJsonPath('items.0.calibracion', null)
        ->assertJsonPath('patrones.0.id', $this->patron->id)
        ->assertJsonStructure(['token', 'usuario', 'generado_at']);

    expect($this->campo->paraDescargar($otro)['items'])->toBe([]);
});

it('aplica una captura nueva calculando la hoja en el servidor', function () {
    $resultado = $this->campo->aplicar($this->metrologo, capturaDeCampo($this->item->id, $this->patron->id));
    $calibracion = Calibracion::query()->sole();

    expect($resultado['estado'])->toBe(TrabajoDeCampo::APLICADA)
        ->and($calibracion->sincronizada_campo)->toBeTrue()
        ->and($calibracion->estado)->toBe(EstadoCalibracion::Borrador)
        ->and($calibracion->resultado?->value)->toBe('conforme')
        ->and($calibracion->puntos[0]['incertidumbre'])->toBeGreaterThan(0)
        ->and(SincronizacionCampo::query()->count())->toBe(1);
});

it('reenviar la misma captura no la aplica dos veces', function () {
    $captura = capturaDeCampo($this->item->id, $this->patron->id);

    $this->campo->aplicar($this->metrologo, $captura);
    $repetida = $this->campo->aplicar($this->metrologo, $captura);

    expect($repetida['estado'])->toBe(TrabajoDeCampo::YA_APLICADA)
        ->and(Calibracion::query()->count())->toBe(1)
        ->and(SincronizacionCampo::query()->count())->toBe(1);
});

it('detecta el conflicto si la calibración cambió en el servidor y permite sobrescribir', function () {
    $calibracion = app(Calibraciones::class)->iniciar($this->item, $this->metrologo);
    $calibracion->forceFill(['hoja_calculo' => 'calibraciones/hoja.xlsx'])->save();
    $versionVieja = $calibracion->updated_at->getTimestamp() - 60;

    $conflicto = $this->campo->aplicar($this->metrologo, capturaDeCampo($this->item->id, $this->patron->id, ['version' => $versionVieja]));
    $sobrescrita = $this->campo->aplicar($this->metrologo, capturaDeCampo($this->item->id, $this->patron->id, ['version' => $versionVieja, 'sobrescribir' => true]));

    expect($conflicto['estado'])->toBe(TrabajoDeCampo::CONFLICTO)
        ->and($sobrescrita['estado'])->toBe(TrabajoDeCampo::APLICADA)
        ->and($calibracion->fresh()->hoja_calculo)->toBe('calibraciones/hoja.xlsx')
        ->and($calibracion->fresh()->temperatura_ambiente)->toEqual(22.5);
});

it('rechaza capturas inválidas sin dejar rastro', function () {
    $sinPuntos = capturaDeCampo($this->item->id, $this->patron->id);
    $sinPuntos['datos']['puntos'] = [['referencia' => '10', 'lecturas' => []]];

    $rechazada = $this->campo->aplicar($this->metrologo, $sinPuntos);
    $incompleta = $this->campo->aplicar($this->metrologo, ['uuid' => 'x', 'datos' => []]);

    expect($rechazada['estado'])->toBe(TrabajoDeCampo::RECHAZADA)
        ->and($incompleta['estado'])->toBe(TrabajoDeCampo::RECHAZADA)
        ->and(Calibracion::query()->count())->toBe(0)
        ->and(SincronizacionCampo::query()->count())->toBe(0);
});

it('sincroniza por HTTP y responde cada captura', function () {
    $this->actingAs($this->metrologo)
        ->postJson(route('filament.admin.campo.sincronizar'), ['capturas' => [capturaDeCampo($this->item->id, $this->patron->id)]])
        ->assertOk()
        ->assertJsonPath('resultados.0.estado', TrabajoDeCampo::APLICADA);
});

it('solo quien registra calibraciones usa el modo campo y sin sesión responde 401', function () {
    $recepcion = User::factory()->conRol(RolSistema::Recepcion)->create();

    $this->getJson(route('filament.admin.campo.datos'))->assertUnauthorized();
    $this->actingAs($recepcion)->get(route('filament.admin.campo'))->assertForbidden();
    $this->actingAs($this->metrologo)->get(route('filament.admin.campo'))->assertOk()->assertSee('campo-sw.js', false);
});
