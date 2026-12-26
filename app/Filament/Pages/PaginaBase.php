<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

/**
 * Base de las páginas sueltas del panel: aparecen en el menú solo si la
 * persona puede entrar. Cada página define `canAccess()`; por defecto,
 * nadie (una página nueva sin permisos explícitos queda cerrada).
 */
abstract class PaginaBase extends Page
{
    public static function canAccess(): bool
    {
        return false;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return parent::shouldRegisterNavigation() && static::canAccess();
    }
}
