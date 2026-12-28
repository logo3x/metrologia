<?php

namespace App\Support;

/** Números de la hoja de cálculo en formato colombiano, sin ceros sobrantes. */
class Numero
{
    /** 10.020000 → «10,02»; null → «—». */
    public static function formato(mixed $valor, int $decimales = 6, string $vacio = '—'): string
    {
        if ($valor === null || $valor === '' || ! is_numeric($valor)) {
            return $vacio;
        }

        $texto = rtrim(rtrim(number_format((float) $valor, $decimales, ',', '.'), '0'), ',');

        return $texto === '-0' ? '0' : $texto;
    }

    /** Con signo: «+0,02», «−0,01», «0». */
    public static function conSigno(mixed $valor, int $decimales = 6): string
    {
        $texto = self::formato($valor, $decimales);

        return match (true) {
            ! is_numeric($valor) => $texto,
            (float) $valor > 0 && $texto !== '0' => '+'.$texto,
            (float) $valor < 0 => '−'.ltrim($texto, '-'),
            default => $texto,
        };
    }

    /**
     * Decimales con que se expresa un resultado: los de su incertidumbre
     * (0,11 → 2; 1,3 → 1; 1300 → 0). Sin incertidumbre, null.
     */
    public static function decimalesDe(mixed $incertidumbre): ?int
    {
        if (! is_numeric($incertidumbre) || (float) $incertidumbre <= 0) {
            return null;
        }

        $texto = rtrim(rtrim(number_format((float) $incertidumbre, 10, '.', ''), '0'), '.');
        $punto = strpos($texto, '.');

        return $punto === false ? 0 : strlen($texto) - $punto - 1;
    }
}
