<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Acreditación ONAC del laboratorio (config `laboratorio.acreditacion`).
 *
 * Sin fecha de vencimiento configurada se toma como vigente (no hay con qué
 * compararla); `sistema:revisar` avisa que falta.
 */
class Acreditacion
{
    public static function numero(): ?string
    {
        $numero = config('laboratorio.acreditacion.numero');

        return filled($numero) ? (string) $numero : null;
    }

    public static function norma(): string
    {
        return (string) config('laboratorio.acreditacion.norma', 'ISO/IEC 17025:2017');
    }

    public static function vencimiento(): ?CarbonImmutable
    {
        $fecha = config('laboratorio.acreditacion.vencimiento');

        if (blank($fecha)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', (string) $fecha) ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    /** La fecha configurada no se pudo leer como AAAA-MM-DD. */
    public static function vencimientoInvalido(): bool
    {
        return filled(config('laboratorio.acreditacion.vencimiento')) && self::vencimiento() === null;
    }

    /** El laboratorio tiene número y la acreditación no ha vencido en esa fecha (hoy, si no se indica). */
    public static function vigente(?CarbonInterface $fecha = null): bool
    {
        if (self::numero() === null || self::vencimientoInvalido()) {
            return false;
        }

        $vencimiento = self::vencimiento();

        return $vencimiento === null || ($fecha ?? today())->copy()->startOfDay()->lte($vencimiento);
    }

    /** Días que faltan para el vencimiento (negativo si ya venció); null sin fecha. */
    public static function diasParaVencer(?CarbonInterface $fecha = null): ?int
    {
        $vencimiento = self::vencimiento();

        if ($vencimiento === null) {
            return null;
        }

        return (int) ($fecha ?? today())->copy()->startOfDay()->diffInDays($vencimiento, false);
    }
}
