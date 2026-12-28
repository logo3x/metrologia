<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * Estados del flujo (RF-06), en orden. Cada instrumento de la OT tiene el
 * suyo; la OT va en el estado del instrumento más atrasado. `Anulada` solo
 * aplica a la OT completa y no es parte de la línea de tiempo.
 */
enum EstadoOrden: string implements HasColor, HasIcon, HasLabel
{
    case Recibido = 'recibido';
    case EnEvaluacion = 'en_evaluacion';
    case EnCalibracion = 'en_calibracion';
    case EnRevision = 'en_revision';
    case ListoParaEntrega = 'listo_para_entrega';
    case Entregado = 'entregado';
    case Anulada = 'anulada';

    public function getLabel(): string
    {
        return match ($this) {
            self::Recibido => 'Recibido en laboratorio',
            self::EnEvaluacion => 'En evaluación / cotización',
            self::EnCalibracion => 'En calibración',
            self::EnRevision => 'En revisión técnica',
            self::ListoParaEntrega => 'Listo para entrega',
            self::Entregado => 'Entregado',
            self::Anulada => 'Anulada',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Recibido => 'gray',
            self::EnEvaluacion => 'acento',
            self::EnCalibracion => 'info',
            self::EnRevision => 'warning',
            self::ListoParaEntrega => 'primary',
            self::Entregado => 'success',
            self::Anulada => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Recibido => Heroicon::OutlinedInboxArrowDown,
            self::EnEvaluacion => Heroicon::OutlinedCalculator,
            self::EnCalibracion => Heroicon::OutlinedWrenchScrewdriver,
            self::EnRevision => Heroicon::OutlinedClipboardDocumentCheck,
            self::ListoParaEntrega => Heroicon::OutlinedArchiveBox,
            self::Entregado => Heroicon::OutlinedCheckBadge,
            self::Anulada => Heroicon::OutlinedNoSymbol,
        };
    }

    /** Los seis pasos de la línea de tiempo, en orden. @return list<self> */
    public static function flujo(): array
    {
        return array_values(array_filter(self::cases(), fn (self $e) => $e !== self::Anulada));
    }

    /** Posición en el flujo (0 a 5). */
    public function paso(): int
    {
        return (int) array_search($this, self::flujo(), true);
    }

    public function siguiente(): ?self
    {
        return self::flujo()[$this->paso() + 1] ?? null;
    }

    /** Para los selectores: solo los del flujo. @return array<string, string> */
    public static function opcionesDelFlujo(): array
    {
        return collect(self::flujo())->mapWithKeys(fn (self $e) => [$e->value => $e->getLabel()])->all();
    }
}
