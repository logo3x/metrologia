<?php

namespace App\Services\Seguridad;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Los tres caminos por los que cambia una contraseña, cada uno con su efecto
 * sobre las sesiones y su anotación en el historial de accesos.
 */
class CambioDeContrasena
{
    public function __construct(private readonly RegistroDeAccesos $registro) {}

    /**
     * La cambia la dueña (pantalla de cambio, su propia ficha o el enlace del
     * correo): deja de ser temporal, se mantiene la sesión desde la que se
     * cambió y las demás sesiones caen.
     */
    public function hechoPorLaDuena(User $user, string $nueva, string $canal = 'panel'): void
    {
        $user->forceFill(['password' => $nueva, 'debe_cambiar_contrasena' => false])->save();

        if (Auth::id() === $user->getKey() && request()->hasSession()) {
            // AuthenticateSession compara este hash en cada petición: sin
            // reescribirlo, la propia sesión se cerraría al siguiente clic.
            request()->session()->put('password_hash_'.Auth::getDefaultDriver(), $user->getAuthPassword());
            $this->cerrarSesiones($user, excepto: request()->session()->getId());
        } else {
            $this->cerrarSesiones($user);
        }

        $this->registro->anotar(RegistroDeAccesos::CONTRASENA, $user, $canal);
    }

    /** La pone otra persona: queda temporal y la cuenta sale de todas sus sesiones. */
    public function puestaPorOtro(User $user, string $nueva, User $quien): void
    {
        $user->forceFill(['password' => $nueva, 'debe_cambiar_contrasena' => true])->save();
        $this->cerrarSesiones($user);
        $this->registro->anotar(RegistroDeAccesos::RESTABLECIDA, $user, causante: $quien);
    }

    /**
     * Se anula: se reemplaza por una aleatoria que nadie conoce. Para entrar,
     * la persona necesita que le pongan una nueva o usar Microsoft 365.
     */
    public function anular(User $user, ?User $quien = null, string $canal = 'panel'): void
    {
        // Nadie la conoce, así que no tiene sentido pedir que la cambie.
        $user->forceFill(['password' => Str::password(32), 'debe_cambiar_contrasena' => false])->save();
        $this->cerrarSesiones($user);
        $this->registro->anotar(RegistroDeAccesos::ANULADA, $user, $canal, causante: $quien);
    }

    private function cerrarSesiones(User $user, ?string $excepto = null): void
    {
        DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->when($excepto, fn ($q) => $q->where('id', '!=', $excepto))
            ->delete();
    }
}
