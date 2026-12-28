<?php

use App\Enums\EstadoCertificado;
use App\Enums\RolSistema;
use App\Filament\Pages\MiFirma;
use App\Filament\Resources\Calibraciones\Pages\ViewCalibracion;
use App\Filament\Resources\Certificados\CertificadoResource;
use App\Filament\Resources\Certificados\Pages\ListCertificados;
use App\Filament\Resources\Certificados\Pages\ViewCertificado;
use App\Filament\Resources\Instrumentos\InstrumentoResource;
use App\Filament\Widgets\CalibracionesPorVencer;
use App\Models\Certificado;
use App\Models\User;
use App\Services\Certificados\Certificados;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    Mail::fake();
    Storage::fake('local');
});

it('recepción ve el listado y la ficha del certificado, pero no lo anula', function () {
    ['certificado' => $certificado] = emitirCertificadoDePrueba();
    $this->actingAs(User::factory()->conRol(RolSistema::Recepcion)->create());

    $this->get(CertificadoResource::getUrl('index'))->assertOk()->assertSee($certificado->numero);
    $this->get(CertificadoResource::getUrl('view', ['record' => $certificado]))->assertOk()->assertSee($certificado->codigo_verificacion);

    Livewire::test(ViewCertificado::class, ['record' => $certificado->getRouteKey()])
        ->assertActionVisible('etiqueta')
        ->assertActionHidden('anular');
});

it('el director anula desde la ficha y emite el reemplazo', function () {
    ['certificado' => $certificado, 'director' => $director] = emitirCertificadoDePrueba();
    $this->actingAs($director);

    Livewire::test(ViewCertificado::class, ['record' => $certificado->getRouteKey()])
        ->callAction('anular', ['motivo' => 'Serie mal escrita', 'despues' => Certificados::EMITIR_DE_NUEVO])
        ->assertHasNoActionErrors();

    expect($certificado->refresh()->estado)->toBe(EstadoCertificado::Anulado)
        ->and($certificado->reemplazadoPor)->not->toBeNull();
});

it('la pestaña de vencimientos lista solo los que vencen en 30 días o ya vencieron', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Admin)->create());
    $proximo = Certificado::factory()->venceEn(10)->create();
    $lejano = Certificado::factory()->venceEn(200)->create();

    Livewire::test(ListCertificados::class, ['activeTab' => 'por_vencer'])
        ->assertCanSeeTableRecords([$proximo])
        ->assertCanNotSeeTableRecords([$lejano]);
});

it('al aprobar en pantalla lleva a la ficha del certificado emitido', function () {
    $resultado = emitirCertificadoDePrueba();
    $this->actingAs($resultado['director']);

    Livewire::test(ViewCalibracion::class, ['record' => $resultado['certificado']->calibracion_id])
        ->assertActionVisible('certificado');
});

it('el inicio muestra los equipos con la calibración por vencer', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Recepcion)->create());
    $proximo = Certificado::factory()->venceEn(7)->create();

    Livewire::test(CalibracionesPorVencer::class)
        ->assertCanSeeTableRecords([$proximo])
        ->assertSee('Faltan 7 días');
});

it('el listado de instrumentos muestra la próxima calibración con su semáforo', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Recepcion)->create());
    $certificado = Certificado::factory()->venceEn(-3)->create();

    $this->get(InstrumentoResource::getUrl('index'))
        ->assertOk()
        ->assertSee($certificado->vigente_hasta->format('d/m/Y'))
        ->assertSee('Vencida hace 3 días');
});

it('el director sube su firma y solo él la ve en su página', function () {
    $director = User::factory()->conRol(RolSistema::DirectorTecnico)->create();
    $this->actingAs($director);

    Livewire::test(MiFirma::class)
        ->set('data.firma', [UploadedFile::fake()->image('firma.png', 400, 150)])
        ->call('guardar')
        ->assertHasNoErrors();

    expect($director->refresh()->firma)->toStartWith('firmas/')
        ->and(Storage::disk('local')->exists($director->firma))->toBeTrue();

    $this->actingAs(User::factory()->conRol(RolSistema::Metrologo)->create())->get(MiFirma::getUrl())->assertForbidden();
});
