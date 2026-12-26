<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\User;
use App\Services\Seguridad\JerarquiaUsuarios;

class UserPolicy
{
    public function __construct(private readonly JerarquiaUsuarios $jerarquia) {}

    public function viewAny(User $user): bool
    {
        return $user->can(Permiso::VerUsuarios->value);
    }

    public function view(User $user, User $otro): bool
    {
        return $user->is($otro)
            || ($user->can(Permiso::VerUsuarios->value) && $this->jerarquia->puedeGestionar($user, $otro));
    }

    public function create(User $user): bool
    {
        return $user->can(Permiso::CrearUsuarios->value) && $this->jerarquia->rolesAsignables($user) !== [];
    }

    public function update(User $user, User $otro): bool
    {
        return $user->can(Permiso::EditarUsuarios->value) && $this->jerarquia->puedeGestionar($user, $otro);
    }

    public function delete(User $user, User $otro): bool
    {
        return ! $user->is($otro)
            && $user->can(Permiso::EliminarUsuarios->value)
            && $this->jerarquia->puedeGestionar($user, $otro);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can(Permiso::EliminarUsuarios->value);
    }

    public function forceDelete(User $user, User $otro): bool
    {
        return $this->delete($user, $otro);
    }
}
