<?php

use App\Enums\RolSistema;
use App\Enums\TipoCliente;
use App\Filament\Resources\Campos\Pages\ManageCampos;
use App\Filament\Resources\Clientes\Pages\CreateCliente;
use App\Filament\Resources\Clientes\Pages\EditCliente;
use App\Filament\Resources\Clientes\Pages\ListClientes;
use App\Filament\Resources\Contratos\Pages\CreateContrato;
use App\Models\Campo;
use App\Models\Cliente;
use App\Models\Contrato;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    $this->actingAs(User::factory()->conRol(RolSistema::Recepcion)->create());
});

it('crea una empresa con su NIT y calcula el dígito', function () {
    Livewire::test(CreateCliente::class)
        ->fillForm([
            'tipo' => TipoCliente::Empresa->value,
            'nombre' => 'Ecopetrol S.A.',
            'tipo_documento' => 'NIT',
            'numero_documento' => '899.999.068',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Cliente::firstWhere('nombre', 'Ecopetrol S.A.'))
        ->numero_documento->toBe('899999068')
        ->digito_verificacion->toBe(1);
});

it('rechaza al crear un NIT con el dígito equivocado', function () {
    Livewire::test(CreateCliente::class)
        ->fillForm([
            'tipo' => TipoCliente::Empresa->value,
            'nombre' => 'Ecopetrol S.A.',
            'tipo_documento' => 'NIT',
            'numero_documento' => '899999068-9',
        ])
        ->call('create')
        ->assertHasFormErrors(['numero_documento']);

    expect(Cliente::count())->toBe(0);
});

it('no deja poner NIT a una persona natural (petición manipulada)', function () {
    Livewire::test(CreateCliente::class)
        ->fillForm([
            'tipo' => TipoCliente::Persona->value,
            'nombre' => 'Ana Pérez',
            'tipo_documento' => 'NIT',
            'numero_documento' => '899999068',
        ])
        ->call('create')
        ->assertHasFormErrors(['tipo_documento']);
});

it('crea a una persona natural con cédula', function () {
    Livewire::test(CreateCliente::class)
        ->fillForm([
            'tipo' => TipoCliente::Persona->value,
            'nombre' => 'Ana Pérez',
            'tipo_documento' => 'CC',
            'numero_documento' => '1.098.765.432',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Cliente::firstWhere('nombre', 'Ana Pérez')->numero_documento)->toBe('1098765432');
});

it('exige documento a una empresa pero no al cliente interno', function () {
    Livewire::test(CreateCliente::class)
        ->fillForm(['tipo' => TipoCliente::Empresa->value, 'nombre' => 'Sin NIT', 'numero_documento' => null])
        ->call('create')
        ->assertHasFormErrors(['numero_documento' => 'required']);

    Livewire::test(CreateCliente::class)
        ->fillForm(['tipo' => TipoCliente::Interno->value, 'nombre' => 'Confipetrol', 'numero_documento' => null])
        ->call('create')
        ->assertHasNoFormErrors();
});

it('muestra el NIT con su dígito al editar y guarda sin cambiarlo', function () {
    $cliente = Cliente::factory()->create(['numero_documento' => '899999068']);

    Livewire::test(EditCliente::class, ['record' => $cliente->getRouteKey()])
        ->assertFormSet(['numero_documento' => '899.999.068-1'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($cliente->fresh()->numero_documento)->toBe('899999068');
});

it('busca clientes por documento con o sin puntos', function () {
    $buscado = Cliente::factory()->create(['numero_documento' => '899999068']);
    $otro = Cliente::factory()->create(['numero_documento' => '800197268']);

    Livewire::test(ListClientes::class)
        ->searchTable('899.999.068')
        ->assertCanSeeTableRecords([$buscado])
        ->assertCanNotSeeTableRecords([$otro]);
});

it('oculta el botón de borrar de un cliente en uso', function () {
    $enUso = Contrato::factory()->create()->cliente;
    $libre = Cliente::factory()->create();

    Livewire::test(ListClientes::class)
        ->assertTableActionHidden(DeleteAction::class, $enUso)
        ->assertTableActionVisible(DeleteAction::class, $libre);
});

it('no deja repetir el código de un contrato y exige fin posterior al inicio', function () {
    Contrato::factory()->create(['codigo' => 'CTR-001']);
    $cliente = Cliente::factory()->create();

    Livewire::test(CreateContrato::class)
        ->fillForm([
            'cliente_id' => $cliente->id,
            'codigo' => 'CTR-001',
            'nombre' => 'Mantenimiento',
            'fecha_inicio' => '2026-06-01',
            'fecha_fin' => '2026-01-01',
        ])
        ->call('create')
        ->assertHasFormErrors(['codigo' => 'unique', 'fecha_fin']);
});

it('no deja dos campos con el mismo nombre en un contrato, ignorando espacios', function () {
    $contrato = Contrato::factory()->create();
    Campo::factory()->for($contrato)->create(['nombre' => 'Casabe']);

    Livewire::test(ManageCampos::class)
        ->callAction(CreateAction::class, data: ['contrato_id' => $contrato->id, 'nombre' => "  Casabe\u{00A0}"])
        ->assertHasFormErrors(['nombre']);

    expect(Campo::count())->toBe(1);
});

it('permite el mismo nombre de campo en otro contrato', function () {
    Campo::factory()->create(['nombre' => 'Casabe']);
    $otro = Contrato::factory()->create();

    Livewire::test(ManageCampos::class)
        ->callAction(CreateAction::class, data: ['contrato_id' => $otro->id, 'nombre' => 'Casabe'])
        ->assertHasNoFormErrors();

    expect(Campo::where('nombre', 'Casabe')->count())->toBe(2);
});
