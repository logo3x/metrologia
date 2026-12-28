<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Ciclo del registro de calibración (RF-09). */
enum EstadoCalibracion: string implements HasColor, HasLabel
{
    case Borrador = 'borrador';
    case EnRevision = 'en_revision';
    case Devuelta = 'devuelta';
    case Aprobada = 'aprobada';

    public function getLabel(): string
    {
        return match ($this) {
            self::Borrador => 'En curso',
            self::EnRevision => 'En revisión',
            self::Devuelta => 'Devuelta para corregir',
            self::Aprobada => 'Aprobada',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Borrador => 'info',
            self::EnRevision => 'warning',
            self::Devuelta => 'danger',
            self::Aprobada => 'success',
        };
    }

    /** El metrólogo puede editarla. */
    public function editable(): bool
    {
        return in_array($this, [self::Borrador, self::Devuelta], true);
    }
}
