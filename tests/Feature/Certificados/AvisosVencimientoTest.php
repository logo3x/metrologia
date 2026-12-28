<?php

use App\Enums\RolSistema;
use App\Mail\VencimientoDeCalibracion;
use App\Models\AvisoVencimiento;
use App\Models\Certificado;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    Mail::fake();
    config(['mail.default' => 'graph', 'laboratorio.avisos_vencimiento' => [30, 15, 0]]);
});

function certificadoQueVenceEn(int $dias, array $cliente = []): Certificado
{
    $certificado = Certificado::factory()->venceEn($dias)->create();
    $certificado->cliente->update(['email' => $cliente['email'] ?? fake()->unique()->safeEmail()]);

    return $certificado;
}

it('avisa al cliente 30 días antes y no repite el aviso', function () {
    $certificado = certificadoQueVenceEn(30);

    $this->artisan('certificados:avisar-vencimientos')->assertSuccessful();
    $this->artisan('certificados:avisar-vencimientos')->expectsOutput('No hay equipos que avisar hoy.');

    Mail::assertQueuedCount(1);
    Mail::assertQueued(VencimientoDeCalibracion::class, fn ($correo) => $correo->hasTo($certificado->cliente->email)
        && $correo->certificadoIds === [$certificado->id]);
    expect(AvisoVencimiento::query()->where('certificado_id', $certificado->id)->pluck('dias')->all())->toBe([30]);
});

it('vuelve a avisar a los 15 días y el día del vencimiento', function () {
    $certificado = certificadoQueVenceEn(30);
    $this->artisan('certificados:avisar-vencimientos');

    $this->travel(15)->days();
    $this->artisan('certificados:avisar-vencimientos');

    $this->travel(15)->days();
    $this->artisan('certificados:avisar-vencimientos');

    Mail::assertQueuedCount(3);
    expect(AvisoVencimiento::query()->where('certificado_id', $certificado->id)->orderByDesc('dias')->pluck('dias')->all())->toBe([30, 15, 0]);
});

it('si se pasó el umbral de 30 días, envía solo el de 15 y marca ambos', function () {
    $certificado = certificadoQueVenceEn(10);

    $this->artisan('certificados:avisar-vencimientos');

    Mail::assertQueuedCount(1);
    expect(AvisoVencimiento::query()->where('certificado_id', $certificado->id)->orderByDesc('dias')->pluck('dias')->all())->toBe([30, 15]);
});

it('agrupa en un solo correo los equipos del mismo destinatario', function () {
    $primero = certificadoQueVenceEn(20, ['email' => 'calidad@cliente.co']);
    $segundo = Certificado::factory()->venceEn(5)->create(['cliente_id' => $primero->cliente_id]);
    $segundo->calibracion->item->orden->update(['cliente_id' => $primero->cliente_id]);

    $this->artisan('certificados:avisar-vencimientos');

    Mail::assertQueuedCount(1);
    Mail::assertQueued(VencimientoDeCalibracion::class, fn ($correo) => $correo->hasTo('calidad@cliente.co')
        && collect($correo->certificadoIds)->sort()->values()->all() === collect([$primero->id, $segundo->id])->sort()->values()->all());
});

it('no avisa de certificados anulados, reemplazados por una calibración nueva ni de equipos inactivos', function () {
    Certificado::factory()->venceEn(10)->anulado()->create();

    $viejo = certificadoQueVenceEn(10);
    Certificado::factory()->venceEn(365)->create([
        'instrumento_id' => $viejo->instrumento_id,
        'cliente_id' => $viejo->cliente_id,
    ]);

    $inactivo = certificadoQueVenceEn(10);
    $inactivo->instrumento->update(['activo' => false]);

    Certificado::factory()->create(['vigente_hasta' => null]);
    certificadoQueVenceEn(-90);

    $this->artisan('certificados:avisar-vencimientos')->expectsOutput('No hay equipos que avisar hoy.');

    Mail::assertNothingQueued();
});

it('avisa también al personal de recepción y administración en el panel', function () {
    $recepcion = User::factory()->conRol(RolSistema::Recepcion)->create();
    $metrologo = User::factory()->conRol(RolSistema::Metrologo)->create();
    certificadoQueVenceEn(-2);

    $this->artisan('certificados:avisar-vencimientos');

    expect($recepcion->notifications()->count())->toBe(1)
        ->and($recepcion->notifications()->first()->data['title'])->toContain('1 vencidos')
        ->and($metrologo->notifications()->count())->toBe(0);
});

it('sin correo saliente igual deja constancia y avisa en el panel', function () {
    config(['mail.default' => 'array']);
    $admin = User::factory()->conRol(RolSistema::Admin)->create();
    certificadoQueVenceEn(15);

    $this->artisan('certificados:avisar-vencimientos');

    Mail::assertNothingQueued();
    expect(AvisoVencimiento::query()->count())->toBe(2)
        ->and($admin->notifications()->count())->toBe(1);
});

it('el correo lista los equipos con los días que faltan', function () {
    $certificado = certificadoQueVenceEn(12);

    $html = (new VencimientoDeCalibracion([$certificado->id]))->render();

    expect($html)->toContain($certificado->numero)
        ->toContain('Faltan 12 días')
        ->toContain($certificado->instrumento->descripcion);
});
