<?php

namespace App\Services\Backup;

use App\Enums\RolSistema;
use App\Mail\CopiaDeSeguridad;
use App\Models\User;
use App\Support\Correo;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Spatie\Backup\BackupDestination\Backup;
use Spatie\Backup\BackupDestination\BackupDestination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Copias de seguridad (spatie/laravel-backup): listarlas, generarlas por la
 * cola, enviarlas por correo a los administradores, descargarlas y borrarlas.
 * Todo lo que se hace con ellas queda en el log `copias`.
 */
class Copias
{
    public const TODO = 'todo';

    public const SOLO_BASE = 'base';

    public const SOLO_ARCHIVOS = 'archivos';

    public const TIPOS = [
        self::TODO => 'Completa (base de datos y archivos)',
        self::SOLO_BASE => 'Solo base de datos',
        self::SOLO_ARCHIVOS => 'Solo archivos',
    ];

    public function destino(): BackupDestination
    {
        return BackupDestination::create(
            config('backup.backup.destination.disks')[0] ?? 'local',
            (string) config('backup.backup.name'),
        );
    }

    /**
     * Las copias guardadas, de la más nueva a la más vieja.
     *
     * @return Collection<int, array{ruta: string, archivo: string, fecha: Carbon, bytes: float}>
     */
    public function listar(): Collection
    {
        return $this->destino()->backups()
            ->map(fn (Backup $copia) => [
                'ruta' => $copia->path(),
                'archivo' => basename($copia->path()),
                'fecha' => $copia->date(),
                'bytes' => $copia->sizeInBytes(),
            ])
            ->sortByDesc('fecha')
            ->values()
            ->toBase();
    }

    public function bytesEnTotal(): float
    {
        return $this->destino()->backups()->size();
    }

    /**
     * Lo que impide que las copias funcionen o lleguen a alguien.
     *
     * @return list<string>
     */
    public function avisos(): array
    {
        $avisos = [];

        if (config('database.default') === 'mysql' && blank(config('database.connections.mysql.dump.dump_binary_path'))) {
            $avisos[] = 'Falta DB_DUMP_BINARY_PATH en el .env (la carpeta de mysqldump): la copia de la base de datos puede fallar.';
        }

        if (config('queue.default') === 'database') {
            $esperando = DB::table('jobs')->where('created_at', '<', now()->subMinutes(10)->getTimestamp())->count();

            if ($esperando > 0) {
                $avisos[] = "Hay {$esperando} tareas esperando en la cola hace más de 10 minutos: revise que el Programador de tareas de Windows esté ejecutando schedule:run.";
            }
        }

        if (! Correo::hayCorreoSaliente()) {
            $avisos[] = 'No hay correo saliente configurado: las copias no se pueden enviar por correo.';
        } elseif ($this->destinatariosPosibles()->isEmpty()) {
            $avisos[] = 'Ningún administrador activo tiene correo: nadie puede recibir la copia.';
        } elseif ($this->destinatariosSemanales()->isEmpty()) {
            $avisos[] = 'Nadie está marcado para recibir la copia semanal de los lunes.';
        }

        return $avisos;
    }

    /** Se genera en segundo plano: una copia completa tarda más que una petición web. */
    public function generar(string $tipo, ?User $quien = null): void
    {
        $opciones = match ($tipo) {
            self::TODO => [],
            self::SOLO_BASE => ['--only-db' => true],
            self::SOLO_ARCHIVOS => ['--only-files' => true],
            default => throw new InvalidArgumentException("Tipo de copia desconocido: {$tipo}"),
        };

        Artisan::queue('backup:run', $opciones);

        $this->anotar('generar', $quien, ['tipo' => $tipo]);
    }

    /**
     * Los únicos que pueden recibir una copia: administradores activos con
     * correo. La copia lleva todos los datos del laboratorio.
     *
     * @return Collection<int, User>
     */
    public function destinatariosPosibles(): Collection
    {
        return User::query()
            ->where('activo', true)
            ->whereNotNull('email')
            ->whereHas('roles', fn (Builder $q) => $q->whereIn('name', array_map(fn (RolSistema $r) => $r->value, RolSistema::administradores())))
            ->orderBy('name')
            ->get();
    }

    /** @return Collection<int, User> */
    public function destinatariosSemanales(): Collection
    {
        return $this->destinatariosPosibles()->where('recibe_copia_semanal', true)->values();
    }

    /**
     * Marca quiénes reciben la copia de los lunes. Lo que no esté en la
     * lista cerrada se ignora.
     *
     * @param  list<int>  $ids
     */
    public function marcarSemanales(array $ids, ?User $quien = null): void
    {
        $posibles = $this->destinatariosPosibles()->modelKeys();
        $elegidos = array_values(array_intersect($posibles, array_map('intval', $ids)));

        User::query()->whereKey($posibles)->get()->each(function (User $usuario) use ($elegidos): void {
            $usuario->update(['recibe_copia_semanal' => in_array($usuario->getKey(), $elegidos, true)]);
        });

        $this->anotar('destinatarios', $quien, ['usuarios' => $elegidos]);
    }

    /**
     * Envía la copia más reciente. Si pesa más de lo que admite el correo,
     * el mensaje sale sin el adjunto y avisa que se descargue del panel.
     *
     * @param  Collection<int, User>  $destinatarios  Se filtran contra la lista cerrada.
     * @return Collection<int, User> A quiénes se envió.
     */
    public function enviarLaUltima(Collection $destinatarios, ?User $quien = null): Collection
    {
        $permitidos = $this->destinatariosPosibles()->modelKeys();
        $destinatarios = $destinatarios->filter(fn (User $u) => in_array($u->getKey(), $permitidos, true))->values();

        $ultima = $this->destino()->newestBackup();

        if ($ultima === null || $destinatarios->isEmpty()) {
            return collect();
        }

        $disco = $this->destino()->diskName();
        $adjuntar = $ultima->sizeInBytes() <= $this->bytesMaximosPorCorreo();

        foreach ($destinatarios as $destinatario) {
            Mail::to($destinatario)->queue(new CopiaDeSeguridad(
                disco: $disco,
                ruta: $ultima->path(),
                fecha: $ultima->date()->format('d/m/Y H:i'),
                bytes: $ultima->sizeInBytes(),
                adjuntar: $adjuntar,
            ));
        }

        $this->anotar('enviar', $quien, [
            'archivo' => basename($ultima->path()),
            'a' => $destinatarios->pluck('email')->all(),
            'adjunta' => $adjuntar,
        ]);

        return $destinatarios;
    }

    public function bytesMaximosPorCorreo(): int
    {
        return (int) config('backup.maximo_correo_mb', 3) * 1024 * 1024;
    }

    public function descargar(string $ruta, ?User $quien = null): StreamedResponse
    {
        $copia = $this->buscar($ruta);

        $this->anotar('descargar', $quien, ['archivo' => basename($ruta)]);

        return response()->streamDownload(function () use ($copia): void {
            $flujo = $copia->stream();
            fpassthru($flujo);
            fclose($flujo);
        }, basename($ruta), ['Content-Type' => 'application/zip']);
    }

    public function eliminar(string $ruta, ?User $quien = null): void
    {
        $this->buscar($ruta)->delete();

        $this->anotar('eliminar', $quien, ['archivo' => basename($ruta)]);
    }

    /** Borra las viejas según la retención de config/backup.php (cleanup). */
    public function limpiar(?User $quien = null): void
    {
        Artisan::queue('backup:clean');

        $this->anotar('limpiar', $quien);
    }

    /**
     * Solo se aceptan rutas que estén en la lista real de copias: nada de
     * rutas armadas a mano para leer o borrar otros archivos del disco.
     */
    private function buscar(string $ruta): Backup
    {
        $copia = $this->destino()->backups()->first(fn (Backup $c) => $c->path() === $ruta);

        if ($copia === null) {
            throw new InvalidArgumentException('Esa copia no existe.');
        }

        return $copia;
    }

    /** @param  array<string, mixed>  $propiedades */
    private function anotar(string $evento, ?User $quien, array $propiedades = []): void
    {
        $actividad = activity('copias')->event($evento)->withProperties($propiedades);

        if ($quien !== null) {
            $actividad->causedBy($quien);
        }

        $actividad->log(match ($evento) {
            'generar' => 'Pidió una copia de seguridad',
            'destinatarios' => 'Cambió quién recibe la copia semanal',
            'enviar' => 'Envió la copia por correo',
            'descargar' => 'Descargó una copia',
            'eliminar' => 'Eliminó una copia',
            'limpiar' => 'Pidió limpiar las copias viejas',
            default => $evento,
        });
    }
}
