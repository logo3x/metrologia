<?php

namespace App\Services\Calibraciones;

use App\Enums\ResultadoCalibracion;
use App\Enums\TipoHojaCalculo;
use App\Models\Calibracion;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Hoja de cálculo de una calibración por comparación (RF-08), según la GUM
 * (JCGM 100:2008).
 *
 * En cada punto:
 * - Promedio de las lecturas del instrumento y error = promedio − referencia.
 * - Repetibilidad: desviación estándar s de las lecturas; u = s / √n (tipo A).
 * - Resolución del instrumento: u = d / √12 (rectangular).
 * - Patrón: u = U del certificado del patrón / su k.
 * - Histéresis (si se mide subiendo y bajando): h = |prom. bajando −
 *   prom. subiendo|; u = h / √12.
 * - Otras contribuciones (deriva, temperatura...), absolutas o en % del valor.
 * - u combinada = √Σu²; U = k · u, redondeada hacia arriba a dos cifras
 *   significativas.
 *
 * Regla de decisión (ILAC-G8:09/2019, aceptación con banda de guarda w = U):
 * el punto es conforme si |error| + U ≤ EMP. Si |error| ≤ EMP pero no cabe la
 * incertidumbre, queda en zona de guarda y no se declara conforme.
 */
final class HojaDeCalculo
{
    public const MAXIMO_LECTURAS = 5;

    public const K_POR_DEFECTO = 2.0;

    public const CONFORME = 'conforme';

    public const NO_CONFORME = 'no_conforme';

    public const ZONA_DE_GUARDA = 'zona_guarda';

    /**
     * @param  list<array{descripcion: string, valor: float, relativa: bool}>  $contribuciones
     */
    public function __construct(
        public readonly TipoHojaCalculo $tipo = TipoHojaCalculo::Comparacion,
        public readonly ?float $resolucion = null,
        public readonly ?float $incertidumbrePatron = null,
        public readonly float $kPatron = self::K_POR_DEFECTO,
        public readonly float $k = self::K_POR_DEFECTO,
        public readonly ?float $emp = null,
        public readonly array $contribuciones = [],
    ) {}

    /**
     * Desde los datos del formulario (o del modo campo), validándolos.
     *
     * @param  array<string, mixed>  $datos
     */
    public static function desdeDatos(array $datos, TipoHojaCalculo $tipo): self
    {
        $resolucion = self::aNumero($datos['resolucion'] ?? null);
        $incertidumbrePatron = self::aNumero($datos['incertidumbre_patron'] ?? null);
        $kPatron = self::aNumero($datos['k_patron'] ?? null) ?? self::K_POR_DEFECTO;
        $k = self::aNumero($datos['factor_cobertura'] ?? null) ?? self::K_POR_DEFECTO;
        $emp = self::aNumero($datos['emp'] ?? null);

        $errores = array_filter([
            'resolucion' => $resolucion !== null && $resolucion < 0 ? 'La resolución no puede ser negativa.' : null,
            'incertidumbre_patron' => $incertidumbrePatron !== null && $incertidumbrePatron < 0 ? 'La incertidumbre del patrón no puede ser negativa.' : null,
            'k_patron' => $kPatron < 1 || $kPatron > 4 ? 'El k del patrón debe estar entre 1 y 4.' : null,
            'factor_cobertura' => $k < 1 || $k > 4 ? 'El factor de cobertura debe estar entre 1 y 4.' : null,
            'emp' => $emp !== null && $emp <= 0 ? 'El error máximo permitido debe ser mayor que cero.' : null,
        ]);

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }

        return new self($tipo, $resolucion, $incertidumbrePatron, $kPatron, $k, $emp, self::normalizarContribuciones($datos['contribuciones'] ?? []));
    }

    public static function deCalibracion(Calibracion $calibracion): self
    {
        return new self(
            $calibracion->tipo_hoja ?? TipoHojaCalculo::Comparacion,
            self::aNumero($calibracion->resolucion),
            self::aNumero($calibracion->incertidumbre_patron),
            self::aNumero($calibracion->k_patron) ?? self::K_POR_DEFECTO,
            self::aNumero($calibracion->factor_cobertura) ?? self::K_POR_DEFECTO,
            self::aNumero($calibracion->emp),
            self::normalizarContribuciones($calibracion->contribuciones ?? []),
        );
    }

    /**
     * Calcula todos los puntos. Siempre en el servidor: lo que llegue
     * calculado del navegador no cuenta.
     *
     * @param  array<int, array<string, mixed>>  $puntos
     * @return list<array<string, mixed>>
     */
    public function calcular(array $puntos): array
    {
        $resultado = [];

        foreach (array_values($puntos) as $numero => $punto) {
            $resultado[] = $this->calcularPunto($punto, $numero + 1);
        }

        return $resultado;
    }

    /**
     * Resultado global si hay EMP: conforme solo si todos los puntos lo son.
     *
     * @param  list<array<string, mixed>>  $calculados
     */
    public static function resultado(array $calculados, ?float $emp): ?ResultadoCalibracion
    {
        if ($emp === null || $calculados === []) {
            return null;
        }

        return collect($calculados)->every(fn (array $p) => ($p['conformidad'] ?? null) === self::CONFORME)
            ? ResultadoCalibracion::Conforme
            : ResultadoCalibracion::NoConforme;
    }

    /** Dos cifras significativas, siempre hacia arriba (GUM 7.2.6). */
    public static function redondearIncertidumbre(float $valor): float
    {
        if ($valor <= 0) {
            return 0.0;
        }

        $factor = 10 ** (1 - (int) floor(log10($valor)));

        return round(ceil(round($valor * $factor, 9)) / $factor, 12);
    }

    /** Acepta coma decimal: «1,25» es 1.25. */
    public static function aNumero(mixed $valor): ?float
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (is_int($valor) || is_float($valor)) {
            return (float) $valor;
        }

        $valor = str_replace(',', '.', trim((string) $valor));

        return is_numeric($valor) ? (float) $valor : null;
    }

    /** El primer número de un texto: «0,1 psi» → 0.1 (resolución del instrumento). */
    public static function primerNumero(?string $texto): ?float
    {
        if (blank($texto) || ! preg_match('/\d+(?:[.,]\d+)?/', $texto, $coincidencia)) {
            return null;
        }

        return self::aNumero($coincidencia[0]);
    }

    /** Etiqueta de la conformidad de un punto. */
    public static function etiquetaConformidad(?string $conformidad): ?string
    {
        return match ($conformidad) {
            self::CONFORME => 'Conforme',
            self::NO_CONFORME => 'No conforme',
            self::ZONA_DE_GUARDA => 'Zona de guarda',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $punto
     * @return array<string, mixed>
     */
    private function calcularPunto(array $punto, int $numero): array
    {
        $referencia = self::aNumero($punto['referencia'] ?? null);
        $subiendo = self::lecturas($punto['lecturas'] ?? []);
        $bajando = $this->tipo->conDescenso() ? self::lecturas($punto['lecturas_descenso'] ?? []) : collect();

        if ($referencia === null || $subiendo->isEmpty()) {
            throw ValidationException::withMessages(['puntos' => "El punto {$numero} necesita el valor de referencia y al menos una lectura."]);
        }

        if ($this->tipo->conDescenso() && $bajando->isEmpty()) {
            throw ValidationException::withMessages(['puntos' => "El punto {$numero} necesita al menos una lectura en descenso."]);
        }

        if ($subiendo->count() > self::MAXIMO_LECTURAS || $bajando->count() > self::MAXIMO_LECTURAS) {
            throw ValidationException::withMessages(['puntos' => 'Máximo '.self::MAXIMO_LECTURAS.' lecturas por punto.']);
        }

        $todas = $subiendo->concat($bajando);
        $promedio = (float) $todas->avg();
        $error = $promedio - $referencia;

        // Repetibilidad: la serie con más dispersión, para no esconderla.
        [$desviacion, $n] = collect([$subiendo, $bajando])
            ->filter(fn (Collection $serie) => $serie->count() > 1)
            ->map(fn (Collection $serie) => [self::desviacionEstandar($serie), $serie->count()])
            ->sortByDesc(fn (array $par) => $par[0])
            ->first() ?? [null, 1];

        $histeresis = $bajando->isNotEmpty() ? abs((float) $bajando->avg() - (float) $subiendo->avg()) : null;
        $incertidumbrePatron = self::aNumero($punto['incertidumbre_patron'] ?? null) ?? $this->incertidumbrePatron;

        $contribuciones = [
            'repetibilidad' => $desviacion !== null ? $desviacion / sqrt($n) : 0.0,
            'resolucion' => $this->resolucion !== null ? $this->resolucion / sqrt(12) : 0.0,
            'patron' => $incertidumbrePatron !== null ? $incertidumbrePatron / $this->kPatron : 0.0,
            'histeresis' => $histeresis !== null ? $histeresis / sqrt(12) : null,
            'adicionales' => $this->contribuciones === [] ? null : sqrt(collect($this->contribuciones)
                ->map(fn (array $c) => ($c['relativa'] ? $c['valor'] / 100 * abs($referencia) : $c['valor']) ** 2)
                ->sum()),
        ];

        $combinada = sqrt(collect($contribuciones)->filter(fn (?float $u) => $u !== null)->map(fn (float $u) => $u ** 2)->sum());
        $expandida = $combinada > 0 ? self::redondearIncertidumbre($this->k * $combinada) : null;

        return [
            'referencia' => $referencia,
            'lecturas' => $subiendo->all(),
            'lecturas_descenso' => $bajando->isEmpty() ? null : $bajando->all(),
            'promedio' => round($promedio, 6),
            'error' => round($error, 6),
            'desviacion' => $desviacion === null ? null : round($desviacion, 6),
            'histeresis' => $histeresis === null ? null : round($histeresis, 6),
            'incertidumbre_patron' => $incertidumbrePatron,
            'contribuciones' => array_map(fn (?float $u) => $u === null ? null : round($u, 10), $contribuciones),
            'incertidumbre_combinada' => round($combinada, 10),
            'k' => $this->k,
            'incertidumbre' => $expandida,
            'conformidad' => $this->conformidad(round($error, 6), $expandida),
        ];
    }

    private function conformidad(float $error, ?float $expandida): ?string
    {
        if ($this->emp === null) {
            return null;
        }

        $error = abs($error);
        $margen = 1e-9;

        return match (true) {
            $error > $this->emp + $margen => self::NO_CONFORME,
            $error + ($expandida ?? 0.0) <= $this->emp + $margen => self::CONFORME,
            default => self::ZONA_DE_GUARDA,
        };
    }

    /** @return Collection<int, float> */
    private static function lecturas(mixed $lecturas): Collection
    {
        return collect(is_array($lecturas) ? $lecturas : [])
            ->map(fn ($l) => is_array($l) ? ($l['valor'] ?? null) : $l)
            ->map(fn ($l) => self::aNumero($l))
            ->filter(fn (?float $l) => $l !== null)
            ->values();
    }

    /** @param  Collection<int, float>  $serie */
    private static function desviacionEstandar(Collection $serie): float
    {
        $promedio = (float) $serie->avg();

        return sqrt($serie->map(fn (float $l) => ($l - $promedio) ** 2)->sum() / ($serie->count() - 1));
    }

    /**
     * @return list<array{descripcion: string, valor: float, relativa: bool}>
     */
    private static function normalizarContribuciones(mixed $contribuciones): array
    {
        return collect(is_array($contribuciones) ? $contribuciones : [])
            ->map(fn ($c) => [
                'descripcion' => trim((string) ($c['descripcion'] ?? '')) ?: 'Otra contribución',
                'valor' => self::aNumero($c['valor'] ?? null),
                'relativa' => filter_var($c['relativa'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ])
            ->filter(fn (array $c) => $c['valor'] !== null && $c['valor'] > 0)
            ->values()
            ->all();
    }
}
