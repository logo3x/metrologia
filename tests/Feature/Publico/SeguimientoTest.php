<?php

use App\Actions\Ordenes\GuardarRecepcion;
use App\Enums\EstadoOrden;
use App\Enums\RolSistema;
use App\Http\Controllers\Publico\SeguimientoController;
use App\Models\Cliente;
use App\Models\Instrumento;
use App\Models\OrdenTrabajo;
use App\Models\User;
use App\Services\Ordenes\FlujoDeEstados;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    $this->withoutVite();
    Mail::fake();
    Storage::fake('local');
    RateLimiter::clear('seguimiento');

    $this->recepcion = User::factory()->conRol(RolSistema::Recepcion)->create();
    $this->cliente = Cliente::factory()->create(['numero_documento' => '900123456', 'email' => 'compras@cliente.co']);
    $this->instrumento = Instrumento::factory()->create(['cliente_id' => $this->cliente->id]);
    $this->orden = app(GuardarRecepcion::class)->crear($this->recepcion, [
        'cliente_id' => $this->cliente->id,
        'items' => [['instrumento_id' => $this->instrumento->id]],
    ]);
});

function abrirOrden($test, OrdenTrabajo $orden): void
{
    $test->withSession([SeguimientoController::SESION => [$orden->codigo]]);
}

it('muestra el formulario de consulta sin login', function () {
    $this->get('/')->assertRedirect(route('seguimiento'));
    $this->get(route('seguimiento'))->assertOk()->assertSee('Consultar');
});

it('abre la orden con el código y el NIT, con o sin dígito, o el correo', function (string $dato) {
    $dato = str_replace('{dv}', (string) $this->cliente->digito_verificacion, $dato);

    $this->post(route('seguimiento.consultar'), ['codigo' => strtolower($this->orden->codigo), 'dato' => $dato])
        ->assertRedirect(route('seguimiento.orden', $this->orden->codigo))
        ->assertSessionHas(SeguimientoController::SESION, [$this->orden->codigo]);
})->with(['NIT sin dígito' => '900123456', 'NIT con dígito y guion' => '900.123.456-{dv}', 'correo' => 'COMPRAS@cliente.co']);

it('responde igual si el documento no coincide o la orden no existe', function (string $codigo, string $dato) {
    $codigo = $codigo === 'real' ? $this->orden->codigo : $codigo;

    $this->from(route('seguimiento'))
        ->post(route('seguimiento.consultar'), ['codigo' => $codigo, 'dato' => $dato])
        ->assertRedirect(route('seguimiento'))
        ->assertSessionHasErrors(['codigo' => 'No encontramos una orden con esos datos. Revise el código y el documento o correo.'])
        ->assertSessionMissing(SeguimientoController::SESION);
})->with([
    'documento ajeno' => ['real', '800999111'],
    'correo ajeno' => ['real', 'otro@cliente.co'],
    'orden inexistente' => ['MET-2026-99999', '900123456'],
]);

it('limita los intentos de consulta', function () {
    foreach (range(1, 10) as $intento) {
        $this->post(route('seguimiento.consultar'), ['codigo' => 'MET-2026-00000', 'dato' => '1']);
    }

    $this->post(route('seguimiento.consultar'), ['codigo' => $this->orden->codigo, 'dato' => '900123456'])->assertTooManyRequests();
});

it('sin consultar antes, la orden manda al formulario', function () {
    $this->get(route('seguimiento.orden', $this->orden->codigo))->assertRedirect(route('seguimiento'));
});

it('muestra la línea de tiempo y oculta los comentarios internos', function () {
    $flujo = app(FlujoDeEstados::class);
    $item = $this->orden->items()->first();
    $flujo->cambiar(collect([$item]), EstadoOrden::EnEvaluacion, $this->recepcion, 'Revisión visual lista');
    $flujo->porCalibracion($item->fresh(), EstadoOrden::EnCalibracion, $this->recepcion, 'Nota interna del director', publico: false);

    abrirOrden($this, $this->orden);

    $this->get(route('seguimiento.orden', $this->orden->codigo))
        ->assertOk()
        ->assertSee($this->orden->codigo)
        ->assertSee($this->instrumento->numero_serie)
        ->assertSee('Revisión visual lista')
        ->assertDontSee('Nota interna del director');
});

it('avisa cuando la orden está anulada', function () {
    app(FlujoDeEstados::class)->anular($this->orden, User::factory()->conRol(RolSistema::Admin)->create(), 'El cliente retiró los equipos');
    abrirOrden($this, $this->orden);

    $this->get(route('seguimiento.orden', $this->orden->codigo))->assertOk()->assertSee('anulada');
});

it('sirve las fotos solo con firma válida y la orden abierta en la sesión', function () {
    $ruta = UploadedFile::fake()->image('foto.jpg', 1200, 900)->store('recepcion', 'local');
    $item = $this->orden->items()->first();
    $item->update(['fotos' => [$ruta]]);
    $firmada = URL::temporarySignedRoute('seguimiento.foto', now()->addMinutes(30), ['codigo' => $this->orden->codigo, 'item' => $item->id, 'indice' => 0]);

    $this->get($firmada)->assertNotFound();
    $this->get(route('seguimiento.foto', ['codigo' => $this->orden->codigo, 'item' => $item->id, 'indice' => 0]))->assertForbidden();

    abrirOrden($this, $this->orden);
    $this->get($firmada)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
});

it('enlaza el certificado de cada instrumento cuando ya está emitido', function () {
    ['certificado' => $certificado, 'orden' => $orden] = emitirCertificadoDePrueba();
    abrirOrden($this, $orden);

    $this->get(route('seguimiento.orden', $orden->codigo))
        ->assertOk()
        ->assertSee("Certificado {$certificado->numero} listo")
        ->assertSee(route('verificacion.ver', $certificado->codigo_verificacion));
});
