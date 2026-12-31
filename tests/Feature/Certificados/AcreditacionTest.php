<?php

use App\Enums\RolSistema;
use App\Mail\AcreditacionPorVencer;
use App\Models\Magnitud;
use App\Models\User;
use App\Services\Certificados\Certificados;
use App\Services\Sistema\RevisionDelSistema;
use App\Support\Acreditacion;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    Storage::fake('local');
    config([
        'laboratorio.acreditacion.numero' => '10-LAC-001',
        'laboratorio.acreditacion.vencimiento' => '2031-12-28',
    ]);
});

function estadoDeLaAcreditacion(): array
{
    return collect(app(RevisionDelSistema::class)->revisar())->firstWhere('nombre', 'Acreditación ONAC');
}

it('la acreditación está vigente hasta el día del vencimiento inclusive', function () {
    expect(Acreditacion::vigente(today()->setDate(2031, 12, 28)))->toBeTrue()
        ->and(Acreditacion::vigente(today()->setDate(2031, 12, 29)))->toBeFalse();
});

it('sin número no hay acreditación, y una fecha mal escrita la invalida', function () {
    config(['laboratorio.acreditacion.numero' => null]);
    expect(Acreditacion::vigente())->toBeFalse();

    config(['laboratorio.acreditacion.numero' => '10-LAC-001', 'laboratorio.acreditacion.vencimiento' => '28/12/2031']);
    expect(Acreditacion::vigente())->toBeFalse();
});

it('el certificado emitido con la acreditación vencida no la declara', function () {
    $magnitud = Magnitud::factory()->create(['acreditada' => true]);

    $vigente = Certificados::acreditacion($magnitud, today()->setDate(2031, 12, 28));
    $vencida = Certificados::acreditacion($magnitud, today()->setDate(2031, 12, 29));

    expect($vigente['acreditado'])->toBeTrue()
        ->and($vigente['numero'])->toBe('10-LAC-001')
        ->and($vencida['acreditado'])->toBeFalse()
        ->and($vencida['numero'])->toBeNull();
});

it('avisa a administración los días configurados antes del vencimiento', function () {
    Mail::fake();
    config(['mail.default' => 'graph']);
    $director = User::factory()->conRol(RolSistema::DirectorTecnico)->create();
    $metrologo = User::factory()->conRol(RolSistema::Metrologo)->create();

    $this->travelTo('2031-11-28');
    $this->artisan('acreditacion:avisar')->assertSuccessful();

    expect($director->notifications()->count())->toBe(1)
        ->and($metrologo->notifications()->count())->toBe(0);
    Mail::assertQueued(AcreditacionPorVencer::class, fn (AcreditacionPorVencer $correo) => $correo->hasTo($director->email));

    $this->travelTo('2031-11-27');
    $this->artisan('acreditacion:avisar')->assertSuccessful();

    expect($director->notifications()->count())->toBe(1);
});

it('ya vencida, avisa solo los lunes', function () {
    $director = User::factory()->conRol(RolSistema::DirectorTecnico)->create();

    $this->travelTo('2032-01-06');
    $this->artisan('acreditacion:avisar')->assertSuccessful();
    expect($director->notifications()->count())->toBe(0);

    $this->travelTo('2032-01-05');
    $this->artisan('acreditacion:avisar')->assertSuccessful();
    expect($director->notifications()->count())->toBe(1);
});

it('la revisión del sistema avisa seis meses antes y marca falla cuando vence', function () {
    $this->travelTo('2031-01-01');
    expect(estadoDeLaAcreditacion()['estado'])->toBe(RevisionDelSistema::BIEN);

    $this->travelTo('2031-08-01');
    expect(estadoDeLaAcreditacion()['estado'])->toBe(RevisionDelSistema::AVISO);

    $this->travelTo('2031-12-29');
    expect(estadoDeLaAcreditacion()['estado'])->toBe(RevisionDelSistema::FALLA);
});

it('el correo dice cuándo vence la acreditación', function () {
    $this->travelTo('2031-11-28');

    $html = (new AcreditacionPorVencer)->render();

    expect($html)->toContain('vence en 30 días')
        ->toContain('28/12/2031')
        ->toContain('10-LAC-001');
});
