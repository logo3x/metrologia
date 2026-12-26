<?php

namespace App\Filament\Resources\Campos\Schemas;

use App\Models\Campo;
use App\Models\Contrato;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class CampoForm
{
    /**
     * @param  Closure  $contratoId  Cómo saber el contrato al validar el nombre:
     *                               del formulario, o del contrato dueño en su ficha.
     */
    public static function configure(Schema $schema, Closure $contratoId, bool $conContrato = true): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('contrato_id')
                    ->label('Contrato')
                    ->relationship(
                        'contrato',
                        'nombre',
                        modifyQueryUsing: fn (Builder $query, ?Campo $record) => $query
                            ->with('cliente')
                            ->where(fn (Builder $q) => $q->where('activo', true)->when($record, fn ($q) => $q->orWhere('id', $record->contrato_id)))
                            ->orderBy('codigo'),
                    )
                    // «CTR-001 · Nombre (Cliente)»: los nombres se repiten entre clientes.
                    ->getOptionLabelFromRecordUsing(fn (Contrato $record) => "{$record->codigo} · {$record->nombre} ({$record->cliente?->nombre})")
                    ->searchable(['codigo', 'nombre'])
                    ->preload()
                    ->required()
                    ->live()
                    ->visible($conContrato)
                    ->columnSpanFull(),
                TextInput::make('nombre')
                    ->required()
                    ->maxLength(255)
                    // Único por contrato comparando el nombre ya limpio, como
                    // lo compara el índice único (contrato_id, nombre).
                    ->rule(fn (?Campo $record, $get) => function (string $attribute, mixed $value, Closure $fail) use ($record, $contratoId, $get) {
                        $nombre = Campo::limpiarNombre($value);

                        if ($nombre === '') {
                            $fail('El nombre no puede quedar vacío.');

                            return;
                        }

                        $contrato = $contratoId($get);

                        if ($contrato && Campo::withTrashed()
                            ->where('contrato_id', $contrato)
                            ->where('nombre', $nombre)
                            ->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))
                            ->exists()) {
                            $fail('Ese contrato ya tiene un campo con ese nombre.');
                        }
                    }),
                TextInput::make('codigo')->label('Código')->maxLength(50),
                TextInput::make('ubicacion')->label('Ubicación')->maxLength(255),
                Toggle::make('activo')->default(true)->inline(false),
            ]);
    }
}
