<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Constancia de un aviso de vencimiento enviado (uno por certificado y umbral). */
#[Table('avisos_vencimiento')]
#[Fillable(['certificado_id', 'dias', 'destinatarios', 'enviado_at'])]
class AvisoVencimiento extends Model
{
    protected function casts(): array
    {
        return [
            'dias' => 'integer',
            'destinatarios' => 'array',
            'enviado_at' => 'datetime',
        ];
    }

    public function certificado(): BelongsTo
    {
        return $this->belongsTo(Certificado::class);
    }
}
