<?php

namespace App\Filament\Pages;

use App\Enums\GrupoMenu;
use App\Models\User;
use App\Services\Backup\Copias;
use App\Support\Correo;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Number;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Copias de seguridad: cuáles hay, cuánto ocupan, generarlas, enviarlas a
 * los administradores, descargarlas y borrarlas.
 */
class CopiasDeSeguridad extends PaginaBase implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Copias de seguridad';

    protected static ?string $slug = 'copias-de-seguridad';

    protected static string|UnitEnum|null $navigationGroup = GrupoMenu::Administracion;

    protected static ?int $navigationSort = 8;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->esAdministrador();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.paginas.resumen-copias'),
            EmbeddedTable::make(),
        ]);
    }

    /** @return array{avisos: list<string>, total: string, cantidad: int, semanales: list<string>} */
    public function getResumen(): array
    {
        $copias = app(Copias::class);

        return [
            'avisos' => $copias->avisos(),
            'total' => Number::fileSize($copias->bytesEnTotal(), precision: 1),
            'cantidad' => $copias->listar()->count(),
            'semanales' => $copias->destinatariosSemanales()->pluck('name')->all(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generar')
                ->label('Generar copia')
                ->icon(Heroicon::OutlinedPlus)
                ->schema([
                    Radio::make('tipo')
                        ->label('Qué copiar')
                        ->options(Copias::TIPOS)
                        ->default(Copias::TODO)
                        ->required(),
                ])
                ->modalDescription('Se genera en segundo plano y aparece en la lista en unos minutos.')
                ->action(function (array $data): void {
                    app(Copias::class)->generar($data['tipo'], auth()->user());

                    Notification::make()->title('Copia en camino')->body('Aparecerá en la lista cuando termine.')->success()->send();
                }),
            Action::make('enviar')
                ->label('Enviar la última')
                ->icon(Heroicon::OutlinedEnvelope)
                ->color('gray')
                ->visible(fn () => Correo::hayCorreoSaliente())
                ->schema([
                    CheckboxList::make('usuarios')
                        ->label('A quién')
                        ->helperText('Solo administradores activos con correo: la copia lleva todos los datos del laboratorio.')
                        ->options(fn () => app(Copias::class)->destinatariosPosibles()->mapWithKeys(fn (User $u) => [$u->getKey() => "{$u->name} ({$u->email})"]))
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $copias = app(Copias::class);
                    $enviados = $copias->enviarLaUltima(User::query()->whereKey($data['usuarios'])->get(), auth()->user());

                    if ($enviados->isEmpty()) {
                        Notification::make()->title('No se envió')->body('No hay copias todavía o nadie de la lista puede recibirla.')->warning()->send();

                        return;
                    }

                    Notification::make()->title('Copia enviada')->body('A '.$enviados->pluck('name')->implode(', '))->success()->send();
                }),
            Action::make('semanales')
                ->label('Copia de los lunes')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color('gray')
                ->modalDescription('Cada lunes a las 2:30 a. m. se envía la copia más reciente a quienes marque aquí.')
                ->fillForm(fn () => ['usuarios' => app(Copias::class)->destinatariosSemanales()->modelKeys()])
                ->schema([
                    CheckboxList::make('usuarios')
                        ->label('Quién la recibe')
                        ->options(fn () => app(Copias::class)->destinatariosPosibles()->mapWithKeys(fn (User $u) => [$u->getKey() => "{$u->name} ({$u->email})"])),
                ])
                ->action(function (array $data): void {
                    app(Copias::class)->marcarSemanales($data['usuarios'] ?? [], auth()->user());

                    Notification::make()->title('Guardado')->success()->send();
                }),
            Action::make('limpiar')
                ->label('Limpiar viejas')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Conserva todas las de los últimos 7 días, una diaria por 16 días, una semanal por 8 semanas, una mensual por 4 meses y una anual por 2 años. Las demás se borran.')
                ->action(function (): void {
                    app(Copias::class)->limpiar(auth()->user());

                    Notification::make()->title('Limpieza en camino')->success()->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn () => app(Copias::class)->listar()->keyBy('ruta')->all())
            ->columns([
                TextColumn::make('fecha')
                    ->label('Fecha')
                    ->dateTime('d/m/Y H:i')
                    ->description(fn (array $record) => $record['fecha']->diffForHumans()),
                TextColumn::make('archivo')->label('Archivo')->fontFamily('mono'),
                TextColumn::make('bytes')
                    ->label('Tamaño')
                    ->formatStateUsing(fn (float $state) => Number::fileSize($state, precision: 1)),
            ])
            ->recordActions([
                Action::make('descargar')
                    ->label('Descargar')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->authorize(fn () => static::canAccess())
                    ->action(fn (array $record): StreamedResponse => app(Copias::class)->descargar($record['ruta'], auth()->user())),
                Action::make('eliminar')
                    ->label('Eliminar')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record) => 'Eliminar '.$record['archivo'])
                    ->authorize(fn () => static::canAccess())
                    ->action(function (array $record): void {
                        app(Copias::class)->eliminar($record['ruta'], auth()->user());

                        Notification::make()->title('Copia eliminada')->success()->send();
                    }),
            ])
            ->emptyStateHeading('Todavía no hay copias')
            ->emptyStateDescription('Genere una con el botón de arriba. El programador saca una de la base de datos cada noche.')
            ->paginated(false);
    }
}
