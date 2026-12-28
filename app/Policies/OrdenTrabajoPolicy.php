<?php

namespace App\Policies;

use App\Enums\EstadoOrden;
use App\Enums\Permiso;
use App\Models\OrdenTrabajo;
use App\Models\User;

/**
 * Las órdenes nunca se borran (ISO/IEC 17025): se anulan con motivo. La
 * recepción solo se corrige mientras nada ha avanzado.
 */
class OrdenTrabajoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permiso::VerOrdenes->value);
    }

    public function view(User $user, OrdenTrabajo $orden): bool
    {
        return $user->can(Permiso::VerOrdenes->value) && $orden->esDelAlcanceDe($user);
    }

    public function create(User $user): bool
    {
        return $user->can(Permiso::RecibirOrdenes->value);
    }

    /** Corregir la recepción. */
    public function update(User $user, OrdenTrabajo $orden): bool
    {
        return $user->can(Permiso::RecibirOrdenes->value) && $orden->esDelAlcanceDe($user) && $orden->recepcionEditable();
    }

    /** Estado y documento de cotización y facturación. */
    public function gestionarCobro(User $user, OrdenTrabajo $orden): bool
    {
        return $user->can(Permiso::RecibirOrdenes->value) && $orden->esDelAlcanceDe($user) && ! $orden->estaAnulada();
    }

    public function cambiarEstado(User $user, OrdenTrabajo $orden): bool
    {
        return $user->can(Permiso::CambiarEstadoOrdenes->value) && $orden->esDelAlcanceDe($user) && ! $orden->estaAnulada();
    }

    public function anular(User $user, OrdenTrabajo $orden): bool
    {
        return $user->can(Permiso::AnularOrdenes->value)
            && $orden->esDelAlcanceDe($user)
            && ! in_array($orden->estado, [EstadoOrden::Anulada, EstadoOrden::Entregado], true);
    }

    public function delete(User $user, OrdenTrabajo $orden): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, OrdenTrabajo $orden): bool
    {
        return false;
    }
}
