<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Certificado;
use App\Models\User;

/**
 * Certificados (RF-10). Nunca se editan ni se borran, ni siquiera el
 * superadministrador (ver Gate::before): solo se anulan.
 */
class CertificadoPolicy
{
    /**
     * Habilidades que ni el superadministrador se salta.
     *
     * @var list<string>
     */
    public const SIN_EXCEPCIONES = ['update', 'delete', 'forceDelete'];

    public function viewAny(User $user): bool
    {
        return $user->can(Permiso::VerCertificados->value);
    }

    public function view(User $user, Certificado $certificado): bool
    {
        return $this->viewAny($user) && $certificado->esDelAlcanceDe($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Certificado $certificado): bool
    {
        return false;
    }

    public function anular(User $user, Certificado $certificado): bool
    {
        return ! $certificado->estaAnulado() && $user->can(Permiso::AnularCertificados->value);
    }

    public function delete(User $user, Certificado $certificado): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Certificado $certificado): bool
    {
        return false;
    }
}
