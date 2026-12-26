<?php

namespace App\Filament\Resources\Usuarios\Pages;

use Closure;
use Illuminate\Validation\ValidationException;

/**
 * Los errores de la jerarquía llegan con la clave del campo ('roles'); el
 * formulario de Filament los muestra bajo 'data.roles'.
 */
trait ConErroresDelFormulario
{
    protected function conErroresDelFormulario(Closure $guardar): mixed
    {
        try {
            return $guardar();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($mensajes, $campo) => ["data.{$campo}" => $mensajes])->all(),
            );
        }
    }
}
