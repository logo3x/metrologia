<?php

namespace App\Console\Commands;

use App\Services\Portal\PaquetesDeCertificados;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('portal:limpiar-paquetes')]
#[Description('Borra los ZIP de certificados del portal de más de 24 horas')]
class LimpiarPaquetesDelPortal extends Command
{
    public function handle(PaquetesDeCertificados $paquetes): int
    {
        $this->info("Paquetes borrados: {$paquetes->limpiar()}.");

        return self::SUCCESS;
    }
}
