<?php

namespace App\Services\Seguridad;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Activitylog\Models\Activity;

/**
 * 5 contraseñas equivocadas seguidas cierran la cuenta 15 minutos.
 *
 * Se cuenta por cuenta, no por IP: probar desde varias conexiones no da más
 * intentos, y el correo y la cédula de la misma persona suman en la misma
 * clave. Lo que no corresponde a ninguna cuenta se cuenta por el texto, en
 * otro espacio de claves, para que la respuesta no delate si la cuenta existe.
 */
class BloqueoDeCuenta
{
    public const INTENTOS = 5;

    public const MINUTOS = 15;

    public function __construct(private readonly RegistroDeAccesos $registro) {}

    public function clave(string $identificador, ?User $cuenta = null): string
    {
        $cuenta ??= User::query()->porIdentificador($identificador)->first();

        if ($cuenta !== null) {
            return 'bloqueo-cuenta:usuario:'.$cuenta->getKey();
        }

        $texto = str_contains($identificador, '@')
            ? mb_strtolower(trim($identificador))
            : (User::normalizarDocumento($identificador) ?? '');

        return 'bloqueo-cuenta:texto:'.sha1($texto);
    }

    public function estaBloqueada(string $clave): bool
    {
        return RateLimiter::tooManyAttempts($clave.':cerrada', 1);
    }

    public function segundosRestantes(string $clave): int
    {
        return RateLimiter::availableIn($clave.':cerrada');
    }

    public function minutosRestantes(string $clave): int
    {
        return max(1, (int) ceil($this->segundosRestantes($clave) / 60));
    }

    /** Anota el fallo; al quinto seguido cierra la cuenta 15 minutos desde ese momento. */
    public function registrarFallo(string $identificador, string $canal = 'panel'): void
    {
        $cuenta = User::query()->porIdentificador($identificador)->first();
        $clave = $this->clave($identificador, $cuenta);

        $this->registro->anotar(RegistroDeAccesos::FALLO, $cuenta, $canal, $identificador);

        RateLimiter::hit($clave, self::MINUTOS * 60);

        if (RateLimiter::attempts($clave) >= self::INTENTOS) {
            RateLimiter::clear($clave);
            RateLimiter::hit($clave.':cerrada', self::MINUTOS * 60);
            $this->registro->anotar(RegistroDeAccesos::BLOQUEO, $cuenta, $canal, $identificador);
        }
    }

    public function limpiar(User $cuenta): void
    {
        $clave = 'bloqueo-cuenta:usuario:'.$cuenta->getKey();
        RateLimiter::clear($clave);
        RateLimiter::clear($clave.':cerrada');
    }

    public function desbloquear(User $cuenta, User $quien): void
    {
        $this->limpiar($cuenta);
        $this->registro->anotar(RegistroDeAccesos::DESBLOQUEO, $cuenta, causante: $quien);
    }

    /**
     * Cuentas cerradas ahora. El limitador no deja listar sus claves: se parte
     * de los bloqueos anotados en los últimos 15 minutos y se comprueba cada uno.
     *
     * @return Collection<int, array{cuenta: User, minutos: int}>
     */
    public function cuentasBloqueadas(): Collection
    {
        return Activity::query()
            ->where('log_name', 'acceso')
            ->where('event', RegistroDeAccesos::BLOQUEO)
            ->where('subject_type', (new User)->getMorphClass())
            ->where('created_at', '>=', now()->subMinutes(self::MINUTOS))
            ->distinct()
            ->pluck('subject_id')
            ->map(fn ($id) => User::find($id))
            ->filter()
            ->filter(fn (User $cuenta) => $this->estaBloqueada('bloqueo-cuenta:usuario:'.$cuenta->getKey()))
            ->map(fn (User $cuenta) => [
                'cuenta' => $cuenta,
                'minutos' => $this->minutosRestantes('bloqueo-cuenta:usuario:'.$cuenta->getKey()),
            ])
            ->values();
    }
}
