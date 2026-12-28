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

    /**
     * Con cifras significativas, para valores intermedios como las
     * incertidumbres estándar: 0,28867513 → «0,289»; 0,0000291 → «0,0000291».
     */
    public static function cifras(mixed $valor, int $significativas = 3): string
    {
        if (! is_numeric($valor)) {
            return '—';
        }

        $numero = (float) $valor;

        if ($numero == 0.0) {
            return '0';
        }

        $decimales = max(0, $significativas - 1 - (int) floor(log10(abs($numero))));

        return self::formato(round($numero, $decimales), min($decimales, 10));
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
