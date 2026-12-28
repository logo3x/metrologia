<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Backup\Copias;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('backup:enviar {--a=* : Correo de un administrador activo (se puede repetir). Sin esta opción, a los marcados para la copia semanal}')]
#[Description('Envía por correo la copia de seguridad más reciente a los administradores')]
class EnviarCopiaDeSeguridad extends Command
{
    public function handle(Copias $copias): int
    {
        $correos = array_map(fn (string $c) => mb_strtolower(trim($c)), (array) $this->option('a'));

        $destinatarios = $correos === []
            ? $copias->destinatariosSemanales()
            : $copias->destinatariosPosibles()->filter(fn (User $u) => in_array($u->email, $correos, true))->values();

        $rechazados = array_diff($correos, $destinatarios->pluck('email')->all());

        foreach ($rechazados as $correo) {
            $this->warn("{$correo} no es un administrador activo: no se le envía.");
        }

        if ($destinatarios->isEmpty()) {
            $this->warn('No hay a quién enviar la copia.');

            return self::SUCCESS;
        }

        if ($copias->destino()->newestBackup() === null) {
            $this->error('Todavía no hay ninguna copia de seguridad.');

            return self::FAILURE;
        }

        $enviados = $copias->enviarLaUltima($destinatarios);

        $this->info('Copia enviada a: '.$enviados->pluck('email')->implode(', '));

        return self::SUCCESS;
    }
}
