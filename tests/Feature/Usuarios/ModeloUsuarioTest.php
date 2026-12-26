<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Spatie\Activitylog\Models\Activity;

it('normaliza la cédula al guardarla', function (string $escrita) {
    $user = User::factory()->create(['documento_identidad' => $escrita]);

    expect($user->fresh()->documento_identidad)->toBe('1098765432');
})->with(['1.098.765.432', '1098765432', ' 1098-765-432 ', '1 098 765 432']);

it('pasa a mayúsculas los documentos con letras', function () {
    expect(User::normalizarDocumento('ab-12345'))->toBe('AB12345');
});

it('guarda como null una cédula de solo puntos o guiones', function () {
    expect(User::factory()->create(['documento_identidad' => ' .-. '])->fresh()->documento_identidad)->toBeNull();
});

it('valida el formato del documento ya normalizado', function () {
    expect(preg_match(User::FORMATO_DOCUMENTO, '1098765432'))->toBe(1)
        ->and(preg_match(User::FORMATO_DOCUMENTO, '123'))->toBe(0)
        ->and(preg_match(User::FORMATO_DOCUMENTO, 'AB12345'))->toBe(1);
});

it('guarda el correo en minúsculas y vacío como null', function () {
    expect(User::factory()->create(['email' => '  Ana.Perez@Confipetrol.COM '])->fresh()->email)
        ->toBe('ana.perez@confipetrol.com')
        ->and(User::factory()->create(['email' => ''])->fresh()->email)->toBeNull();
});

it('permite varias cuentas sin correo (null no choca con el índice único)', function () {
    User::factory()->conDocumento('11111111')->create(['email' => '']);
    User::factory()->conDocumento('22222222')->create(['email' => null]);

    expect(User::whereNull('email')->count())->toBe(2);
});

it('cierra las sesiones de la cuenta al desactivarla', function () {
    $user = User::factory()->create();
    $otro = User::factory()->create();
    foreach ([$user, $otro] as $u) {
        DB::table('sessions')->insert([
            'id' => 'sesion-'.$u->id, 'user_id' => $u->id, 'ip_address' => '127.0.0.1',
            'user_agent' => 'pruebas', 'payload' => '', 'last_activity' => time(),
        ]);
    }

    $user->update(['activo' => false]);

    expect(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $otro->id)->exists())->toBeTrue();
});

it('anota en la auditoría los cambios de la cuenta sin la contraseña', function () {
    $user = User::factory()->create(['name' => 'Ana']);
    $user->update(['name' => 'Ana Pérez', 'password' => 'OtraClave12345']);

    $actividades = Activity::where('log_name', 'usuarios')->where('subject_id', $user->id)->get();

    expect($actividades->pluck('description')->all())->toBe(['Creó la cuenta', 'Modificó la cuenta'])
        ->and(json_encode($actividades->last()->attribute_changes))->not->toContain('password')
        ->and($actividades->last()->attribute_changes['attributes']['name'])->toBe('Ana Pérez');
});

it('exige contraseñas de mínimo 10 caracteres con letras y números', function (string $clave, bool $valida) {
    expect(Validator::make(['c' => $clave], ['c' => Password::defaults()])->passes())->toBe($valida);
})->with([
    ['corta1', false],
    ['soloLetrasLargas', false],
    ['1234567890', false],
    ['Metrologia2026', true],
]);
