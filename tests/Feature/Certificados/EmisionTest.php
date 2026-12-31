<?php

use App\Actions\Ordenes\GuardarRecepcion;
use App\Enums\EstadoCalibracion;
use App\Enums\EstadoCertificado;
use App\Enums\EstadoOrden;
use App\Enums\RolSistema;
use App\Models\Certificado;
use App\Models\Instrumento;
use App\Models\User;
use App\Services\Calibraciones\Calibraciones;
use App\Services\Certificados\Certificados;
use App\Services\Certificados\CodigosDeVerificacion;
use App\Services\Ordenes\FlujoDeEstados;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    Mail::fake();
    Storage::fake('local');
});

it('al aprobar emite el certificado numerado, con código, PDF guardado y su huella', function () {
    ['certificado' => $certificado, 'director' => $director, 'item' => $item] = emitirCertificadoDePrueba(['proxima' => today()->addMonths(6)->toDateString()]);

    expect($certificado->numero)->toBe('CERT-'.now()->year.'-00001')
        ->and($certificado->codigo_verificacion)->toMatch('/^VER-['.CodigosDeVerificacion::ALFABETO.']{5}$/')
        ->and($certificado->firmado_por)->toBe($director->id)
        ->and($certificado->estado)->toBe(EstadoCertificado::Emitido)
        ->and($certificado->vigente_hasta->toDateString())->toBe(today()->addMonths(6)->toDateString())
        ->and($certificado->instrumento_id)->toBe($item->instrumento_id)
        ->and($item->estado)->toBe(EstadoOrden::ListoParaEntrega);

    $pdf = Storage::disk('local')->get($certificado->archivo);
    expect(substr($pdf, 0, 4))->toBe('%PDF')
        ->and(hash('sha256', $pdf))->toBe($certificado->hash_sha256)
        ->and(app(Certificados::class)->integro($certificado))->toBeTrue();
});

it('estampa la firma de quien aprueba si la subió', function () {
    ['certificado' => $sinFirma, 'director' => $director] = emitirCertificadoDePrueba();
    $director->update(['firma' => UploadedFile::fake()->image('firma.png', 600, 200)->store('firmas', 'local')]);

    $conFirma = app(Certificados::class)->anular($sinFirma, $director->refresh(), 'Faltaba la firma', Certificados::EMITIR_DE_NUEVO);

    $disco = Storage::disk('local');
    $imagenes = fn (Certificado $certificado): int => substr_count((string) $disco->get($certificado->archivo), '/Subtype /Image');

    expect($imagenes($conFirma))->toBe($imagenes($sinFirma) + 1);
});

it('detecta si el archivo guardado fue alterado', function () {
    ['certificado' => $certificado] = emitirCertificadoDePrueba();
    Storage::disk('local')->put($certificado->archivo, 'otro contenido');

    expect(app(Certificados::class)->integro($certificado))->toBeFalse();
});

it('un certificado emitido no se modifica ni se borra', function () {
    ['certificado' => $certificado] = emitirCertificadoDePrueba();

    expect(fn () => $certificado->update(['vigente_hasta' => today()->addYears(5)]))->toThrow(LogicException::class);

    $certificado->refresh()->delete();
    expect(Certificado::query()->whereKey($certificado->id)->exists())->toBeTrue();

    $superadmin = User::factory()->conRol(RolSistema::SuperAdmin)->create();
    expect($superadmin->can('update', $certificado))->toBeFalse()
        ->and($superadmin->can('delete', $certificado))->toBeFalse();
});

it('la próxima calibración es opcional, pero posterior a la fecha de calibración', function () {
    ['certificado' => $certificado] = emitirCertificadoDePrueba(['proxima' => null]);
    expect($certificado->vigente_hasta)->toBeNull();

    $otra = emitirCertificadoDePrueba();
    $calibracion = app(Calibraciones::class)->iniciar(
        app(GuardarRecepcion::class)->crear(User::factory()->conRol(RolSistema::Recepcion)->create(), [
            'cliente_id' => $otra['orden']->cliente_id,
            'items' => [['instrumento_id' => Instrumento::factory()->create(['cliente_id' => $otra['orden']->cliente_id])->id]],
        ])->items()->first(),
        $otra['metrologo'],
    );

    expect(fn () => app(Calibraciones::class)->guardar($calibracion, $otra['metrologo'], ['proxima_calibracion' => today()->toDateString()]))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey('proxima_calibracion'));
});

it('sugiere la próxima calibración con el intervalo del equipo', function () {
    $instrumento = Instrumento::factory()->create(['intervalo_calibracion_meses' => 12]);
    $orden = app(GuardarRecepcion::class)->crear(User::factory()->conRol(RolSistema::Recepcion)->create(), [
        'cliente_id' => $instrumento->cliente_id,
        'items' => [['instrumento_id' => $instrumento->id]],
    ]);

    $calibracion = app(Calibraciones::class)->iniciar($orden->items()->first(), User::factory()->conRol(RolSistema::Metrologo)->create());

    expect($calibracion->proxima_calibracion->toDateString())->toBe(today()->addYear()->toDateString());
});

it('anular exige permiso y motivo', function () {
    ['certificado' => $certificado, 'metrologo' => $metrologo, 'director' => $director] = emitirCertificadoDePrueba();
    $servicio = app(Certificados::class);

    expect(fn () => $servicio->anular($certificado, $metrologo, 'Error'))->toThrow(ValidationException::class)
        ->and(fn () => $servicio->anular($certificado, $director, '  '))->toThrow(ValidationException::class)
        ->and($metrologo->can('anular', $certificado))->toBeFalse()
        ->and($director->can('anular', $certificado))->toBeTrue();
});

it('anulado para corregir: la calibración vuelve al metrólogo y el nuevo certificado reemplaza al anterior', function () {
    ['certificado' => $certificado, 'metrologo' => $metrologo, 'director' => $director, 'item' => $item] = emitirCertificadoDePrueba();

    app(Certificados::class)->anular($certificado, $director, 'Punto de 50 % mal digitado', Certificados::REABRIR_CALIBRACION);

    $calibracion = $certificado->calibracion->refresh();
    expect($certificado->refresh()->estado)->toBe(EstadoCertificado::Anulado)
        ->and($certificado->anulado_por)->toBe($director->id)
        ->and($calibracion->estado)->toBe(EstadoCalibracion::Devuelta)
        ->and($item->fresh()->estado)->toBe(EstadoOrden::EnCalibracion);

    $servicio = app(Calibraciones::class);
    $servicio->enviarARevision($calibracion, $metrologo);
    $nuevo = $servicio->aprobar($calibracion->refresh(), $director);

    expect($nuevo->reemplaza_a_id)->toBe($certificado->id)
        ->and($nuevo->numero)->not->toBe($certificado->numero)
        ->and($calibracion->refresh()->certificado->is($nuevo))->toBeTrue();
});

it('anulado y emitido de nuevo con los mismos datos', function () {
    ['certificado' => $certificado, 'director' => $director] = emitirCertificadoDePrueba();

    $nuevo = app(Certificados::class)->anular($certificado, $director, 'Nombre del cliente corregido', Certificados::EMITIR_DE_NUEVO);

    expect($nuevo->reemplaza_a_id)->toBe($certificado->id)
        ->and($nuevo->estado)->toBe(EstadoCertificado::Emitido)
        ->and($certificado->refresh()->reemplazadoPor->is($nuevo))->toBeTrue();
});

it('corregir el certificado de un equipo ya entregado no lo devuelve al laboratorio', function () {
    ['certificado' => $certificado, 'director' => $director, 'item' => $item] = emitirCertificadoDePrueba();
    app(FlujoDeEstados::class)->cambiar(collect([$item]), EstadoOrden::Entregado, $director);

    app(Certificados::class)->anular($certificado, $director, 'Error', Certificados::REABRIR_CALIBRACION);

    expect($item->fresh()->estado)->toBe(EstadoOrden::Entregado);
});

it('normaliza el código escrito a mano', function (string $escrito) {
    expect(Certificado::normalizarCodigo($escrito))->toBe('VER-7K4QM');
})->with(['VER-7K4QM', 'ver-7k4qm', '7k4qm', ' ver 7K4QM ']);

it('el certificado tiene a mano el logo de MetroLab en PNG, porque DomPDF no lee SVG con fuentes', function () {
    expect(Certificados::archivoComoDatos(public_path('images/metrolab/metrolab-logo.png')))
        ->toStartWith('data:image/png;base64,');
});
