<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Instrumento;
use App\Models\User;

/**
 * Ver pide `ver instrumentos`; crear, editar y borrar, `gestionar
 * instrumentos`. Siempre dentro del alcance de la persona. Lo que ya pasó
 * por el laboratorio no se borra: se desactiva.
 */
class InstrumentoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permiso::VerInstrumentos->value);
    }

    public function view(User $user, Instrumento $instrumento): bool
    {
        return $user->can(Permiso::VerInstrumentos->value) && $instrumento->esDelAlcanceDe($user);
    }

    public function create(User $user): bool
    {
        return $user->can(Permiso::GestionarInstrumentos->value);
    }

    public function update(User $user, Instrumento $instrumento): bool
    {
        return $user->can(Permiso::GestionarInstrumentos->value) && $instrumento->esDelAlcanceDe($user);
    }

    public function delete(User $user, Instrumento $instrumento): bool
    {
        return $this->update($user, $instrumento) && ! $instrumento->estaEnUso();
    }

    public function deleteAny(User $user): bool
    {
        return $user->can(Permiso::GestionarInstrumentos->value);
    }

    public function restore(User $user, Instrumento $instrumento): bool
    {
        return $this->update($user, $instrumento);
    }

    public function forceDelete(User $user, Instrumento $instrumento): bool
    {
        return false;
    }
}
