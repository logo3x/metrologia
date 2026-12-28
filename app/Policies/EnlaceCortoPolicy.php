<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\EnlaceCorto;
use App\Models\User;

/**
 * Enlaces cortos: los administra quien tiene `gestionar enlaces cortos`. Los
 * que creó el sistema para un registro no se borran (estarían impresos): se
 * desactivan.
 */
class EnlaceCortoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permiso::GestionarEnlacesCortos->value);
    }

    public function view(User $user, EnlaceCorto $enlace): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, EnlaceCorto $enlace): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, EnlaceCorto $enlace): bool
    {
        return $this->viewAny($user) && $enlace->enlazable_type === null && $enlace->visitas === 0;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
