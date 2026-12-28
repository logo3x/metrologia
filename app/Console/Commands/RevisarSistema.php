<?php

namespace App\Console\Commands;

use App\Services\Sistema\RevisionDelSistema;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sistema:revisar')]
#[Description('Revisa el servidor: base de datos, cola, programador, correo, copias y seguridad')]
class RevisarSistema extends Command
{
    private const MARCAS = [
        RevisionDelSistema::BIEN => '<fg=green>✔ bien</>',
        RevisionDelSistema::AVISO => '<fg=yellow>! aviso</>',
        RevisionDelSistema::FALLA => '<fg=red>✘ falla</>',
    ];

    public function handle(RevisionDelSistema $revision): int
    {
        $resultados = $revision->revisar();

        $this->table(
            ['Qué', 'Estado', 'Detalle'],
            array_map(fn (array $r) => [$r['nombre'], self::MARCAS[$r['estado']], $r['detalle']], $resultados),
        );

        return $revision->estadoGeneral($resultados) === RevisionDelSistema::FALLA ? self::FAILURE : self::SUCCESS;
    }
}
