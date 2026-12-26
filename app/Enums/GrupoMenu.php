<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Grupos del menú del panel, en el orden en que se muestran.
 * Los del negocio primero; Administración siempre al final.
 */
enum GrupoMenu implements HasLabel
{
    case Recepcion;
    case Laboratorio;
    case Certificacion;
    case Clientes;
    case Administracion;

    public function getLabel(): string
    {
        return match ($this) {
            self::Recepcion => 'Recepción',
            self::Laboratorio => 'Laboratorio',
            self::Certificacion => 'Certificación',
            self::Clientes => 'Clientes',
            self::Administracion => 'Administración',
        };
    }
}
