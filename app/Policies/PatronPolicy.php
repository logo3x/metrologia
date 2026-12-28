<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Patron;
use App\Models\User;

/** Patrones (RF-07). Uno que ya se usó en calibraciones no se borra: se desactiva. */
class PatronPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permiso::VerPatrones->value);
    }

    public function view(User $user, Patron $patron): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can(Permiso::GestionarPatrones->value);
    }

    public function update(User $user, Patron $patron): bool
    {
        return $user->can(Permiso::GestionarPatrones->value);
    }

    public function delete(User $user, Patron $patron): bool
    {
        return $this->update($user, $patron) && ! $patron->estaEnUso();
    }

    public function deleteAny(User $user): bool
    {
        return $user->can(Permiso::GestionarPatrones->value);
    }

    public function restore(User $user, Patron $patron): bool
    {
        return $this->update($user, $patron);
    }

    public function forceDelete(User $user, Patron $patron): bool
    {
        return false;
    }
}
