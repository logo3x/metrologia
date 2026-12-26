<?php

namespace App\Filament\Resources\Usuarios;

use App\Enums\GrupoMenu;
use App\Filament\Resources\RecursoBase;
use App\Filament\Resources\Usuarios\Pages\CreateUser;
use App\Filament\Resources\Usuarios\Pages\EditUser;
use App\Filament\Resources\Usuarios\Pages\ListUsers;
use App\Filament\Resources\Usuarios\Schemas\UserForm;
use App\Filament\Resources\Usuarios\Tables\UsersTable;
use App\Models\User;
use App\Services\Seguridad\JerarquiaUsuarios;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class UserResource extends RecursoBase
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'usuarios';

    protected static ?string $modelLabel = 'usuario';

    protected static ?string $pluralModelLabel = 'usuarios';

    protected static string|UnitEnum|null $navigationGroup = GrupoMenu::Administracion;

    protected static ?int $navigationSort = 0;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    /** Cada uno ve exactamente las cuentas que puede gestionar. */
    public static function getEloquentQuery(): Builder
    {
        $quien = auth()->user();
        $consulta = parent::getEloquentQuery()->with(['roles', 'cliente']);

        return $quien
            ? $consulta->where(fn (Builder $q) => app(JerarquiaUsuarios::class)->aplicarAlcance($q, $quien))
            : $consulta->whereRaw('1 = 0');
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email', 'documento_identidad'];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
