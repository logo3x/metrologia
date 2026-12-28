<?php

namespace Database\Factories;

use App\Enums\EstadoCalibracion;
use App\Enums\EstadoCertificado;
use App\Models\Calibracion;
use App\Models\Certificado;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Solo como dato de apoyo (sin PDF real). Un certificado de verdad lo emite
 * el servicio Certificados al aprobar la calibración.
 *
 * @extends Factory<Certificado>
 */
class CertificadoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'numero' => 'CERT-'.now()->year.'-'.fake()->unique()->numerify('9####'),
            'codigo_verificacion' => 'VER-'.fake()->unique()->regexify('[2-9A-HJKMNP-Z]{5}'),
            'calibracion_id' => Calibracion::factory()->state(['estado' => EstadoCalibracion::Aprobada]),
            'instrumento_id' => fn (array $atributos) => Calibracion::query()->find($atributos['calibracion_id'])->item->instrumento_id,
            'cliente_id' => fn (array $atributos) => Calibracion::query()->find($atributos['calibracion_id'])->item->orden->cliente_id,
            'firmado_por' => User::factory(),
            'fecha_calibracion' => today()->subMonth(),
            'vigente_hasta' => today()->addYear(),
            'emitido_at' => now()->subMonth(),
            'archivo' => fn (array $atributos) => 'certificados/'.$atributos['numero'].'.pdf',
            'hash_sha256' => hash('sha256', fake()->uuid()),
            'estado' => EstadoCertificado::Emitido,
        ];
    }

    /** Vence dentro de `$dias` días (negativo: ya vencido). */
    public function venceEn(int $dias): static
    {
        return $this->state(['vigente_hasta' => today()->addDays($dias)]);
    }

    public function anulado(): static
    {
        return $this->state(['estado' => EstadoCertificado::Anulado, 'motivo_anulacion' => 'Error de digitación', 'anulado_at' => now()]);
    }
}
