<?php

use App\Enums\RolSistema;
use App\Filament\Portal\Acciones\DescargarCertificadosZip;
use App\Filament\Portal\Pages\Inicio;
use App\Filament\Portal\Resources\Certificados\Pages\ListCertificadosPortal;
use App\Filament\Portal\Resources\Flota\FlotaResource;
use App\Filament\Portal\Resources\Flota\Pages\ListFlota;
use App\Filament\Portal\Resources\Ordenes\OrdenPortalResource;
use App\Filament\Portal\Widgets\EquiposPorVencer;
use App\Filament\Portal\Widgets\ResumenFlota;
use App\Jobs\ExportarCertificadosZip;
use App\Models\Certificado;
use App\Models\User;
use App\Services\Certificados\Certificados;
use App\Services\Portal\PaquetesDeCertificados;
use Database\Seeders\RolesPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    Mail::fake();
    Storage::fake('local');

    $emitido = emitirCertificadoDePrueba(['instrumento' => ['descripcion' => 'Manómetro propio']]);
    $this->certificado = $emitido['certificado'];
    $this->orden = $emitido['orden'];
    $this->cliente = User::factory()->conRol(RolSistema::Cliente)->create(['cliente_id' => $this->certificado->cliente_id]);

    $ajeno = emitirCertificadoDePrueba(['instrumento' => ['descripcion' => 'Termómetro ajeno']]);
    $this->ajeno = $ajeno['certificado'];

    Filament::setCurrentPanel(Filament::getPanel('portal'));
});

it('la cuenta del cliente ve su flota, sus certificados y sus órdenes, y nada de otros clientes', function () {
    $this->actingAs($this->cliente);

    $this->get('/portal')->assertOk();
    $this->get(FlotaResource::getUrl('index'))->assertOk()->assertSee('Manómetro propio')->assertDontSee('Termómetro ajeno');
    $this->get(FlotaResource::getUrl('view', ['record' => $this->certificado->instrumento_id]))->assertOk()->assertSee($this->certificado->numero);
    $this->get(OrdenPortalResource::getUrl('view', ['record' => $this->orden]))->assertOk()->assertSee($this->certificado->numero);

    Livewire::test(ListCertificadosPortal::class)
        ->assertCanSeeTableRecords([$this->certificado])
        ->assertCanNotSeeTableRecords([$this->ajeno]);
});

it('abrir un equipo o una orden de otro cliente responde 404', function () {
    $this->actingAs($this->cliente);

    $this->get(FlotaResource::getUrl('view', ['record' => $this->ajeno->instrumento_id]))->assertNotFound();
    $this->get(OrdenPortalResource::getUrl('view', ['record' => $this->ajeno->calibracion->item->orden_trabajo_id]))->assertNotFound();
});

it('descarga el PDF de sus certificados, no el de otros ni los anulados', function () {
    $this->actingAs($this->cliente);

    $this->get(route('filament.portal.certificados.pdf', $this->certificado))->assertOk()->assertDownload("{$this->certificado->numero}.pdf");
    $this->get(route('filament.portal.certificados.pdf', $this->ajeno))->assertNotFound();

    $anulado = Certificado::factory()->anulado()->create(['cliente_id' => $this->cliente->cliente_id]);
    $this->get(route('filament.portal.certificados.pdf', $anulado))->assertStatus(410);
});

it('el personal no entra al portal y el cliente no entra al panel del laboratorio', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Recepcion)->create());
    $this->get('/portal')->assertForbidden();

    $this->actingAs($this->cliente);
    $this->get('/admin')->assertForbidden();
});

it('descarga en el momento un ZIP con los certificados elegidos y su índice', function () {
    $this->actingAs($this->cliente);

    Livewire::test(ListFlota::class)
        ->callTableBulkAction('zip', [$this->certificado->instrumento_id], ['alcance' => 'ultimo'])
        ->assertFileDownloaded('certificados-'.now()->format('Y-m-d').'.zip');

    $archivo = Storage::disk(Certificados::DISCO)->allFiles(PaquetesDeCertificados::CARPETA.'/'.$this->cliente->id)[0];
    $zip = new ZipArchive;
    $zip->open(Storage::disk(Certificados::DISCO)->path($archivo));
    $nombres = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i));
    $indice = $zip->getFromName('indice.csv');
    $zip->close();

    expect($nombres)->toHaveCount(2)
        ->and($nombres->first())->toStartWith($this->certificado->numero.' Manómetro propio')
        ->and($indice)->toContain($this->certificado->codigo_verificacion)->not->toContain($this->ajeno->numero);
});

it('muchos certificados se mandan a la cola', function () {
    $this->actingAs($this->cliente);
    $muchos = Certificado::factory()->count(PaquetesDeCertificados::MAXIMO_INMEDIATO)->create(['cliente_id' => $this->cliente->cliente_id]);
    $ids = [...$muchos->modelKeys(), $this->certificado->id, $this->ajeno->id];

    Queue::fake();
    expect(DescargarCertificadosZip::entregar($ids))->toBeNull();
    Queue::assertPushed(ExportarCertificadosZip::class, fn ($job) => count($job->certificados) === PaquetesDeCertificados::MAXIMO_INMEDIATO + 1);
});

it('la cola arma el ZIP y avisa en la campana con un enlace solo para esa cuenta', function () {
    $this->actingAs($this->cliente);

    (new ExportarCertificadosZip($this->cliente, [$this->certificado->id]))->handle(app(PaquetesDeCertificados::class));
    $url = $this->cliente->notifications()->first()->data['actions'][0]['url'];

    $this->get($url)->assertOk()->assertDownload();

    // Otra cuenta no llega a ese paquete.
    $this->actingAs(User::factory()->conRol(RolSistema::Cliente)->create(['cliente_id' => $this->cliente->cliente_id]));
    $this->get($url)->assertNotFound();
});

it('borra los paquetes de más de 24 horas', function () {
    $paquetes = app(PaquetesDeCertificados::class);
    $nombre = $paquetes->armar($this->cliente, [$this->certificado->id]);
    $ruta = Storage::disk(Certificados::DISCO)->path($paquetes->ruta($this->cliente, $nombre));

    expect($paquetes->limpiar())->toBe(0);

    touch($ruta, now()->subHours(25)->getTimestamp());

    expect($paquetes->limpiar())->toBe(1)
        ->and($paquetes->existe($this->cliente, $nombre))->toBeFalse();
});

it('el inicio resume el semáforo de la flota y lista lo que vence', function () {
    $this->actingAs($this->cliente);
    $porVencer = Certificado::factory()->venceEn(10)->create(['cliente_id' => $this->cliente->cliente_id]);

    Livewire::test(Inicio::class)->assertOk();
    Livewire::test(ResumenFlota::class)->assertSee('Calibración vigente')->assertSee('Vencen en 30 días');
    Livewire::test(EquiposPorVencer::class)
        ->assertCanSeeTableRecords([$porVencer])
        ->assertCanNotSeeTableRecords([$this->certificado]);
});
