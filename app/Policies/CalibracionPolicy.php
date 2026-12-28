<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Calibracion;
use App\Models\User;
use App\Services\Calibraciones\Calibraciones;

/**
 * Las calibraciones las ve el personal técnico del laboratorio. Editar y revisar los
 * decide el servicio de calibraciones (quién la hizo y en qué estado está).
 * Nunca se borran.
 */
class CalibracionPolicy
{
    /**
     * Habilidades que ni el superadministrador se salta (ver Gate::before).
     *
     * @var list<string>
     */
    public const SIN_EXCEPCIONES = ['update', 'revisar', 'delete'];

    public function viewAny(User $user): bool
    {
        // Personal técnico: quien calibra, quien revisa y la administración
        // (que consulta patrones). Recepción no necesita los datos de medición.
        return $user->veTodoElLaboratorio() && (
            $user->can(Permiso::RegistrarCalibraciones->value)
            || $user->can(Permiso::AprobarCalibraciones->value)
            || $user->can(Permiso::VerPatrones->value)
        );
    }

    public function view(User $user, Calibracion $calibracion): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can(Permiso::RegistrarCalibraciones->value);
    }

    public function update(User $user, Calibracion $calibracion): bool
    {
        return app(Calibraciones::class)->puedeEditar($calibracion, $user);
    }

    public function revisar(User $user, Calibracion $calibracion): bool
    {
        return app(Calibraciones::class)->puedeRevisar($calibracion, $user);
    }

    public function delete(User $user, Calibracion $calibracion): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
