<?php

namespace App\Filament\Resources\Clientes\Schemas;

use App\Enums\TipoCliente;
use App\Enums\TipoDocumento;
use App\Models\Cliente;
use App\Rules\DocumentoDeCliente;
use App\Support\Nit;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class ClienteForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Identificación')
                ->columns(2)
                ->schema([
                    ToggleButtons::make('tipo')
                        ->label('Tipo de cliente')
                        ->options(TipoCliente::class)
                        ->inline()
                        ->required()
                        ->live()
                        ->default(TipoCliente::Empresa)
                        ->afterStateUpdated(function (Set $set, $state): void {
                            $tipo = self::tipo($state);
                            $set('tipo_documento', $tipo?->documentosPermitidos()[0] ?? null);
                        })
                        ->columnSpanFull(),
                    TextInput::make('nombre')
                        ->label(fn (Get $get) => self::tipo($get('tipo')) === TipoCliente::Persona ? 'Nombre completo' : 'Razón social')
                        ->required()
                        ->maxLength(255)
                        ->columnSpanFull(),
                    Select::make('tipo_documento')
                        ->label('Tipo de documento')
                        ->options(fn (Get $get) => collect(self::tipo($get('tipo'))?->documentosPermitidos() ?? TipoDocumento::cases())
                            ->mapWithKeys(fn (TipoDocumento $d) => [$d->value => $d->getLabel()])
                            ->all())
                        ->default(TipoDocumento::Nit->value)
                        ->required(fn (Get $get) => self::tipo($get('tipo'))?->exigeDocumento() ?? true)
                        ->in(fn (Get $get) => array_map(fn (TipoDocumento $d) => $d->value, self::tipo($get('tipo'))?->documentosPermitidos() ?? []))
                        ->live()
                        ->selectablePlaceholder(false),
                    TextInput::make('numero_documento')
                        ->label('Número de documento')
                        ->required(fn (Get $get) => self::tipo($get('tipo'))?->exigeDocumento() ?? true)
                        ->maxLength(25)
                        ->live(onBlur: true)
                        ->rule(fn (Get $get, ?Cliente $record) => new DocumentoDeCliente($get('tipo_documento'), $record?->getKey()))
                        ->helperText(fn (Get $get, ?string $state) => self::ayudaDocumento($get('tipo_documento'), $state))
                        // Al editar se muestra el NIT con su dígito de verificación.
                        ->formatStateUsing(fn (?string $state, ?Cliente $record) => $record?->tipo_documento === TipoDocumento::Nit && filled($state)
                            ? Nit::formatear($state, $record->digito_verificacion)
                            : $state),
                ]),
            Section::make('Contacto')
                ->columns(2)
                ->schema([
                    TextInput::make('email')->label('Correo')->email()->maxLength(255),
                    TextInput::make('telefono')->label('Teléfono')->tel()->maxLength(50),
                    TextInput::make('ciudad')->label('Ciudad')->default('Barrancabermeja')->maxLength(100),
                    TextInput::make('direccion')->label('Dirección')->maxLength(255),
                    Textarea::make('observaciones')->rows(3)->columnSpanFull(),
                    Toggle::make('activo')
                        ->default(true)
                        ->helperText('Un cliente inactivo no se ofrece para nuevas órdenes; su historia se conserva.'),
                ]),
        ]);
    }

    private static function tipo(mixed $estado): ?TipoCliente
    {
        return $estado instanceof TipoCliente ? $estado : TipoCliente::tryFrom((string) $estado);
    }

    private static function ayudaDocumento(mixed $tipoDocumento, ?string $estado): ?string
    {
        $tipo = $tipoDocumento instanceof TipoDocumento ? $tipoDocumento : TipoDocumento::tryFrom((string) $tipoDocumento);

        if ($tipo !== TipoDocumento::Nit) {
            return 'Sin puntos ni guiones: se quitan al guardar.';
        }

        $nit = Nit::leer($estado);

        return $nit === null
            ? 'Con o sin dígito de verificación; el sistema lo calcula.'
            : 'Se guardará como NIT '.Nit::formatear($nit[0]).'.';
    }
}
