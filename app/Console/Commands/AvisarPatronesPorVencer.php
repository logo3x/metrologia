<?php

namespace App\Console\Commands;

use App\Enums\RolSistema;
use App\Filament\Resources\Patrones\PatronResource;
use App\Mail\PatronesPorVencer;
use App\Models\Patron;
use App\Models\User;
use App\Support\Correo;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

#[Signature('patrones:avisar')]
#[Description('Avisa a administradores y directores técnicos de los patrones vencidos o por vencer en 30 días')]
class AvisarPatronesPorVencer extends Command
{
    public function handle(): int
    {
        $patrones = Patron::query()->requierenAtencion()->orderBy('fecha_vencimiento')->get();

        if ($patrones->isEmpty()) {
            $this->info('Todos los patrones están vigentes.');

            return self::SUCCESS;
        }

        $destinatarios = User::query()
            ->where('activo', true)
            ->role([RolSistema::SuperAdmin->value, RolSistema::Admin->value, RolSistema::DirectorTecnico->value])
            ->get();

        $vencidos = $patrones->filter(fn (Patron $p) => $p->fecha_vencimiento->lt(today()))->count();

        Notification::make()
            ->title($vencidos > 0 ? "{$vencidos} patrones vencidos" : 'Patrones por vencer')
            ->body($patrones->map(fn (Patron $p) => "{$p->codigo}: {$p->fecha_vencimiento->format('d/m/Y')}")->implode(' · '))
            ->icon('heroicon-o-scale')
            ->color($vencidos > 0 ? 'danger' : 'warning')
            ->actions([Action::make('ver')->label('Ver patrones')->url(PatronResource::getUrl('index', panel: 'admin'))])
            ->sendToDatabase($destinatarios);

        if (Correo::hayCorreoSaliente()) {
            foreach ($destinatarios->whereNotNull('email') as $destinatario) {
                Mail::to($destinatario)->queue(new PatronesPorVencer($patrones->modelKeys()));
            }
        }

        $this->info("Aviso de {$patrones->count()} patrones a {$destinatarios->count()} personas.");

        return self::SUCCESS;
    }
}
