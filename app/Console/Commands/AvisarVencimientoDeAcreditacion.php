<?php

namespace App\Console\Commands;

use App\Enums\RolSistema;
use App\Mail\AcreditacionPorVencer;
use App\Models\User;
use App\Support\Acreditacion;
use App\Support\Correo;
use Filament\Notifications\Notification;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

#[Signature('acreditacion:avisar')]
#[Description('Avisa a administración cuando la acreditación ONAC está por vencer o ya venció')]
class AvisarVencimientoDeAcreditacion extends Command
{
    public function handle(): int
    {
        $vencimiento = Acreditacion::vencimiento();

        if (Acreditacion::numero() === null || $vencimiento === null) {
            $this->info('Sin número o sin fecha de vencimiento de la acreditación: no hay nada que avisar.');

            return self::SUCCESS;
        }

        $dias = (int) Acreditacion::diasParaVencer();

        if (! $this->tocaAvisar($dias)) {
            $this->info("La acreditación vence en {$dias} días: hoy no toca aviso.");

            return self::SUCCESS;
        }

        $destinatarios = User::query()
            ->where('activo', true)
            ->role([RolSistema::SuperAdmin->value, RolSistema::Admin->value, RolSistema::DirectorTecnico->value])
            ->get();

        $vencida = $dias < 0;

        Notification::make()
            ->title($vencida ? 'La acreditación ONAC está vencida' : "La acreditación ONAC vence en {$dias} días")
            ->body($vencida
                ? 'Venció el '.$vencimiento->format('d/m/Y').'. Los certificados que se emitan no declaran la acreditación.'
                : 'Vence el '.$vencimiento->format('d/m/Y').'. Después de esa fecha los certificados dejan de declararla.')
            ->icon('heroicon-o-shield-exclamation')
            ->color($vencida || $dias <= 30 ? 'danger' : 'warning')
            ->sendToDatabase($destinatarios);

        if (Correo::hayCorreoSaliente()) {
            foreach ($destinatarios->whereNotNull('email') as $destinatario) {
                Mail::to($destinatario)->queue(new AcreditacionPorVencer);
            }
        }

        $this->info("Aviso de vencimiento de la acreditación ({$dias} días) a {$destinatarios->count()} personas.");

        return self::SUCCESS;
    }

    /**
     * Antes de vencer, solo los días configurados y el día del vencimiento;
     * ya vencida, cada lunes hasta que se actualice la fecha.
     */
    private function tocaAvisar(int $dias): bool
    {
        if ($dias < 0) {
            return today()->isMonday();
        }

        return $dias === 0 || in_array($dias, (array) config('laboratorio.acreditacion.avisar_dias', []), true);
    }
}
