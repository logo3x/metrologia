<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Regla común de clientes, contratos y campos: ver pide `ver clientes`;
 * crear, editar y borrar piden `gestionar clientes`; y en todo lo que toca un
 * registro concreto se comprueba que sea del alcance de la persona. El filtro
 * del listado no basta: sin esta comprobación, cambiar el id en la URL abría
 * el registro de otro cliente.
 */
abstract class PoliticaDeCatalogoDeClientes
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permiso::VerClientes->value);
    }

    public function view(User $user, Model $registro): bool
    {
        return $user->can(Permiso::VerClientes->value) && $registro->esDelAlcanceDe($user);
    }

    public function create(User $user): bool
    {
        return $user->can(Permiso::GestionarClientes->value);
    }

    public function update(User $user, Model $registro): bool
    {
        return $user->can(Permiso::GestionarClientes->value) && $registro->esDelAlcanceDe($user);
    }

    /** Lo que está en uso no se borra: se desactiva. */
    public function delete(User $user, Model $registro): bool
    {
        return $this->update($user, $registro) && ! $registro->estaEnUso();
    }

    public function deleteAny(User $user): bool
    {
        return $user->can(Permiso::GestionarClientes->value);
    }

    public function restore(User $user, Model $registro): bool
    {
        return $this->update($user, $registro);
    }

    /** El borrado definitivo rompería la trazabilidad: solo el superadministrador (por Gate::before). */
    public function forceDelete(User $user, Model $registro): bool
    {
        return false;
    }
}
