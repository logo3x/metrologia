<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Estado de un patrón, calculado de su vencimiento y sus marcas. */
enum EstadoPatron: string implements HasColor, HasLabel
{
    case Vigente = 'vigente';
    case PorVencer = 'por_vencer';
    case Vencido = 'vencido';
    case EnMantenimiento = 'en_mantenimiento';
    case Inactivo = 'inactivo';

    public function getLabel(): string
    {
        return match ($this) {
            self::Vigente => 'Vigente',
            self::PorVencer => 'Por vencer',
            self::Vencido => 'Vencido',
            self::EnMantenimiento => 'En mantenimiento',
            self::Inactivo => 'Inactivo',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Vigente => 'success',
            self::PorVencer => 'warning',
            self::Vencido => 'danger',
            self::EnMantenimiento => 'gray',
            self::Inactivo => 'gray',
        };
    }

    /** Se puede usar en una calibración. */
    public function usable(): bool
    {
        return in_array($this, [self::Vigente, self::PorVencer], true);
    }
}
