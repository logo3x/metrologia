<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\ContactoCliente;
use App\Models\User;

/** Los contactos se ven y se gestionan con los mismos permisos que su cliente. */
class ContactoClientePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permiso::VerClientes->value);
    }

    public function view(User $user, ContactoCliente $contacto): bool
    {
        return $user->can(Permiso::VerClientes->value) && $contacto->cliente->esDelAlcanceDe($user);
    }

    public function create(User $user): bool
    {
        return $user->can(Permiso::GestionarClientes->value);
    }

    public function update(User $user, ContactoCliente $contacto): bool
    {
        return $user->can(Permiso::GestionarClientes->value) && $contacto->cliente->esDelAlcanceDe($user);
    }

    public function delete(User $user, ContactoCliente $contacto): bool
    {
        return $this->update($user, $contacto);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can(Permiso::GestionarClientes->value);
    }
}
