<?php

namespace App\Filament\Pages;

use App\Enums\GrupoMenu;
use App\Services\Sistema\RevisionDelSistema;
use App\Services\Sistema\SeguimientoDelProgramador;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use UnitEnum;

/**
 * Chequeo del servidor y de las tareas programadas, el mismo que hace
 * `php artisan sistema:revisar`.
 */
class EstadoDelSistema extends PaginaBase
{
    protected static ?string $title = 'Estado del sistema';

    protected static ?string $slug = 'estado-del-sistema';

    protected static string|UnitEnum|null $navigationGroup = GrupoMenu::Administracion;

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHeart;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->esAdministrador();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.paginas.estado-del-sistema'),
        ]);
    }

    /** @return list<array{nombre: string, estado: string, detalle: string}> */
    public function getRevision(): array
    {
        return app(RevisionDelSistema::class)->revisar();
    }

    /** @return Collection<int, array{nombre: string, cuando: string, proxima: Carbon, ultima: ?Carbon, bien: ?bool, error: ?string}> */
    public function getTareas(): Collection
    {
        return app(SeguimientoDelProgramador::class)->tareas();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('revisar')
                ->label('Volver a revisar')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->action(fn () => null),
        ];
    }
}
