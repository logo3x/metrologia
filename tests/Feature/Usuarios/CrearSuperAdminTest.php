<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('crea un superadministrador con contraseña temporal', function () {
    $this->artisan('usuarios:superadmin', ['--correo' => 'Jefe@Confipetrol.com', '--nombre' => 'Jefe del laboratorio'])
        ->expectsOutputToContain('Contraseña temporal')
        ->assertSuccessful();

    $user = User::where('email', 'jefe@confipetrol.com')->firstOrFail();

    expect($user->esSuperAdmin())->toBeTrue()
        ->and($user->debe_cambiar_contrasena)->toBeTrue()
        ->and($user->activo)->toBeTrue();
});

it('promueve una cuenta que ya existe y le pone una contraseña temporal nueva', function () {
    $user = User::factory()->inactivo()->create(['email' => 'ana@confipetrol.com', 'password' => 'Anterior12345']);

    $this->artisan('usuarios:superadmin', ['--correo' => 'ana@confipetrol.com'])->assertSuccessful();

    $user->refresh();
    expect($user->esSuperAdmin())->toBeTrue()
        ->and($user->activo)->toBeTrue()
        ->and($user->debe_cambiar_contrasena)->toBeTrue()
        ->and(Hash::check('Anterior12345', $user->password))->toBeFalse();
});

it('rechaza un correo no válido', function () {
    $this->artisan('usuarios:superadmin', ['--correo' => 'no-es-correo', '--nombre' => 'X'])->assertFailed();

    expect(User::count())->toBe(0);
});
