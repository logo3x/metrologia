<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** El sistema no hace cotizaciones: solo lleva su estado y el documento. */
enum EstadoCotizacion: string implements HasColor, HasLabel
{
    case Pendiente = 'pendiente';
    case Enviada = 'enviada';
    case Aprobada = 'aprobada';
    case Rechazada = 'rechazada';
    case NoAplica = 'no_aplica';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::Enviada => 'Enviada al cliente',
            self::Aprobada => 'Aprobada',
            self::Rechazada => 'Rechazada',
            self::NoAplica => 'No aplica',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pendiente => 'gray',
            self::Enviada => 'info',
            self::Aprobada => 'success',
            self::Rechazada => 'danger',
            self::NoAplica => 'gray',
        };
    }
}
