<?php

use App\Models\Certificado;
use App\Services\Certificados\Certificados;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    $this->withoutVite();
    Mail::fake();
    Storage::fake('local');
    RateLimiter::clear('verificacion');
});

it('muestra el formulario de verificación sin login', function () {
    $this->get(route('verificacion'))->assertOk()->assertSee('Verificar un certificado');
    $this->get('/verificar')->assertRedirect('/v');
});

it('el código escrito a mano lleva a la página del certificado', function () {
    $this->post(route('verificacion.consultar'), ['codigo' => 'ver 7k4qm'])
        ->assertRedirect(route('verificacion.ver', 'VER-7K4QM'));
});

it('un certificado vigente muestra el sello y los datos del equipo', function () {
    ['certificado' => $certificado] = emitirCertificadoDePrueba(['instrumento' => ['numero_serie' => 'SN-123', 'tag' => 'PI-101', 'marca' => 'WIKA']]);

    $codigoSinPrefijo = strtolower(substr($certificado->codigo_verificacion, 4));

    $this->get(route('verificacion.ver', $codigoSinPrefijo))
        ->assertOk()
        ->assertSee('VIGENTE')
        ->assertSee($certificado->numero)
        ->assertSee('SN-123')
        ->assertSee('PI-101')
        ->assertSee('WIKA')
        ->assertSee($certificado->hash_sha256);
});

it('un certificado con la próxima calibración pasada se muestra vencido', function () {
    $certificado = Certificado::factory()->venceEn(-5)->create();

    $this->get(route('verificacion.ver', $certificado->codigo_verificacion))->assertOk()->assertSee('VENCIDO');
});

it('un certificado anulado lo dice, enlaza el que lo reemplaza y no entrega el PDF', function () {
    ['certificado' => $certificado, 'director' => $director] = emitirCertificadoDePrueba();
    $nuevo = app(Certificados::class)->anular($certificado, $director, 'Error', Certificados::EMITIR_DE_NUEVO);

    $this->get(route('verificacion.ver', $certificado->codigo_verificacion))
        ->assertOk()
        ->assertSee('ANULADO')
        ->assertSee($nuevo->numero)
        ->assertDontSee(route('verificacion.pdf', $certificado->codigo_verificacion));

    $this->get(route('verificacion.pdf', $certificado->codigo_verificacion))->assertNotFound();
});

it('entrega la copia del PDF emitido', function () {
    ['certificado' => $certificado] = emitirCertificadoDePrueba();

    $respuesta = $this->get(route('verificacion.pdf', $certificado->codigo_verificacion))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect(hash('sha256', $respuesta->streamedContent()))->toBe($certificado->hash_sha256);
});

it('un código inexistente avisa que el documento podría no ser auténtico', function () {
    $this->get(route('verificacion.ver', 'VER-22222'))->assertNotFound()->assertSee('No existe un certificado con ese código');
});

it('limita las consultas para que no se recorran los códigos', function () {
    foreach (range(1, 30) as $intento) {
        $this->get(route('verificacion.ver', 'VER-2222'.$intento % 9));
    }

    $this->get(route('verificacion.ver', 'VER-33333'))->assertTooManyRequests();
});
