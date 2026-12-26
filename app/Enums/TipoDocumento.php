<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum TipoDocumento: string implements HasLabel
{
    case Nit = 'NIT';
    case Cedula = 'CC';
    case CedulaExtranjeria = 'CE';
    case Pasaporte = 'PAS';

    public function getLabel(): string
    {
        return match ($this) {
            self::Nit => 'NIT',
            self::Cedula => 'Cédula de ciudadanía',
            self::CedulaExtranjeria => 'Cédula de extranjería',
            self::Pasaporte => 'Pasaporte',
        };
    }

    public function abreviatura(): string
    {
        return $this->value;
    }
}
