<?php

use App\Enums\TipoCliente;
use App\Enums\TipoDocumento;
use App\Models\Campo;
use App\Models\Cliente;
use App\Models\Contrato;
use App\Models\User;
use App\Rules\DocumentoDeCliente;
use Database\Seeders\ClienteInternoSeeder;
use Illuminate\Support\Facades\Validator;
use Spatie\Activitylog\Models\Activity;

function validaDocumento(TipoDocumento $tipo, string $valor, ?int $ignorar = null): bool
{
    return Validator::make(['d' => $valor], ['d' => [new DocumentoDeCliente($tipo, $ignorar)]])->passes();
}

it('guarda el NIT limpio y calcula el dígito él mismo', function () {
    $cliente = Cliente::factory()->create(['numero_documento' => '899.999.068-1']);

    expect($cliente->fresh())
        ->numero_documento->toBe('899999068')
        ->digito_verificacion->toBe(1)
        ->and($cliente->fresh()->documentoFormateado())->toBe('NIT 899.999.068-1');
});

it('normaliza la cédula de una persona natural', function () {
    $cliente = Cliente::factory()->persona()->create(['numero_documento' => '1.098.765.432']);

    expect($cliente->fresh()->numero_documento)->toBe('1098765432')
        ->and($cliente->fresh()->digito_verificacion)->toBeNull()
        ->and($cliente->fresh()->documentoFormateado())->toBe('CC 1098765432');
});

it('rechaza un NIT con el dígito equivocado y dice cuál es', function () {
    $v = Validator::make(['d' => '899999068-5'], ['d' => [new DocumentoDeCliente(TipoDocumento::Nit)]]);

    expect($v->fails())->toBeTrue()
        ->and($v->errors()->first('d'))->toContain('es 1');
});

it('acepta un NIT sin dígito o con el dígito correcto', function () {
    expect(validaDocumento(TipoDocumento::Nit, '899999068'))->toBeTrue()
        ->and(validaDocumento(TipoDocumento::Nit, '899.999.068-1'))->toBeTrue();
});

it('no deja repetir un documento aunque se escriba con puntos', function () {
    $existente = Cliente::factory()->create(['numero_documento' => '899999068']);

    expect(validaDocumento(TipoDocumento::Nit, '899.999.068-1'))->toBeFalse()
        ->and(validaDocumento(TipoDocumento::Nit, '899999068', ignorar: $existente->id))->toBeTrue();
});

it('no deja reutilizar el documento de un cliente eliminado', function () {
    Cliente::factory()->create(['numero_documento' => '899999068'])->delete();

    expect(validaDocumento(TipoDocumento::Nit, '899999068'))->toBeFalse();
});

it('valida el formato de la cédula', function () {
    expect(validaDocumento(TipoDocumento::Cedula, '1.098.765.432'))->toBeTrue()
        ->and(validaDocumento(TipoDocumento::Cedula, '12'))->toBeFalse()
        ->and(validaDocumento(TipoDocumento::Cedula, '..--'))->toBeFalse();
});

it('limita los tipos de documento según el tipo de cliente', function () {
    expect(TipoCliente::Empresa->documentosPermitidos())->toBe([TipoDocumento::Nit])
        ->and(TipoCliente::Persona->documentosPermitidos())->not->toContain(TipoDocumento::Nit)
        ->and(TipoCliente::Interno->exigeDocumento())->toBeFalse();
});

it('considera en uso un cliente con contratos o con cuentas del portal', function () {
    $libre = Cliente::factory()->create();
    $conContrato = Contrato::factory()->create()->cliente;
    $conCuenta = Cliente::factory()->create();
    User::factory()->create(['cliente_id' => $conCuenta->id]);

    expect($libre->estaEnUso())->toBeFalse()
        ->and($conContrato->estaEnUso())->toBeTrue()
        ->and($conCuenta->estaEnUso())->toBeTrue();
});

it('considera en uso un contrato con campos, aunque estén eliminados', function () {
    $campo = Campo::factory()->create();
    $campo->delete();

    expect($campo->contrato->estaEnUso())->toBeTrue()
        ->and(Contrato::factory()->create()->estaEnUso())->toBeFalse();
});

it('limpia el nombre del campo de espacios, también los invisibles', function () {
    expect(Campo::factory()->create(['nombre' => "  Campo\u{00A0}Casabe \u{200B} Sur "])->fresh()->nombre)
        ->toBe('Campo Casabe Sur');
});

it('guarda el código del contrato en mayúsculas', function () {
    expect(Contrato::factory()->create(['codigo' => ' ctr-001 '])->fresh()->codigo)->toBe('CTR-001');
});

it('anota en la auditoría la creación y los cambios de un cliente', function () {
    $cliente = Cliente::factory()->create(['nombre' => 'Acme']);
    $cliente->update(['nombre' => 'Acme S.A.S.']);

    expect(Activity::where('log_name', 'clientes')->where('subject_id', $cliente->id)->pluck('description')->all())
        ->toBe(['Creó', 'Modificó']);
});

it('crea a Confipetrol como cliente interno una sola vez', function () {
    $this->seed(ClienteInternoSeeder::class);
    $this->seed(ClienteInternoSeeder::class);

    expect(Cliente::where('tipo', TipoCliente::Interno)->count())->toBe(1);
});
