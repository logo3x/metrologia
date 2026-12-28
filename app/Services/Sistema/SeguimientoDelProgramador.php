<?php

namespace App\Services\Sistema;

use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * Anota cuándo corrió por última vez cada tarea programada y un «latido»
 * del programador. En el servidor lo dispara el Programador de tareas de
 * Windows con `schedule:run` cada minuto; si el latido se queda viejo,
 * nadie está atendiendo la cola ni sacando las copias.
 */
class SeguimientoDelProgramador
{
    public const LATIDO = 'programador:latido';

    private const TAREA = 'programador:tarea:';

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $eventos): array
    {
        return [
            ScheduledTaskStarting::class => 'alEmpezar',
            ScheduledTaskFinished::class => 'alTerminar',
            ScheduledTaskFailed::class => 'alFallar',
        ];
    }

    public function alEmpezar(ScheduledTaskStarting $evento): void
    {
        Cache::forever(self::LATIDO, now()->toIso8601String());
    }

    public function alTerminar(ScheduledTaskFinished $evento): void
    {
        $this->anotar($evento->task, ($evento->task->exitCode ?? 0) === 0, null);
    }

    public function alFallar(ScheduledTaskFailed $evento): void
    {
        $this->anotar($evento->task, false, $evento->exception->getMessage());
    }

    public function ultimoLatido(): ?Carbon
    {
        $latido = Cache::get(self::LATIDO);

        return $latido ? Carbon::parse($latido) : null;
    }

    /**
     * Las tareas de routes/console.php con su próxima y su última ejecución.
     *
     * @return Collection<int, array{nombre: string, cuando: string, proxima: Carbon, ultima: ?Carbon, bien: ?bool, error: ?string}>
     */
    public function tareas(): Collection
    {
        // En una petición web el programa de tareas no está cargado:
        // arrancar la consola carga routes/console.php.
        Artisan::all();

        return collect(app(Schedule::class)->events())->map(function (Event $tarea) {
            $ultima = Cache::get(self::TAREA.$tarea->mutexName());

            return [
                'nombre' => $this->nombre($tarea),
                'cuando' => $tarea->expression,
                'proxima' => Carbon::instance($tarea->nextRunDate()),
                'ultima' => isset($ultima['fecha']) ? Carbon::parse($ultima['fecha']) : null,
                'bien' => $ultima['bien'] ?? null,
                'error' => $ultima['error'] ?? null,
            ];
        })->values();
    }

    private function anotar(Event $tarea, bool $bien, ?string $error): void
    {
        Cache::forever(self::LATIDO, now()->toIso8601String());
        Cache::forever(self::TAREA.$tarea->mutexName(), [
            'fecha' => now()->toIso8601String(),
            'bien' => $bien,
            'error' => $error === null ? null : mb_substr($error, 0, 500),
        ]);
    }

    private function nombre(Event $tarea): string
    {
        if (filled($tarea->description)) {
            return $tarea->description;
        }

        // "'C:\php\php.exe' 'artisan' backup:run --only-db" → "backup:run --only-db"
        return trim((string) preg_replace("/^.*?['\"]?artisan['\"]?\s+/", '', (string) $tarea->command));
    }
}
