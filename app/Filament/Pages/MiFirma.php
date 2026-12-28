<?php

namespace App\Filament\Pages;

use App\Enums\GrupoMenu;
use App\Enums\Permiso;
use App\Models\User;
use App\Services\Certificados\Certificados;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use UnitEnum;

/**
 * Imagen de la firma de quien aprueba calibraciones. Se estampa en los
 * certificados que emita desde ese momento; los ya emitidos no cambian.
 * Solo la sube la propia persona.
 */
class MiFirma extends PaginaBase
{
    protected static ?string $title = 'Mi firma';

    protected static ?string $slug = 'mi-firma';

    protected static string|UnitEnum|null $navigationGroup = GrupoMenu::Certificacion;

    protected static ?int $navigationSort = 9;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(Permiso::AprobarCalibraciones->value);
    }

    public function mount(): void
    {
        $this->form->fill(['firma' => auth()->user()->firma]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Firma para los certificados')
                    ->description('Firme en una hoja blanca, tómele una foto o escanéela y recórtela. Mejor en PNG con fondo transparente o blanco. Se usa en los certificados que apruebe desde ahora; los ya emitidos no cambian.')
                    ->schema([
                        FileUpload::make('firma')
                            ->hiddenLabel()
                            ->disk(Certificados::DISCO)
                            ->directory('firmas')
                            ->visibility('private')
                            ->image()
                            ->acceptedFileTypes(['image/png', 'image/jpeg'])
                            ->maxSize(1024)
                            ->imageEditor()
                            ->panelLayout('integrated'),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('guardar')
                ->footer([
                    Actions::make([
                        Action::make('guardar')->label('Guardar firma')->submit('guardar'),
                    ]),
                ]),
        ]);
    }

    public function guardar(): void
    {
        /** @var User $user */
        $user = auth()->user();
        $nueva = $this->form->getState()['firma'] ?? null;
        $anterior = $user->firma;

        $user->update(['firma' => $nueva]);

        if ($anterior && $anterior !== $nueva) {
            Storage::disk(Certificados::DISCO)->delete($anterior);
        }

        activity('usuarios')->performedOn($user)->causedBy($user)->event('firma')
            ->log($nueva ? 'Actualizó su firma para certificados' : 'Quitó su firma para certificados');

        Notification::make()->title($nueva ? 'Firma guardada' : 'Firma quitada')->success()->send();
    }
}
