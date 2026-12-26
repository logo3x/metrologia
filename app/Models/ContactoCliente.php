<?php

namespace App\Models;

use App\Models\Concerns\RegistraActividad;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['nombre', 'cargo', 'email', 'telefono', 'es_solicitante', 'es_calidad', 'es_facturacion'])]
class ContactoCliente extends Model
{
    use RegistraActividad;

    protected $table = 'contactos_cliente';

    protected static string $nombreDeLog = 'clientes';

    protected function casts(): array
    {
        return [
            'es_solicitante' => 'boolean',
            'es_calidad' => 'boolean',
            'es_facturacion' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ContactoCliente $contacto): void {
            $contacto->email = filled($contacto->email) ? mb_strtolower(trim($contacto->email)) : null;
        });
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /** «Solicitante, Calidad» */
    public function funciones(): string
    {
        return collect([
            'Solicitante' => $this->es_solicitante,
            'Calidad' => $this->es_calidad,
            'Facturación' => $this->es_facturacion,
        ])->filter()->keys()->join(', ');
    }
}
