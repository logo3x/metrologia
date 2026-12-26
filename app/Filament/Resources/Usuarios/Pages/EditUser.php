<?php

namespace App\Filament\Resources\Usuarios\Pages;

use App\Actions\Usuarios\GuardarUsuario;
use App\Filament\Resources\Usuarios\UserResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    use ConErroresDelFormulario;

    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['roles'] = $this->getRecord()->getRoleNames()->all();

        return $data;
    }

    /** @param  User  $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $anulada = $this->conErroresDelFormulario(
            fn () => app(GuardarUsuario::class)->actualizar(auth()->user(), $record, $data),
        );

        if ($anulada) {
            Notification::make()
                ->title('La contraseña anterior dejó de valer')
                ->body('Ganó un rol o cambió de cliente. Póngale una contraseña nueva para que pueda entrar.')
                ->warning()
                ->persistent()
                ->send();
        }

        return $record;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->hidden(fn (User $record) => $record->is(auth()->user())),
        ];
    }
}
