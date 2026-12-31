<?php

namespace App\Services\Sistema;

use App\Services\Backup\Copias;
use App\Support\Acreditacion;
use App\Support\Correo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Throwable;

/**
 * Chequeo del servidor para Administración → Estado del sistema y el
 * comando `sistema:revisar`: lo que, si falla, deja al laboratorio sin
 * copias, sin correo, sin cola o con la seguridad floja.
 */
class RevisionDelSistema
{
    public const BIEN = 'bien';

    public const AVISO = 'aviso';

    public const FALLA = 'falla';

    public function __construct(
        private SeguimientoDelProgramador $programador,
        private Copias $copias,
    ) {}

    /**
     * @return list<array{nombre: string, estado: string, detalle: string}>
     */
    public function revisar(): array
    {
        return [
            $this->php(),
            $this->entorno(),
            $this->depuracion(),
            $this->clave(),
            ...$this->baseDeDatos(),
            $this->carpetas(),
            $this->sesion(),
            $this->programador(),
            ...$this->cola(),
            $this->correo(),
            $this->ultimaCopia(),
            $this->acreditacion(),
        ];
    }

    /** El peor estado de la lista. */
    public function estadoGeneral(array $resultados): string
    {
        $estados = array_column($resultados, 'estado');

        return match (true) {
            in_array(self::FALLA, $estados, true) => self::FALLA,
            in_array(self::AVISO, $estados, true) => self::AVISO,
            default => self::BIEN,
        };
    }

    private function php(): array
    {
        return $this->resultado('PHP', version_compare(PHP_VERSION, '8.3.0', '>=') ? self::BIEN : self::FALLA, 'Versión '.PHP_VERSION);
    }

    private function entorno(): array
    {
        return app()->isProduction()
            ? $this->resultado('Entorno', self::BIEN, 'production')
            : $this->resultado('Entorno', self::AVISO, app()->environment().' (en el servidor debe ser production)');
    }

    private function depuracion(): array
    {
        if (! config('app.debug')) {
            return $this->resultado('Modo depuración', self::BIEN, 'Apagado');
        }

        return $this->resultado(
            'Modo depuración',
            app()->isProduction() ? self::FALLA : self::AVISO,
            'Encendido: muestra el código y la configuración cuando hay un error. APP_DEBUG=false en el servidor.',
        );
    }

    private function clave(): array
    {
        return filled(config('app.key'))
            ? $this->resultado('Clave de la aplicación', self::BIEN, 'Configurada')
            : $this->resultado('Clave de la aplicación', self::FALLA, 'Falta APP_KEY: ejecute php artisan key:generate.');
    }

    /** @return list<array{nombre: string, estado: string, detalle: string}> */
    private function baseDeDatos(): array
    {
        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            return [$this->resultado('Base de datos', self::FALLA, 'No conecta: '.$e->getMessage())];
        }

        $conexion = $this->resultado('Base de datos', self::BIEN, DB::connection()->getDriverName().' · '.DB::connection()->getDatabaseName());

        $migrador = app('migrator');

        if (! $migrador->repositoryExists()) {
            return [$conexion, $this->resultado('Migraciones', self::FALLA, 'La base está vacía: ejecute php artisan migrate.')];
        }

        $archivos = array_keys($migrador->getMigrationFiles([database_path('migrations')]));
        $pendientes = array_diff($archivos, $migrador->getRepository()->getRan());

        return [
            $conexion,
            $pendientes === []
                ? $this->resultado('Migraciones', self::BIEN, 'Al día')
                : $this->resultado('Migraciones', self::FALLA, count($pendientes).' sin aplicar: ejecute php artisan migrate --force.'),
        ];
    }

    private function carpetas(): array
    {
        $sinPermiso = collect([
            storage_path('app'),
            storage_path('framework'),
            storage_path('logs'),
            base_path('bootstrap/cache'),
        ])->reject(fn (string $carpeta) => is_dir($carpeta) && is_writable($carpeta));

        return $sinPermiso->isEmpty()
            ? $this->resultado('Carpetas con escritura', self::BIEN, 'storage y bootstrap/cache')
            : $this->resultado('Carpetas con escritura', self::FALLA, 'Sin permiso de escritura: '.$sinPermiso->map(fn ($c) => str_replace(base_path().DIRECTORY_SEPARATOR, '', $c))->implode(', '));
    }

    private function sesion(): array
    {
        $problemas = [];
        $estado = self::BIEN;

        if ((int) config('session.lifetime') > 30) {
            $problemas[] = 'dura '.config('session.lifetime').' min (se recomiendan 30)';
            $estado = self::AVISO;
        }

        if (! config('session.expire_on_close')) {
            $problemas[] = 'no se cierra al cerrar el navegador';
            $estado = self::AVISO;
        }

        $conHttps = str_starts_with((string) config('app.url'), 'https://');

        if ($conHttps && ! config('session.secure')) {
            $problemas[] = 'falta SESSION_SECURE_COOKIE=true con HTTPS';
            $estado = self::FALLA;
        } elseif (! $conHttps) {
            $problemas[] = 'el sitio no usa HTTPS';
            $estado = $estado === self::FALLA ? $estado : self::AVISO;
        }

        return $this->resultado('Sesión', $estado, $problemas === []
            ? config('session.lifetime').' min, se cierra con el navegador, cookie solo por HTTPS'
            : ucfirst(implode('; ', $problemas)).'.');
    }

    private function programador(): array
    {
        $latido = $this->programador->ultimoLatido();

        if ($latido === null) {
            return $this->resultado('Programador de tareas', self::FALLA, 'Nunca ha corrido: programe php artisan schedule:run cada minuto en el Programador de tareas de Windows.');
        }

        if ($latido->lt(now()->subMinutes(5))) {
            return $this->resultado('Programador de tareas', self::FALLA, 'No corre desde '.$latido->diffForHumans().': revise la tarea de Windows.');
        }

        return $this->resultado('Programador de tareas', self::BIEN, 'Corrió '.$latido->diffForHumans());
    }

    /** @return list<array{nombre: string, estado: string, detalle: string}> */
    private function cola(): array
    {
        $resultados = [];

        if (config('queue.default') === 'sync') {
            $resultados[] = $this->resultado('Cola', self::AVISO, 'QUEUE_CONNECTION=sync: las copias y los correos se hacen mientras la persona espera.');
        } elseif (config('queue.default') === 'database') {
            try {
                $masVieja = DB::table('jobs')->min('created_at');
                $resultados[] = $masVieja !== null && $masVieja < now()->subMinutes(10)->getTimestamp()
                    ? $this->resultado('Cola', self::FALLA, 'Hay tareas esperando desde '.now()->setTimestamp((int) $masVieja)->diffForHumans().': nadie atiende la cola.')
                    : $this->resultado('Cola', self::BIEN, DB::table('jobs')->count().' tareas esperando');
            } catch (Throwable) {
                $resultados[] = $this->resultado('Cola', self::FALLA, 'No se pudo leer la tabla jobs.');
            }
        }

        try {
            $fallidas = DB::table('failed_jobs')->count();
            $resultados[] = $fallidas === 0
                ? $this->resultado('Tareas fallidas', self::BIEN, 'Ninguna')
                : $this->resultado('Tareas fallidas', self::AVISO, "{$fallidas} tareas fallaron: revise con php artisan queue:failed.");
        } catch (Throwable) {
            // Sin tabla failed_jobs no hay nada que contar.
        }

        return $resultados;
    }

    private function correo(): array
    {
        return Correo::hayCorreoSaliente()
            ? $this->resultado('Correo saliente', self::BIEN, 'Por '.config('mail.default').' desde '.config('mail.from.address'))
            : $this->resultado('Correo saliente', self::AVISO, 'MAIL_MAILER='.config('mail.default').': ningún correo sale (los avisos quedan en la campana del panel).');
    }

    private function ultimaCopia(): array
    {
        try {
            $ultima = $this->copias->destino()->newestBackup();
        } catch (Throwable $e) {
            return $this->resultado('Copia de seguridad', self::FALLA, 'No se pudo leer el disco de copias: '.$e->getMessage());
        }

        if ($ultima === null) {
            return $this->resultado('Copia de seguridad', self::FALLA, 'No hay ninguna copia.');
        }

        $detalle = 'La última es de '.$ultima->date()->diffForHumans().' ('.Number::fileSize($ultima->sizeInBytes(), precision: 1).')';

        return $ultima->date()->lt(now()->subDays(2))
            ? $this->resultado('Copia de seguridad', self::FALLA, $detalle.': ya tiene más de 2 días.')
            : $this->resultado('Copia de seguridad', self::BIEN, $detalle);
    }

    private function acreditacion(): array
    {
        $nombre = 'Acreditación ONAC';

        if (Acreditacion::numero() === null) {
            return $this->resultado($nombre, self::AVISO, 'Sin LAB_ONAC_NUMERO: los certificados no declaran la acreditación.');
        }

        if (Acreditacion::vencimientoInvalido()) {
            return $this->resultado($nombre, self::FALLA, 'LAB_ONAC_VENCIMIENTO no tiene el formato AAAA-MM-DD: los certificados no declaran la acreditación.');
        }

        $vencimiento = Acreditacion::vencimiento();

        if ($vencimiento === null) {
            return $this->resultado($nombre, self::AVISO, Acreditacion::numero().': falta LAB_ONAC_VENCIMIENTO para vigilar el vencimiento.');
        }

        $dias = (int) Acreditacion::diasParaVencer();
        $detalle = Acreditacion::numero().' vence el '.$vencimiento->format('d/m/Y');

        return match (true) {
            $dias < 0 => $this->resultado($nombre, self::FALLA, Acreditacion::numero().' venció el '.$vencimiento->format('d/m/Y').': los certificados ya no la declaran. Actualice LAB_ONAC_VENCIMIENTO tras la renovación.'),
            $dias <= 180 => $this->resultado($nombre, self::AVISO, "{$detalle} (en {$dias} días): gestione la renovación."),
            default => $this->resultado($nombre, self::BIEN, $detalle),
        };
    }

    /** @return array{nombre: string, estado: string, detalle: string} */
    private function resultado(string $nombre, string $estado, string $detalle): array
    {
        return ['nombre' => $nombre, 'estado' => $estado, 'detalle' => $detalle];
    }
}
