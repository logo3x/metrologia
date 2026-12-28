<?php

use App\Actions\Ordenes\GuardarRecepcion;
use App\Enums\EstadoCalibracion;
use App\Enums\EstadoOrden;
use App\Enums\ResultadoCalibracion;
use App\Enums\RolSistema;
use App\Enums\TipoHojaCalculo;
use App\Models\Calibracion;
use App\Models\Cliente;
use App\Models\Instrumento;
use App\Models\Patron;
use App\Models\User;
use App\Services\Calibraciones\Calibraciones;
use App\Services\Calibraciones\HojaDeCalculo;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    Mail::fake();

    $this->metrologo = User::factory()->conRol(RolSistema::Metrologo)->create();
    $this->director = User::factory()->conRol(RolSistema::DirectorTecnico)->create();
    $cliente = Cliente::factory()->create();
    $instrumento = Instrumento::factory()->create(['cliente_id' => $cliente->id]);
    $this->orden = app(GuardarRecepcion::class)->crear(User::factory()->conRol(RolSistema::Recepcion)->create(), [
        'cliente_id' => $cliente->id,
        'items' => [['instrumento_id' => $instrumento->id]],
    ]);
    $this->item = $this->orden->items()->first();
    $this->patron = Patron::factory()->create(['magnitud_id' => $instrumento->magnitud_id]);
    $this->servicio = app(Calibraciones::class);
});

function datosCompletos(Patron $patron, array $extra = []): array
{
    return [
        'fecha_calibracion' => today()->toDateString(),
        'temperatura_ambiente' => '23,1',
        'humedad_relativa' => '48',
        'patrones' => [$patron->id],
        'resolucion' => '0,01',
        'incertidumbre_patron' => '0,02',
        'emp' => '0,5',
        'puntos' => [['referencia' => '10', 'lecturas' => ['10,02', '10,04', '10,00']]],
        'resultado' => ResultadoCalibracion::Conforme->value,
        ...$extra,
    ];
}

function calibracionEnRevision($test): Calibracion
{
    $calibracion = $test->servicio->iniciar($test->item, $test->metrologo);
    $test->servicio->guardar($calibracion, $test->metrologo, datosCompletos($test->patron));
    $test->servicio->enviarARevision($calibracion->refresh(), $test->metrologo);

    return $calibracion->refresh();
}

it('iniciar la calibración pone el instrumento en calibración a nombre del metrólogo', function () {
    $calibracion = $this->servicio->iniciar($this->item, $this->metrologo);

    expect($calibracion->estado)->toBe(EstadoCalibracion::Borrador)
        ->and($this->item->fresh()->estado)->toBe(EstadoOrden::EnCalibracion)
        ->and($this->item->fresh()->metrologo_id)->toBe($this->metrologo->id)
        ->and(fn () => $this->servicio->iniciar($this->item->fresh(), $this->metrologo))->toThrow(ValidationException::class);
});

it('calcula promedio, error y repetibilidad en el servidor', function () {
    $punto = Calibraciones::calcularPuntos([['referencia' => '10', 'lecturas' => ['10,02', '10,04', '10,00']]])[0];

    expect($punto['promedio'])->toBe(10.02)
        ->and($punto['error'])->toBe(0.02)
        ->and($punto['desviacion'])->toBe(0.02)
        ->and(Calibraciones::calcularPuntos([['referencia' => 5, 'lecturas' => [5.1]]])[0]['desviacion'])->toBeNull();
});

it('rechaza puntos sin referencia o sin lecturas', function () {
    expect(fn () => Calibraciones::calcularPuntos([['referencia' => '', 'lecturas' => ['1']]]))->toThrow(ValidationException::class)
        ->and(fn () => Calibraciones::calcularPuntos([['referencia' => '1', 'lecturas' => []]]))->toThrow(ValidationException::class);
});

it('bloquea los patrones vencidos, en mantenimiento o inactivos', function (Closure $estado) {
    $calibracion = $this->servicio->iniciar($this->item, $this->metrologo);
    $malo = Patron::factory()->create($estado());

    expect(fn () => $this->servicio->guardar($calibracion, $this->metrologo, datosCompletos($malo)))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey('patrones'));
})->with([
    'vencido' => [fn () => ['fecha_vencimiento' => now()->subDay()]],
    'en mantenimiento' => [fn () => ['en_mantenimiento' => true]],
    'inactivo' => [fn () => ['activo' => false]],
]);

it('acepta un patrón por vencer y guarda el vencimiento que tenía ese día', function () {
    $porVencer = Patron::factory()->porVencer()->create(['numero_certificado' => 'CERT-1']);
    $vencimientoOriginal = $porVencer->fecha_vencimiento->toDateString();
    $calibracion = $this->servicio->iniciar($this->item, $this->metrologo);

    $this->servicio->guardar($calibracion, $this->metrologo, datosCompletos($porVencer));
    $porVencer->update(['fecha_vencimiento' => now()->addYear(), 'numero_certificado' => 'CERT-2']);

    $pivote = $calibracion->patrones()->first()->pivot;
    expect(substr((string) $pivote->vencimiento_al_usarlo, 0, 10))->toBe($vencimientoOriginal)
        ->and($pivote->numero_certificado)->toBe('CERT-1');
});

it('solo el metrólogo de la calibración la modifica', function () {
    $calibracion = $this->servicio->iniciar($this->item, $this->metrologo);
    $otro = User::factory()->conRol(RolSistema::Metrologo)->create();

    expect(fn () => $this->servicio->guardar($calibracion, $otro, datosCompletos($this->patron)))->toThrow(ValidationException::class);
});

it('no se envía a revisión incompleta', function () {
    $calibracion = $this->servicio->iniciar($this->item, $this->metrologo);

    expect(fn () => $this->servicio->enviarARevision($calibracion, $this->metrologo))
        ->toThrow(fn (ValidationException $e) => expect(implode(' ', $e->errors()['calibracion']))->toContain('patrones'));
});

it('enviada a revisión pone el instrumento en revisión y ya no se modifica', function () {
    $calibracion = calibracionEnRevision($this);

    expect($calibracion->estado)->toBe(EstadoCalibracion::EnRevision)
        ->and($this->item->fresh()->estado)->toBe(EstadoOrden::EnRevision)
        ->and(fn () => $this->servicio->guardar($calibracion, $this->metrologo, datosCompletos($this->patron)))->toThrow(ValidationException::class);
});

it('quien calibró nunca aprueba lo suyo, aunque sea director o superadministrador', function (RolSistema $rol) {
    $this->metrologo = User::factory()->conRol($rol)->create();
    $calibracion = calibracionEnRevision($this);

    expect(fn () => $this->servicio->aprobar($calibracion, $this->metrologo))
        ->toThrow(ValidationException::class, 'Quien hizo la calibración no puede revisarla.')
        ->and($this->metrologo->can('revisar', $calibracion))->toBeFalse();
})->with([RolSistema::DirectorTecnico, RolSistema::SuperAdmin]);

it('un metrólogo sin permiso de aprobar no aprueba', function () {
    $calibracion = calibracionEnRevision($this);

    expect(fn () => $this->servicio->aprobar($calibracion, User::factory()->conRol(RolSistema::Metrologo)->create()))
        ->toThrow(ValidationException::class);
});

it('el director aprueba: queda listo para entrega con su nombre', function () {
    $calibracion = calibracionEnRevision($this);

    $this->servicio->aprobar($calibracion, $this->director);

    expect($calibracion->fresh())
        ->estado->toBe(EstadoCalibracion::Aprobada)
        ->aprobador_id->toBe($this->director->id)
        ->aprobada_at->not->toBeNull()
        ->and($this->item->fresh()->estado)->toBe(EstadoOrden::ListoParaEntrega)
        ->and($this->orden->fresh()->estado)->toBe(EstadoOrden::ListoParaEntrega);
});

it('el director devuelve con motivo; el cliente no ve el motivo técnico', function () {
    $calibracion = calibracionEnRevision($this);

    expect(fn () => $this->servicio->devolver($calibracion, $this->director, ' '))->toThrow(ValidationException::class);

    $this->servicio->devolver($calibracion, $this->director, 'Falta el punto de 50 psi');

    expect($calibracion->fresh()->estado)->toBe(EstadoCalibracion::Devuelta)
        ->and($this->item->fresh()->estado)->toBe(EstadoOrden::EnCalibracion)
        ->and($this->orden->historial()->where('comentario', 'like', '%50 psi%')->first()->publico)->toBeFalse();

    // Corregida, vuelve a revisión.
    $this->servicio->enviarARevision($calibracion->fresh(), $this->metrologo);
    expect($calibracion->fresh()->estado)->toBe(EstadoCalibracion::EnRevision);
});

it('al enviar a revisión vuelve a revisar los patrones', function () {
    $calibracion = $this->servicio->iniciar($this->item, $this->metrologo);
    $this->servicio->guardar($calibracion, $this->metrologo, datosCompletos($this->patron));
    $this->patron->update(['en_mantenimiento' => true]);

    expect(fn () => $this->servicio->enviarARevision($calibracion->refresh(), $this->metrologo))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey('patrones'));
});

it('no se inicia en una orden anulada', function () {
    $this->orden->update(['estado' => EstadoOrden::Anulada]);

    expect(fn () => $this->servicio->iniciar($this->item->fresh(), $this->metrologo))->toThrow(ValidationException::class);
});

it('al iniciar copia la hoja de la magnitud y la resolución del instrumento', function () {
    $this->item->instrumento->magnitud->update(['tipo_hoja' => TipoHojaCalculo::Histeresis, 'procedimiento' => 'PR-MET-002']);
    $this->item->instrumento->update(['resolucion' => '0,5 psi']);

    $calibracion = $this->servicio->iniciar($this->item->fresh(), $this->metrologo);

    expect($calibracion->fresh())
        ->tipo_hoja->toBe(TipoHojaCalculo::Histeresis)
        ->procedimiento->toBe('PR-MET-002')
        ->resolucion->toBe(0.5);
});

it('con EMP la conformidad la decide la regla de decisión', function () {
    $calibracion = $this->servicio->iniciar($this->item, $this->metrologo);

    // error 0,02 y U 0,032: con EMP 0,05 queda en zona de guarda.
    $this->servicio->guardar($calibracion, $this->metrologo, datosCompletos($this->patron, [
        'emp' => '0,05',
        'resultado' => ResultadoCalibracion::Conforme->value,
    ]));

    expect($calibracion->fresh())
        ->resultado->toBe(ResultadoCalibracion::NoConforme)
        ->puntos->{0}->conformidad->toBe(HojaDeCalculo::ZONA_DE_GUARDA)
        ->puntos->{0}->incertidumbre->toBe(0.032);
});

it('sin EMP no deja declarar conformidad', function () {
    $calibracion = $this->servicio->iniciar($this->item, $this->metrologo);

    expect(fn () => $this->servicio->guardar($calibracion, $this->metrologo, datosCompletos($this->patron, ['emp' => null])))
        ->toThrow(ValidationException::class);

    $this->servicio->guardar($calibracion, $this->metrologo, datosCompletos($this->patron, ['emp' => null, 'resultado' => ResultadoCalibracion::NoAplica->value]));

    expect($calibracion->fresh()->resultado)->toBe(ResultadoCalibracion::NoAplica);
});
