<?php

namespace App\Filament\Pages;

use App\Enums\GrupoMenu;
use App\Models\User;
use App\Services\Seguridad\BloqueoDeCuenta;
use App\Services\Seguridad\RegistroDeAccesos;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;
use UnitEnum;

/**
 * Entradas, fallos, bloqueos y cambios de contraseña de todas las cuentas,
 * con las cuentas bloqueadas ahora y su desbloqueo manual.
 */
class HistorialAccesos extends PaginaBase implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Historial de accesos';

    protected static ?string $slug = 'historial-de-accesos';

    protected static string|UnitEnum|null $navigationGroup = GrupoMenu::Administracion;

    protected static ?int $navigationSort = 7;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    public const CANALES = [
        'panel' => 'Panel',
        'microsoft' => 'Microsoft 365',
        'correo' => 'Enlace del correo',
        'app' => 'App',
    ];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->esAdministrador();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.paginas.cuentas-bloqueadas'),
            EmbeddedTable::make(),
        ]);
    }

    /** @return Collection<int, array{cuenta: User, minutos: int}> */
    public function getCuentasBloqueadas(): Collection
    {
        return app(BloqueoDeCuenta::class)->cuentasBloqueadas();
    }

    public function desbloquearAction(): Action
    {
        return Action::make('desbloquear')
            ->label('Desbloquear')
            ->icon(Heroicon::OutlinedLockOpen)
            ->color('warning')
            ->size('sm')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Desbloquear a '.(User::find($arguments['usuario'] ?? 0)?->name ?? 'la cuenta'))
            ->modalDescription('Podrá volver a intentar entrar de inmediato. Quedará anotado que usted la desbloqueó.')
            ->action(function (array $arguments): void {
                $cuenta = User::findOrFail($arguments['usuario'] ?? 0);
                app(BloqueoDeCuenta::class)->desbloquear($cuenta, auth()->user());

                Notification::make()->title("Cuenta de {$cuenta->name} desbloqueada")->success()->send();
            });
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Activity::query()->where('log_name', 'acceso')->with(['subject', 'causer']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Fecha')
                    ->dateTime('d/m/Y H:i:s')
                    ->description(fn (Activity $record) => $record->created_at?->diffForHumans())
                    ->sortable(),
                TextColumn::make('event')
                    ->label('Qué pasó')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => RegistroDeAccesos::DESCRIPCIONES[$state] ?? $state)
                    ->color(fn (?string $state) => match ($state) {
                        RegistroDeAccesos::ENTRADA => 'success',
                        RegistroDeAccesos::FALLO => 'warning',
                        RegistroDeAccesos::BLOQUEO => 'danger',
                        RegistroDeAccesos::DESBLOQUEO, RegistroDeAccesos::ANULADA => 'gray',
                        default => 'info',
                    }),
                TextColumn::make('properties.correo')
                    ->label('Cuenta')
                    // Se busca con o sin puntos (cédulas).
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $limpio = User::normalizarDocumento($search) ?? $search;

                        return $query->where(fn (Builder $q) => $q
                            ->where('properties->correo', 'like', "%{$search}%")
                            ->orWhere('properties->correo', 'like', "%{$limpio}%"));
                    }),
                TextColumn::make('subject.name')
                    ->label('Usuario')
                    ->placeholder('Sin cuenta')
                    ->description(fn (Activity $record) => $record->causer && $record->causer_id !== $record->subject_id ? 'Por '.$record->causer->name : null),
                TextColumn::make('properties.canal')
                    ->label('Por dónde')
                    ->formatStateUsing(fn (?string $state) => self::CANALES[$state] ?? $state),
                TextColumn::make('properties.ip')->label('IP')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('event')->label('Qué pasó')->options(RegistroDeAccesos::DESCRIPCIONES),
                Filter::make('fechas')
                    ->schema([
                        DatePicker::make('desde'),
                        DatePicker::make('hasta'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['desde'] ?? null, fn (Builder $q, $desde) => $q->whereDate('created_at', '>=', $desde))
                        ->when($data['hasta'] ?? null, fn (Builder $q, $hasta) => $q->whereDate('created_at', '<=', $hasta))),
            ]);
    }
}
