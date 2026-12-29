<?php

use App\Enums\RolSistema;
use App\Models\Cliente;
use App\Models\User;
use App\Services\Certificados\Certificados;
use App\Services\Certificados\Etiquetas;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    Mail::fake();
    Storage::fake('local');
});

it('genera la etiqueta en PDF del tamaño exacto', function (string $tamano, float $ancho, float $alto) {
    ['certificado' => $certificado] = emitirCertificadoDePrueba();
    $contenido = app(Etiquetas::class)->contenido(collect([$certificado]), $tamano);

    // MediaBox en puntos (1 mm = 72 / 25,4 pt).
    preg_match('#/MediaBox \[([\d.]+) ([\d.]+) ([\d.]+) ([\d.]+)\]#', $contenido, $caja);

    expect(substr($contenido, 0, 4))->toBe('%PDF')
        ->and(round((float) $caja[3] * 25.4 / 72, 1))->toBe($ancho)
        ->and(round((float) $caja[4] * 25.4 / 72, 1))->toBe($alto);
})->with([
    'pequeña' => ['pequena', 40.0, 20.0],
    'mediana' => ['mediana', 50.0, 25.0],
    'grande' => ['grande', 70.0, 40.0],
]);

it('recepción imprime la etiqueta desde el panel', function () {
    ['certificado' => $certificado] = emitirCertificadoDePrueba();

    $this->actingAs(User::factory()->conRol(RolSistema::Recepcion)->create())
        ->get(route('filament.admin.certificados.etiqueta', [$certificado, 'mediana']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->get(route('filament.admin.certificados.pdf', $certificado))->assertOk()->assertDownload("{$certificado->numero}.pdf");
});

it('imprime todas las etiquetas de la orden', function () {
    ['certificado' => $certificado, 'orden' => $orden] = emitirCertificadoDePrueba();

    $this->actingAs(User::factory()->conRol(RolSistema::Recepcion)->create())
        ->get(route('filament.admin.ordenes.etiquetas', [$orden, 'grande']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

it('no imprime etiqueta de un certificado anulado ni tamaños desconocidos', function () {
    ['certificado' => $certificado, 'director' => $director] = emitirCertificadoDePrueba();
    app(Certificados::class)->anular($certificado, $director, 'Error');

    $this->actingAs($director)->get(route('filament.admin.certificados.etiqueta', [$certificado, 'mediana']))->assertNotFound();
    $this->get("/admin/certificados/{$certificado->id}/etiqueta/gigante")->assertNotFound();
});

it('una cuenta del portal no descarga certificados de otro cliente', function () {
    ['certificado' => $certificado] = emitirCertificadoDePrueba();
    $otro = User::factory()->conRol(RolSistema::Cliente)->create(['cliente_id' => Cliente::factory()->create()->id]);

    expect($otro->can('view', $certificado))->toBeFalse();
});

it('la etiqueta grande usa el logo de MetroLab en una sola tinta para impresoras térmicas', function () {
    expect(Certificados::archivoComoDatos(public_path('images/metrolab/metrolab-logo-mono.png')))
        ->toStartWith('data:image/png;base64,');
});
