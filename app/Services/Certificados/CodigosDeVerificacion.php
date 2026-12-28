<?php

namespace App\Services\Certificados;

use App\Models\Certificado;
use RuntimeException;

/**
 * Códigos de verificación `VER-XXXXX` para escribir a mano: sin caracteres
 * que se confunden (0/O, 1/I/L). 31 símbolos en 5 posiciones dan unos 28
 * millones de combinaciones; la consulta pública además tiene límite de
 * intentos.
 */
class CodigosDeVerificacion
{
    public const ALFABETO = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public const LONGITUD = 5;

    public function nuevo(): string
    {
        for ($intento = 0; $intento < 20; $intento++) {
            $codigo = 'VER-'.$this->aleatorio();

            if (! Certificado::query()->where('codigo_verificacion', $codigo)->exists()) {
                return $codigo;
            }
        }

        throw new RuntimeException('No se pudo generar un código de verificación único.');
    }

    private function aleatorio(): string
    {
        $ultimo = strlen(self::ALFABETO) - 1;
        $codigo = '';

        for ($i = 0; $i < self::LONGITUD; $i++) {
            $codigo .= self::ALFABETO[random_int(0, $ultimo)];
        }

        return $codigo;
    }
}
