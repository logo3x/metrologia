<?php

namespace App\Filament\Pages\Auth;

use App\Models\User;
use App\Services\Seguridad\CambioDeContrasena;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use DanHarrin\LivewireRateLimiting\WithRateLimiting;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\SimplePage;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\Rules\Password;

/**
 * Cambiar la propia contraseña. Con contraseña temporal es la única pantalla
 * a la que se puede entrar (RequiereCambioDeContrasena).
 */
class CambiarContrasena extends SimplePage
{
    use WithRateLimiting;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    #[Unexposed]
    public function mount(): void
    {
        $this->form->fill();
    }

    #[Unexposed]
    public static function getRouteName(): string
    {
        return Filament::getCurrentOrDefaultPanel()->generateRouteName('cambiar-contrasena');
    }

    #[Unexposed]
    public static function getUrl(): string
    {
        return route(static::getRouteName());
    }

    #[Unexposed]
    public function getTitle(): string|Htmlable
    {
        return $this->esTemporal() ? 'Cambie su contraseña' : 'Cambiar contraseña';
    }

    #[Unexposed]
    public function getSubheading(): string|Htmlable|null
    {
        return $this->esTemporal()
            ? 'La contraseña que tiene la puso otra persona. Antes de seguir, elija una propia.'
            : 'Al cambiarla, se cerrarán sus demás sesiones abiertas.';
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                TextInput::make('actual')
                    ->label('Contraseña actual')
                    ->password()
                    ->revealable()
                    ->required()
                    ->currentPassword()
                    ->autocomplete('current-password'),
                TextInput::make('nueva')
                    ->label('Contraseña nueva')
                    ->password()
                    ->revealable()
                    ->required()
                    ->rule(Password::defaults())
                    ->different('actual')
                    ->validationMessages(['different' => 'La contraseña nueva debe ser distinta de la actual.'])
                    ->helperText('Mínimo 10 caracteres, con letras y números.')
                    ->autocomplete('new-password'),
                TextInput::make('nueva_confirmacion')
                    ->label('Repita la contraseña nueva')
                    ->password()
                    ->revealable()
                    ->required()
                    ->same('nueva')
                    ->validationMessages(['same' => 'Las dos contraseñas nuevas no coinciden.'])
                    ->autocomplete('new-password'),
            ]);
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('guardar')
                ->footer([
                    Actions::make([
                        Action::make('guardar')->label('Guardar contraseña')->submit('guardar'),
                    ])->fullWidth(),
                ]),
        ]);
    }

    #[Exposed]
    public function guardar(): void
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $e) {
            Notification::make()
                ->title("Demasiados intentos. Espere {$e->minutesUntilAvailable} minuto(s).")
                ->danger()
                ->send();

            return;
        }

        $datos = $this->form->getState();

        app(CambioDeContrasena::class)->hechoPorLaDuena($this->usuario(), $datos['nueva']);

        Notification::make()->title('Contraseña cambiada')->success()->send();

        $this->redirect(Filament::getUrl(), navigate: false);
    }

    private function esTemporal(): bool
    {
        return (bool) $this->usuario()?->debe_cambiar_contrasena;
    }

    private function usuario(): ?User
    {
        $user = Filament::auth()->user();

        return $user instanceof User ? $user : null;
    }
}
