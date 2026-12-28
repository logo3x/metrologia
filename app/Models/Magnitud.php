<?php

namespace App\Models;

use App\Models\Concerns\RegistraActividad;
use Database\Factories\MagnitudFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('magnitudes')]
#[Fillable(['nombre', 'unidad', 'activo'])]
class Magnitud extends Model
{
    /** @use HasFactory<MagnitudFactory> */
    use HasFactory, RegistraActividad;

    protected static string $nombreDeLog = 'catalogos';

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function instrumentos(): HasMany
    {
        return $this->hasMany(Instrumento::class);
    }

    /** Con instrumentos no se borra: se desactiva. */
    public function estaEnUso(): bool
    {
        return $this->instrumentos()->withTrashed()->exists();
    }
}
