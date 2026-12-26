<?php

namespace App\Filament\Resources\Usuarios\Pages;

use App\Actions\Usuarios\GuardarUsuario;
use App\Filament\Resources\Usuarios\UserResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    use ConErroresDelFormulario;

    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return $this->conErroresDelFormulario(
            fn () => app(GuardarUsuario::class)->crear(auth()->user(), $data),
        );
    }
}
