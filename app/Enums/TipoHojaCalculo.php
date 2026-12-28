<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Cómo se toman las lecturas de cada punto en la hoja de cálculo de una
 * magnitud. El presupuesto de incertidumbre es el mismo (GUM); la histéresis
 * solo existe cuando se mide subiendo y bajando.
 */
enum TipoHojaCalculo: string implements HasDescription, HasLabel
{
    case Comparacion = 'comparacion';
    case Histeresis = 'histeresis';

    public function getLabel(): string
    {
        return match ($this) {
            self::Comparacion => 'Comparación directa',
            self::Histeresis => 'Comparación en ascenso y descenso',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Comparacion => 'Lecturas del instrumento frente al patrón en cada punto (temperatura, eléctrica, dimensional, masa...).',
            self::Histeresis => 'Lecturas subiendo y bajando en cada punto; suma la histéresis al presupuesto (presión, par torsional...).',
        };
    }

    public function conDescenso(): bool
    {
        return $this === self::Histeresis;
    }
}
