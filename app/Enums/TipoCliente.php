<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TipoCliente: string implements HasColor, HasLabel
{
    case Interno = 'interno';
    case Empresa = 'empresa';
    case Persona = 'persona';

    public function getLabel(): string
    {
        return match ($this) {
            self::Interno => 'Confipetrol (interno)',
            self::Empresa => 'Empresa',
            self::Persona => 'Persona natural',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Interno => 'acento',
            self::Empresa => 'primary',
            self::Persona => 'gray',
        };
    }

    /** @return list<TipoDocumento> */
    public function documentosPermitidos(): array
    {
        return match ($this) {
            self::Interno, self::Empresa => [TipoDocumento::Nit],
            self::Persona => [TipoDocumento::Cedula, TipoDocumento::CedulaExtranjeria, TipoDocumento::Pasaporte],
        };
    }

    /** El cliente interno puede no registrar su NIT; los demás lo necesitan. */
    public function exigeDocumento(): bool
    {
        return $this !== self::Interno;
    }
}
