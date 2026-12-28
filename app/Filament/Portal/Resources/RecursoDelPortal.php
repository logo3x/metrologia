<?php

namespace App\Filament\Portal\Resources;

use App\Enums\Permiso;
use App\Models\User;
use Filament\Resources\Resource;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Base de los recursos del portal de clientes: solo lectura y siempre dentro
 * del cliente de la cuenta (scope `delAlcanceDe` del modelo). No usa las
 * políticas del laboratorio: en el portal solo se ve, y solo lo propio.
 * Un registro de otro cliente responde 404 (no revela que existe).
 */
abstract class RecursoDelPortal extends Resource
{
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->delAlcanceDe(auth()->user());
    }

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $user = auth()->user();
        $action = $action instanceof UnitEnum ? $action->name : $action;

        if (! $user instanceof User || ! $user->can(Permiso::AccederPortalClientes->value)) {
            return Response::deny();
        }

        return match ($action) {
            'viewAny' => Response::allow(),
            'view' => $record === null || $record->esDelAlcanceDe($user) ? Response::allow() : Response::denyAsNotFound(),
            default => Response::deny(),
        };
    }
}
