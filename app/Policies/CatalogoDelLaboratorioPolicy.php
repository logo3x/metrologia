<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Magnitudes y puntos de inspección: los administra quien tiene `gestionar
 * catalogos laboratorio`. Lo que está en uso no se borra: se desactiva.
 */
abstract class CatalogoDelLaboratorioPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permiso::GestionarCatalogosLaboratorio->value);
    }

    public function view(User $user, Model $registro): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Model $registro): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, Model $registro): bool
    {
        return $this->viewAny($user) && ! (method_exists($registro, 'estaEnUso') && $registro->estaEnUso());
    }

    public function deleteAny(User $user): bool
    {
        return $this->viewAny($user);
    }
}
