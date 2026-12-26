<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Roles del sistema. El valor es el nombre interno (tabla `roles`); en
 * pantalla siempre se muestra la etiqueta.
 */
enum RolSistema: string implements HasLabel
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case Recepcion = 'recepcion';
    case Metrologo = 'metrologo';
    case DirectorTecnico = 'director_tecnico';
    case Cliente = 'cliente';

    public function getLabel(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Superadministrador',
            self::Admin => 'Administrador',
            self::Recepcion => 'Recepción',
            self::Metrologo => 'Metrólogo',
            self::DirectorTecnico => 'Director técnico',
            self::Cliente => 'Cliente',
        };
    }

    /** Traduce un nombre interno de rol; si no es del sistema, lo deja igual. */
    public static function etiqueta(string $nombre): string
    {
        return self::tryFrom($nombre)?->getLabel() ?? $nombre;
    }

    /** Roles que ven todo el laboratorio y administran la plataforma. */
    public static function administradores(): array
    {
        return [self::SuperAdmin, self::Admin];
    }

    /** Roles del personal del laboratorio (entran al panel /admin). */
    public static function personalDelLaboratorio(): array
    {
        return [self::SuperAdmin, self::Admin, self::Recepcion, self::Metrologo, self::DirectorTecnico];
    }
}
