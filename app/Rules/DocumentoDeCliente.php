<?php

namespace App\Rules;

use App\Enums\TipoDocumento;
use App\Models\Cliente;
use App\Models\User;
use App\Support\Nit;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida el documento de un cliente ya normalizado (como se guardará):
 * - NIT: solo dígitos; si se escribió el dígito de verificación, debe ser el correcto.
 * - Cédula, CE o pasaporte: el formato de documento del sistema.
 * - Único por tipo de documento, comparando el número limpio (900.123.456 y
 *   900123456 son el mismo NIT), incluidos los clientes eliminados.
 */
class DocumentoDeCliente implements ValidationRule
{
    public function __construct(
        private readonly TipoDocumento|string|null $tipo,
        private readonly ?int $ignorarId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        $tipo = $this->tipo instanceof TipoDocumento ? $this->tipo : TipoDocumento::tryFrom((string) $this->tipo);

        if ($tipo === null) {
            $fail('Elija primero el tipo de documento.');

            return;
        }

        if ($tipo === TipoDocumento::Nit) {
            $nit = Nit::leer((string) $value);

            if ($nit === null) {
                $fail('El NIT debe tener entre 5 y 15 dígitos, con o sin el dígito de verificación (900.123.456-8).');

                return;
            }

            [$numero, $digito] = $nit;
            $correcto = Nit::digitoVerificacion($numero);

            if ($digito !== null && $digito !== $correcto) {
                $fail("El dígito de verificación no corresponde: para ese NIT es {$correcto}.");

                return;
            }
        } else {
            $numero = User::normalizarDocumento((string) $value);

            if ($numero === null || ! preg_match(User::FORMATO_DOCUMENTO, $numero)) {
                $fail('El documento debe tener entre 5 y 20 letras o números.');

                return;
            }
        }

        $existe = Cliente::withTrashed()
            ->where('tipo_documento', $tipo->value)
            ->where('numero_documento', $numero)
            ->when($this->ignorarId, fn ($q) => $q->whereKeyNot($this->ignorarId))
            ->first();

        if ($existe !== null) {
            $fail($existe->trashed()
                ? "Ese documento es de un cliente eliminado ({$existe->nombre})."
                : "Ya hay un cliente con ese documento: {$existe->nombre}.");
        }
    }
}
