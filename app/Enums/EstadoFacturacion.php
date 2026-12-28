<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** El sistema no factura: solo lleva el estado y el documento adjunto. */
enum EstadoFacturacion: string implements HasColor, HasLabel
{
    case Pendiente = 'pendiente';
    case Facturada = 'facturada';
    case NoAplica = 'no_aplica';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::Facturada => 'Facturada',
            self::NoAplica => 'No aplica',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pendiente => 'gray',
            self::Facturada => 'success',
            self::NoAplica => 'gray',
        };
    }
}
