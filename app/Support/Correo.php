<?php

namespace App\Support;

/**
 * ¿Hay un servidor de correo de verdad? Con `log`, `array` o sin configurar,
 * ningún correo sale: no se ofrece recuperar la contraseña (prometería un
 * correo que no llega) y los avisos se quedan en la campana del panel.
 */
class Correo
{
    private const SIN_SALIDA = ['', 'log', 'array'];

    public static function hayCorreoSaliente(): bool
    {
        return ! in_array((string) config('mail.default'), self::SIN_SALIDA, true);
    }
}
