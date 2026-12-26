<?php

namespace App\Filament\Resources;

use Filament\Resources\Resource;

/**
 * Base de todos los recursos del panel: el menú sigue a la autorización.
 *
 * Filament, por defecto, muestra en el menú recursos que luego responden 403.
 * Aquí una opción solo aparece si la persona puede entrar (`canAccess()`, que
 * consulta `viewAny` de la política del modelo).
 */
abstract class RecursoBase extends Resource
{
    public static function shouldRegisterNavigation(): bool
    {
        return parent::shouldRegisterNavigation() && static::canAccess();
    }
}
