<?php

namespace App\Services\EnlacesCortos;

use App\Models\EnlaceCorto;
use App\Models\User;
use App\Services\Certificados\CodigosDeVerificacion;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Sistema propio de URL corta, sin depender de un acortador externo.
 *
 * - Base corta: el dominio del laboratorio sin «https://» (LAB_URL_CORTA o,
 *   si no se configura, APP_URL). Es lo que se imprime en etiquetas,
 *   certificados y actas para escribirlo a mano.
 * - Rutas cortas fijas: /v (verificar certificado), /v/{código} (QR),
 *   /s/{código de OT} (seguimiento con el código ya puesto).
 * - Enlaces cortos /e/{código}: los crea el personal para cualquier destino
 *   web o el sistema para un registro; redirigen y cuentan visitas. Se pueden
 *   desactivar o poner a vencer.
 */
class EnlacesCortos
{
    /** Largo del código generado: 31^6 ≈ 887 millones de combinaciones. */
    public const LARGO_CODIGO = 6;

    public const FORMATO_CODIGO_PROPIO = '/^[A-Z0-9][A-Z0-9-]{2,29}$/';

    /** Dominio corto sin esquema ni barra final: «metrologia.sytes.net». */
    public static function base(): string
    {
        $configurada = trim((string) config('laboratorio.url_corta'));
        $base = $configurada !== '' ? $configurada : (string) config('app.url');

        $base = (string) preg_replace('#^https?://#i', '', rtrim($base, '/'));

        // Compatibilidad: antes LAB_URL_CORTA traía la ruta de verificación.
        return (string) preg_replace('#/v$#', '', $base);
    }

    /** Lo que se imprime para verificar a mano: «metrologia.sytes.net/v». */
    public static function verificacion(): string
    {
        return self::base().'/v';
    }

    /** Para imprimir el seguimiento de una OT: «metrologia.sytes.net/s/MET-2026-00001». */
    public static function seguimiento(string $codigoOrden): string
    {
        return self::base().'/s/'.$codigoOrden;
    }

    /** URL completa del enlace (con esquema), para QR y correos. */
    public static function url(EnlaceCorto $enlace): string
    {
        return route('enlace', ['codigo' => $enlace->codigo]);
    }

    /** El enlace sin esquema, para imprimir. */
    public static function impreso(EnlaceCorto $enlace): string
    {
        return self::base().'/e/'.$enlace->codigo;
    }

    /**
     * Crea un enlace. Sin código propio, se genera uno sin caracteres que se
     * confundan (0/O, 1/I/L).
     */
    public function crear(string $destino, ?string $titulo = null, ?string $codigo = null, ?CarbonInterface $venceAt = null, ?User $creadoPor = null, ?Model $enlazable = null): EnlaceCorto
    {
        $destino = $this->exigirDestino($destino);
        $codigo = $codigo === null || trim($codigo) === '' ? null : $this->exigirCodigoPropio($codigo);

        $atributos = [
            'destino' => $destino,
            'titulo' => filled($titulo) ? trim($titulo) : null,
            'vence_at' => $venceAt,
            'activo' => true,
            'creado_por' => $creadoPor?->getKey(),
            'enlazable_type' => $enlazable?->getMorphClass(),
            'enlazable_id' => $enlazable?->getKey(),
        ];

        if ($codigo !== null) {
            return EnlaceCorto::query()->create(['codigo' => $codigo, ...$atributos]);
        }

        // Choque improbable con otro código: se reintenta con uno nuevo.
        for ($intento = 1; ; $intento++) {
            try {
                return EnlaceCorto::query()->create(['codigo' => $this->generarCodigo(), ...$atributos]);
            } catch (UniqueConstraintViolationException $e) {
                if ($intento >= 5) {
                    throw $e;
                }
            }
        }
    }

    /** El enlace del sistema para un registro; lo crea la primera vez. */
    public function para(Model $enlazable, string $destino, ?string $titulo = null): EnlaceCorto
    {
        $existente = EnlaceCorto::query()
            ->where('enlazable_type', $enlazable->getMorphClass())
            ->where('enlazable_id', $enlazable->getKey())
            ->where('destino', $destino)
            ->first();

        return $existente ?? $this->crear($destino, $titulo, enlazable: $enlazable);
    }

    /**
     * Destino de un código disponible, contando la visita; null si no existe,
     * está inactivo o venció.
     */
    public function resolver(string $codigo): ?string
    {
        $enlace = EnlaceCorto::query()->disponibles()->where('codigo', mb_strtoupper(trim($codigo)))->first();

        if ($enlace === null) {
            return null;
        }

        // Sin eventos del modelo: una visita no es un cambio que auditar.
        EnlaceCorto::query()->whereKey($enlace->getKey())->toBase()->increment('visitas', 1, ['ultima_visita_at' => now()]);

        return $enlace->destino;
    }

    public function exigirDestino(string $destino): string
    {
        $destino = trim($destino);

        if (! filter_var($destino, FILTER_VALIDATE_URL) || ! preg_match('#^https?://#i', $destino)) {
            throw ValidationException::withMessages(['destino' => 'El destino debe ser una dirección web completa (https://...).']);
        }

        return $destino;
    }

    public function exigirCodigoPropio(string $codigo): string
    {
        $codigo = mb_strtoupper(trim($codigo));

        if (! preg_match(self::FORMATO_CODIGO_PROPIO, $codigo)) {
            throw ValidationException::withMessages(['codigo' => 'El código lleva de 3 a 30 letras, números o guiones, sin espacios ni tildes.']);
        }

        if (EnlaceCorto::query()->where('codigo', $codigo)->exists()) {
            throw ValidationException::withMessages(['codigo' => 'Ese código ya está en uso.']);
        }

        return $codigo;
    }

    private function generarCodigo(): string
    {
        $alfabeto = CodigosDeVerificacion::ALFABETO;
        $codigo = '';

        for ($i = 0; $i < self::LARGO_CODIGO; $i++) {
            $codigo .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
        }

        return $codigo;
    }
}
