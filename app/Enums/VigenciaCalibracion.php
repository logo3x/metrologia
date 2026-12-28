<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Semáforo de la calibración de un equipo según su certificado: vigente
 * (verde), por vencer en 30 días (amarillo), vencida (rojo), anulada, sin
 * fecha de próxima calibración o sin certificado.
 */
enum VigenciaCalibracion: string implements HasColor, HasIcon, HasLabel
{
    case Vigente = 'vigente';
    case PorVencer = 'por_vencer';
    case Vencida = 'vencida';
    case Anulada = 'anulada';
    case SinVencimiento = 'sin_vencimiento';
    case SinCertificado = 'sin_certificado';

    /** Días antes del vencimiento en que pasa a amarillo. */
    public const DIAS_POR_VENCER = 30;

    public function getLabel(): string
    {
        return match ($this) {
            self::Vigente => 'Vigente',
            self::PorVencer => 'Por vencer',
            self::Vencida => 'Vencida',
            self::Anulada => 'Anulado',
            self::SinVencimiento => 'Sin fecha de vencimiento',
            self::SinCertificado => 'Sin certificado',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Vigente, self::SinVencimiento => 'success',
            self::PorVencer => 'warning',
            self::Vencida, self::Anulada => 'danger',
            self::SinCertificado => 'gray',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Vigente, self::SinVencimiento => 'heroicon-o-check-badge',
            self::PorVencer => 'heroicon-o-clock',
            self::Vencida => 'heroicon-o-exclamation-triangle',
            self::Anulada => 'heroicon-o-no-symbol',
            self::SinCertificado => 'heroicon-o-minus-circle',
        };
    }

    /** Color en hexadecimal, para las páginas públicas y el PDF. */
    public function hex(): string
    {
        return match ($this) {
            self::Vigente, self::SinVencimiento => '#15803d',
            self::PorVencer => '#b45309',
            self::Vencida, self::Anulada => '#b91c1c',
            self::SinCertificado => '#64748b',
        };
    }
}
