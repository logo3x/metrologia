<?php

use App\Enums\RolSistema;
use App\Filament\Pages\Auth\Login;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    $this->user = User::factory()->conRol(RolSistema::Metrologo)->conDocumento('1098765432')
        ->create(['email' => 'ana@confipetrol.com', 'password' => 'Correcta12345']);
});

function intentarLogin(string $identificador, string $clave)
{
    return Livewire::test(Login::class)
        ->fillForm(['email' => $identificador, 'password' => $clave])
        ->call('authenticate');
}

it('entra con el correo o con la cédula, con o sin puntos', function (string $identificador) {
    intentarLogin($identificador, 'Correcta12345')->assertHasNoFormErrors();

    expect(auth()->id())->toBe($this->user->id);
})->with(['ana@confipetrol.com', 'ANA@Confipetrol.com', '1098765432', '1.098.765.432', '1098-765-432']);

it('anota la entrada y guarda el último ingreso', function () {
    $this->freezeTime();

    intentarLogin('1.098.765.432', 'Correcta12345');

    $anotacion = Activity::where('log_name', 'acceso')->where('event', 'entrada')->sole();
    expect($this->user->fresh()->last_login_at->toDateTimeString())->toBe(now()->toDateTimeString())
        ->and($anotacion->subject_id)->toBe($this->user->id)
        ->and($anotacion->properties['canal'])->toBe('panel')
        ->and($anotacion->properties['correo'])->toBe('1.098.765.432');
});

it('da el mismo mensaje exista o no la cuenta', function (string $identificador) {
    intentarLogin($identificador, 'Equivocada123')
        ->assertHasFormErrors(['email' => Login::MENSAJE_FALLO]);

    expect(auth()->check())->toBeFalse();
})->with(['ana@confipetrol.com', 'nadie@confipetrol.com', '1098765432', '9999999999']);

it('una cédula ilegible no encuentra las cuentas sin cédula', function () {
    $sinCedula = User::factory()->create(['documento_identidad' => null]);

    expect(User::porIdentificador('..--')->exists())->toBeFalse()
        ->and(User::porIdentificador('')->exists())->toBeFalse()
        ->and(User::porIdentificador('12')->exists())->toBeFalse()
        ->and(User::porIdentificador($sinCedula->email)->first()?->id)->toBe($sinCedula->id);
});

it('no deja entrar a una cuenta inactiva ni da pistas', function () {
    $this->user->update(['activo' => false]);

    intentarLogin('ana@confipetrol.com', 'Correcta12345')
        ->assertHasFormErrors(['email' => Login::MENSAJE_FALLO]);

    expect(auth()->check())->toBeFalse();
});

it('muestra el campo como «Correo o cédula»', function () {
    $this->get('/admin/login')->assertSee('Correo o cédula');
});
