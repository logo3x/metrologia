<?php

use App\Enums\RolSistema;
use App\Filament\Widgets\CertificadosRecientes;
use App\Filament\Widgets\ResumenLaboratorio;
use App\Models\Certificado;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
});

it('el resumen del inicio cuenta los equipos por vigencia', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Recepcion)->create());
    Certificado::factory()->venceEn(7)->create();
    Certificado::factory()->venceEn(-3)->create();
    Certificado::factory()->venceEn(200)->create();

    Livewire::test(ResumenLaboratorio::class)
        ->assertSee('Órdenes en proceso')
        ->assertSeeInOrder(['Calibración vigente', '1', 'Vencen en 30 días', '1', 'Calibración vencida', '1']);
});

it('el resumen solo muestra lo que la persona puede abrir', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Recepcion)->create());
    Livewire::test(ResumenLaboratorio::class)->assertDontSee('En revisión técnica');

    $this->actingAs(User::factory()->conRol(RolSistema::DirectorTecnico)->create());
    Livewire::test(ResumenLaboratorio::class)->assertSee('En revisión técnica');
});

it('el inicio lista los últimos certificados', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Recepcion)->create());
    $masAntiguo = Certificado::factory()->create(['emitido_at' => now()->subMonths(2)]);
    Certificado::factory()->count(4)->create(['emitido_at' => now()->subMonth()]);
    $reciente = Certificado::factory()->create(['emitido_at' => now()]);

    Livewire::test(CertificadosRecientes::class)
        ->assertCanSeeTableRecords([$reciente])
        ->assertCanNotSeeTableRecords([$masAntiguo]);
});

it('el portal usa la misma marca', function () {
    $this->get(route('filament.portal.auth.login'))->assertOk()->assertSee('metrolab-logo-completo.svg', false);
});
