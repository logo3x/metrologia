<?php

namespace App\Support;

/**
 * NIT colombiano: normalización y dígito de verificación (algoritmo de la
 * DIAN, módulo 11 con los pesos primos 3, 7, 13, …, 71 desde la derecha).
 */
class Nit
{
    private const PESOS = [3, 7, 13, 17, 19, 23, 29, 37, 41, 43, 47, 53, 59, 67, 71];

    /**
     * Separa número y dígito de lo que escribió la persona:
     * «900.123.456-8» → ['900123456', 8]; «900123456» → ['900123456', null].
     * Devuelve null si no se puede leer como NIT.
     *
     * @return array{0: string, 1: int|null}|null
     */
    public static function leer(?string $texto): ?array
    {
        $texto = preg_replace('/[\s.,]+/u', '', (string) $texto);

        if (! preg_match('/^(\d{5,15})(?:-(\d))?$/', $texto, $m)) {
            return null;
        }

        return [$m[1], isset($m[2]) ? (int) $m[2] : null];
    }

    public static function digitoVerificacion(string $numero): int
    {
        $suma = 0;
        foreach (array_reverse(str_split($numero)) as $i => $digito) {
            $suma += (int) $digito * self::PESOS[$i];
        }

        $residuo = $suma % 11;

        return $residuo > 1 ? 11 - $residuo : $residuo;
    }

    /**
     * NIT para imprimir en los documentos: «900179369-6» → «900.179.369-6».
     * Si no se puede leer como NIT se deja tal cual; vacío, null.
     */
    public static function paraMostrar(?string $texto): ?string
    {
        if (blank($texto)) {
            return null;
        }

        $leido = self::leer($texto);

        return $leido === null ? trim($texto) : self::formatear(...$leido);
    }

    /** «900123456» → «900.123.456-8». */
    public static function formatear(string $numero, ?int $digito = null): string
    {
        $digito ??= self::digitoVerificacion($numero);

        return number_format((int) $numero, 0, ',', '.').'-'.$digito;
    }
}
