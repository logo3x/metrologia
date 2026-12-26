<?php

namespace App\Filament\Resources\Usuarios\Schemas;

use App\Enums\RolSistema;
use App\Models\Cliente;
use App\Models\User;
use App\Services\Seguridad\JerarquiaUsuarios;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Datos personales')
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->label('Nombre completo')
                        ->required()
                        ->maxLength(191)
                        ->columnSpanFull(),
                    TextInput::make('documento_identidad')
                        ->label('Cédula o documento')
                        ->requiredWithout('email')
                        ->validationMessages(['required_without' => 'Escriba la cédula o el correo: con uno de los dos se entra.'])
                        ->maxLength(30)
                        ->rule(fn (?User $record) => self::reglaDocumento($record)),
                    TextInput::make('email')
                        ->label('Correo')
                        ->email()
                        ->requiredWithout('documento_identidad')
                        ->validationMessages(['required_without' => 'Escriba el correo o la cédula: con uno de los dos se entra.'])
                        ->maxLength(191)
                        ->unique(ignoreRecord: true),
                    TextInput::make('password')
                        ->label('Contraseña')
                        ->password()
                        ->revealable()
                        ->required(fn (string $operation) => $operation === 'create')
                        ->rule(Password::defaults())
                        ->dehydrated(fn (?string $state) => filled($state))
                        ->autocomplete('new-password')
                        ->helperText(fn (string $operation, ?User $record) => match (true) {
                            $operation === 'create' => 'Es temporal: la persona deberá cambiarla al entrar.',
                            $record?->is(auth()->user()) => 'En blanco no se cambia.',
                            default => 'En blanco no se cambia. Si pone una, será temporal. Ojo: dar un rol nuevo o cambiar el cliente sin poner contraseña anula la anterior.',
                        })
                        ->columnSpanFull(),
                ]),
            Section::make('Acceso y rol')
                ->columns(2)
                ->schema([
                    Select::make('roles')
                        ->label('Roles')
                        ->multiple()
                        ->required()
                        ->options(fn (?User $record) => self::opcionesDeRol($record))
                        ->default(fn () => self::rolesAsignables() === [RolSistema::Cliente->value] ? [RolSistema::Cliente->value] : [])
                        // Se vuelve a comprobar al guardar (JerarquiaUsuarios::ajustarAsignacion).
                        ->rule(fn () => function (string $attribute, mixed $value, Closure $fail): void {
                            $noPermitidos = array_diff((array) $value, self::rolesAsignables());
                            if ($noPermitidos !== []) {
                                $fail('No puede asignar: '.implode(', ', array_map(RolSistema::etiqueta(...), $noPermitidos)).'.');
                            }
                        })
                        ->disabled(fn (?User $record) => $record?->is(auth()->user()))
                        ->helperText(fn (?User $record) => $record?->is(auth()->user()) ? 'No puede cambiar su propio rol.' : null)
                        ->live(),
                    Select::make('cliente_id')
                        ->label('Cliente')
                        ->options(fn (?User $record) => Cliente::query()
                            ->where(fn ($q) => $q->where('activo', true)->when($record?->cliente_id, fn ($q, $id) => $q->orWhere('id', $id)))
                            ->orderBy('nombre')
                            ->pluck('nombre', 'id'))
                        ->searchable()
                        ->visible(fn (Get $get) => in_array(RolSistema::Cliente->value, (array) $get('roles'), true))
                        ->required(fn (Get $get) => in_array(RolSistema::Cliente->value, (array) $get('roles'), true))
                        ->disabled(fn (?User $record) => $record?->is(auth()->user()))
                        ->helperText('La cuenta solo verá los equipos y certificados de este cliente.'),
                    Toggle::make('activo')
                        ->default(true)
                        ->inline(false)
                        ->disabled(fn (?User $record) => $record?->is(auth()->user()))
                        ->helperText(fn (?User $record) => $record?->is(auth()->user()) ? 'No puede desactivar su propia cuenta.' : 'Una cuenta inactiva no puede entrar.'),
                ]),
        ]);
    }

    /** @return list<string> */
    private static function rolesAsignables(): array
    {
        $quien = auth()->user();

        return $quien ? app(JerarquiaUsuarios::class)->nombresAsignables($quien) : [];
    }

    /** Los que puede dar quien edita, más los que ya tiene la cuenta (para mostrarlos). */
    private static function opcionesDeRol(?User $record): array
    {
        $nombres = array_unique([...self::rolesAsignables(), ...($record?->getRoleNames()->all() ?? [])]);

        return collect(RolSistema::cases())
            ->filter(fn (RolSistema $r) => in_array($r->value, $nombres, true))
            ->mapWithKeys(fn (RolSistema $r) => [$r->value => $r->getLabel()])
            ->all();
    }

    /** Se valida ya normalizada (como se guardará), con formato y única. */
    private static function reglaDocumento(?User $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            if (blank($value)) {
                return;
            }

            $documento = User::normalizarDocumento((string) $value);

            if ($documento === null) {
                $fail('Escriba el número del documento, no solo puntos o guiones.');

                return;
            }

            if (! preg_match(User::FORMATO_DOCUMENTO, $documento)) {
                $fail('El documento debe tener entre 5 y 20 letras o números.');

                return;
            }

            if (User::where('documento_identidad', $documento)->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))->exists()) {
                $fail('Ya hay una cuenta con ese documento.');
            }
        };
    }
}
