<?php

namespace App\Filament\Pages\Auth;

use App\Models\User;
use App\Services\Seguridad\BloqueoDeCuenta;
use App\Services\Seguridad\RegistroDeAccesos;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as LoginBase;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Validation\ValidationException;

/**
 * Login del panel: un solo campo «Correo o cédula» (el componente conserva el
 * nombre `email`; la búsqueda la hace App\Auth\ProveedorPorIdentificador),
 * bloqueo por cuenta tras 5 fallos y anotación de cada intento en el
 * historial de accesos.
 */
class Login extends LoginBase
{
    public const MENSAJE_FALLO = 'El correo o la cédula, o la contraseña, no son correctos.';

    #[Unexposed]
    public function mount(): void
    {
        parent::mount();

        if (request()->boolean('caducada')) {
            Notification::make()
                ->title('Su sesión caducó por inactividad')
                ->body('Ingrese de nuevo para continuar.')
                ->warning()
                ->persistent()
                ->send();
        }

        if (filled($error = session('error_acceso'))) {
            Notification::make()->title($error)->danger()->persistent()->send();
        }
    }

    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        $identificador = trim((string) ($this->data['email'] ?? ''));
        $bloqueo = app(BloqueoDeCuenta::class);
        $clave = $bloqueo->clave($identificador);

        if (filled($identificador) && $bloqueo->estaBloqueada($clave)) {
            throw ValidationException::withMessages([
                'data.email' => "Por seguridad, la cuenta está bloqueada. Intente de nuevo en {$bloqueo->minutosRestantes($clave)} minuto(s) o pida a un administrador que la desbloquee.",
            ]);
        }

        try {
            $respuesta = parent::authenticate();
        } catch (ValidationException $e) {
            // Solo los fallos de credenciales cuentan; un campo vacío no.
            if (filled($identificador) && filled($this->data['password'] ?? null)) {
                $bloqueo->registrarFallo($identificador);
            }

            throw $e;
        }

        $user = Filament::auth()->user();

        if ($user instanceof User) {
            $bloqueo->limpiar($user);
            $user->forceFill(['last_login_at' => now()])->saveQuietly();
            app(RegistroDeAccesos::class)->anotar(RegistroDeAccesos::ENTRADA, $user, 'panel', $identificador);
        }

        return $respuesta;
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('Correo o cédula')
            ->required()
            ->maxLength(191)
            ->autocomplete('username')
            ->autofocus();
    }

    /** Un solo mensaje, exista o no la cuenta: no revela cuáles existen. */
    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.email' => self::MENSAJE_FALLO,
        ]);
    }
}
