<?php

namespace App\Console\Commands;

use App\Services\Certificados\AvisosDeVencimiento;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('certificados:avisar-vencimientos')]
#[Description('Avisa a los clientes y al laboratorio de los equipos cuya calibración vence (30 y 15 días antes y el día del vencimiento)')]
class AvisarVencimientosDeCalibracion extends Command
{
    public function handle(AvisosDeVencimiento $avisos): int
    {
        $resultado = $avisos->enviar();

        if ($resultado['certificados'] === 0) {
            $this->info('No hay equipos que avisar hoy.');

            return self::SUCCESS;
        }

        $this->info("Aviso de {$resultado['certificados']} equipos: {$resultado['correos']} correos a clientes y notificación a {$resultado['personal']} personas del laboratorio.");

        return self::SUCCESS;
    }
}
