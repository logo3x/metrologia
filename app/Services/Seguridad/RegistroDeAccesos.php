<?php

namespace App\Services\Seguridad;

use App\Models\User;

/**
 * Historial de accesos (log `acceso` de activity_log): entradas, fallos,
 * bloqueos y cambios de contraseña, con canal e IP. Se consulta en
 * Administración → Historial de accesos y se purga a los 365 días.
 */
class RegistroDeAccesos
{
    public const ENTRADA = 'entrada';

    public const FALLO = 'fallo';

    public const BLOQUEO = 'bloqueo';

    public const DESBLOQUEO = 'desbloqueo';

    public const CONTRASENA = 'contrasena';

    public const RESTABLECIDA = 'restablecida';

    public const ANULADA = 'anulada';

    public const DESCRIPCIONES = [
        self::ENTRADA => 'Entró',
        self::FALLO => 'Contraseña equivocada',
        self::BLOQUEO => 'Cuenta bloqueada',
        self::DESBLOQUEO => 'Desbloqueada a mano',
        self::CONTRASENA => 'Cambió su contraseña',
        self::RESTABLECIDA => 'Contraseña puesta por otra persona',
        self::ANULADA => 'Contraseña temporal anulada',
    ];

    /**
     * @param  User|null  $cuenta  La cuenta afectada (null si no corresponde a ninguna).
     * @param  string  $identificador  El correo o la cédula con que se identificó.
     * @param  User|null  $causante  Quién lo hizo, si no fue la propia cuenta.
     */
    public function anotar(
        string $evento,
        ?User $cuenta,
        string $canal = 'panel',
        ?string $identificador = null,
        ?User $causante = null,
        array $extra = [],
    ): void {
        $actividad = activity('acceso')
            ->event($evento)
            ->withProperties([
                'correo' => $identificador ?? $cuenta?->email ?? $cuenta?->documento_identidad,
                'ip' => request()->ip(),
                'canal' => $canal,
                ...$extra,
            ]);

        if ($cuenta !== null) {
            $actividad->performedOn($cuenta);
        }

        $actividad->causedBy($causante ?? $cuenta);

        $actividad->log(self::DESCRIPCIONES[$evento] ?? $evento);
    }
}
