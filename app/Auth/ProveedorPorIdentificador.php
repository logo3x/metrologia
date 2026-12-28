<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Busca la cuenta por correo o por cédula en el mismo campo (`email` de las
 * credenciales). Lo usan el login del panel y el restablecimiento de
 * contraseña (que siempre llega con un correo).
 */
class ProveedorPorIdentificador extends EloquentUserProvider
{
    /**
     * @param  array<string, mixed>  $credentials
     */
    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials): ?Authenticatable
    {
        $identificador = $credentials['email'] ?? null;

        if (! is_string($identificador) || blank($identificador)) {
            return null;
        }

        return User::query()->porIdentificador($identificador)->first();
    }
}
