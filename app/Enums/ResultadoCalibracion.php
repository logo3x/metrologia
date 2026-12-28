<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Declaración de conformidad, si el cliente la pidió (ISO/IEC 17025, 7.8.6). */
enum ResultadoCalibracion: string implements HasColor, HasLabel
{
    case Conforme = 'conforme';
    case NoConforme = 'no_conforme';
    case NoAplica = 'no_aplica';

    public function getLabel(): string
    {
        return match ($this) {
            self::Conforme => 'Conforme',
            self::NoConforme => 'No conforme',
            self::NoAplica => 'Sin declaración de conformidad',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Conforme => 'success',
            self::NoConforme => 'danger',
            self::NoAplica => 'gray',
        };
    }
}
