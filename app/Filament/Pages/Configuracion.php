<?php

namespace App\Filament\Pages;

use App\Enums\GrupoMenu;
use App\Enums\Permiso;
use App\Mail\CorreoDePrueba;
use App\Models\User;
use App\Support\Correo;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;
use UnitEnum;

/**
 * Cómo está configurado el correo y la cola. Los valores se cambian en el
 * .env del servidor (aquí no se guardan secretos); la página muestra qué
 * quedó activo y permite probar el correo.
 */
class Configuracion extends PaginaBase
{
    protected static ?string $title = 'Configuración';

    protected static ?string $slug = 'configuracion';

    protected static string|UnitEnum|null $navigationGroup = GrupoMenu::Administracion;

    protected static ?int $navigationSort = 9;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(Permiso::ConfigurarSistema->value);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.paginas.configuracion'),
        ]);
    }

    /**
     * @return array{
     *     correo: array{mailer: string, sale: bool, remitente: string, nombre: string, buzon: ?string},
     *     cola: array{conexion: string, esperando: ?int, fallidas: ?int}
     * }
     */
    public function getResumen(): array
    {
        $conexion = (string) config('queue.default');

        return [
            'correo' => [
                'mailer' => (string) config('mail.default'),
                'sale' => Correo::hayCorreoSaliente(),
                'remitente' => (string) config('mail.from.address'),
                'nombre' => (string) config('mail.from.name'),
                'buzon' => config('mail.default') === 'graph' ? config('mail.mailers.graph.buzon') : null,
            ],
            'cola' => [
                'conexion' => $conexion,
                'esperando' => $this->contar($conexion === 'database' ? 'jobs' : null),
                'fallidas' => $this->contar('failed_jobs'),
            ],
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('probarCorreo')
                ->label('Enviar correo de prueba')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->disabled(fn () => ! Correo::hayCorreoSaliente())
                ->tooltip(fn () => Correo::hayCorreoSaliente() ? null : 'No hay correo saliente configurado (MAIL_MAILER).')
                ->schema([
                    Select::make('usuario')
                        ->label('A quién')
                        ->options(fn () => User::query()->whereNotNull('email')->where('activo', true)->orderBy('name')->get()->mapWithKeys(fn (User $u) => [$u->getKey() => "{$u->name} ({$u->email})"]))
                        ->default(fn () => auth()->user()?->email ? auth()->id() : null)
                        ->searchable()
                        ->required(),
                ])
                ->modalDescription('Se envía en el momento, sin pasar por la cola, para ver enseguida si hay un error.')
                ->action(function (array $data): void {
                    $usuario = User::query()->whereNotNull('email')->findOrFail($data['usuario']);

                    try {
                        Mail::to($usuario)->send(new CorreoDePrueba);
                    } catch (Throwable $e) {
                        report($e);
                        Notification::make()->title('El correo no salió')->body($e->getMessage())->danger()->persistent()->send();

                        return;
                    }

                    activity('sistema')->causedBy(auth()->user())->event('correo-prueba')
                        ->withProperties(['a' => $usuario->email])->log('Envió un correo de prueba');

                    Notification::make()->title("Correo enviado a {$usuario->email}")->success()->send();
                }),
        ];
    }

    private function contar(?string $tabla): ?int
    {
        if ($tabla === null) {
            return null;
        }

        try {
            return DB::table($tabla)->count();
        } catch (Throwable) {
            return null;
        }
    }
}
