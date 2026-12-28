<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Resultado de cada punto del checklist de recepción (RF-03). */
enum ResultadoInspeccion: string implements HasColor, HasLabel
{
    case Bien = 'bien';
    case ConNovedad = 'novedad';
    case NoAplica = 'no_aplica';

    public function getLabel(): string
    {
        return match ($this) {
            self::Bien => 'Bien',
            self::ConNovedad => 'Con novedad',
            self::NoAplica => 'No aplica',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Bien => 'success',
            self::ConNovedad => 'danger',
            self::NoAplica => 'gray',
        };
    }
}
