<?php

use App\Enums\RolSistema;
use App\Filament\Pages\EstadoDelSistema;
use App\Models\User;
use App\Services\Sistema\RevisionDelSistema;
use App\Services\Sistema\SeguimientoDelProgramador;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    Storage::fake('local');
});

function revisionDe(string $nombre): array
{
    return collect(app(RevisionDelSistema::class)->revisar())->firstWhere('nombre', $nombre);
}

it('marca falla si el programador nunca ha corrido o lleva rato sin correr', function () {
    expect(revisionDe('Programador de tareas')['estado'])->toBe(RevisionDelSistema::FALLA);

    Cache::forever(SeguimientoDelProgramador::LATIDO, now()->subMinutes(20)->toIso8601String());
    expect(revisionDe('Programador de tareas')['estado'])->toBe(RevisionDelSistema::FALLA);

    Cache::forever(SeguimientoDelProgramador::LATIDO, now()->toIso8601String());
    expect(revisionDe('Programador de tareas')['estado'])->toBe(RevisionDelSistema::BIEN);
});

it('marca falla si no hay copia o la última tiene más de dos días', function () {
    config(['backup.backup.name' => 'lims-metrologia']);
    expect(revisionDe('Copia de seguridad')['estado'])->toBe(RevisionDelSistema::FALLA);

    Storage::disk('local')->put('lims-metrologia/'.now()->subDays(3)->format('Y-m-d-H-i-s').'.zip', 'x');
    expect(revisionDe('Copia de seguridad')['estado'])->toBe(RevisionDelSistema::FALLA);

    Storage::disk('local')->put('lims-metrologia/'.now()->format('Y-m-d-H-i-s').'.zip', 'x');
    expect(revisionDe('Copia de seguridad')['estado'])->toBe(RevisionDelSistema::BIEN);
});

it('marca falla el modo depuración encendido en producción', function () {
    config(['app.debug' => true]);
    app()->detectEnvironment(fn () => 'production');

    expect(revisionDe('Modo depuración')['estado'])->toBe(RevisionDelSistema::FALLA);
});

it('marca falla la cookie de sesión sin Secure cuando el sitio usa HTTPS', function () {
    config(['app.url' => 'https://lims.sytes.net', 'session.secure' => false]);

    expect(revisionDe('Sesión')['estado'])->toBe(RevisionDelSistema::FALLA);
});

it('marca falla la cola con tareas esperando hace más de 10 minutos', function () {
    config(['queue.default' => 'database']);
    DB::table('jobs')->insert([
        'queue' => 'default', 'payload' => '{}', 'attempts' => 0,
        'available_at' => now()->subMinutes(15)->getTimestamp(),
        'created_at' => now()->subMinutes(15)->getTimestamp(),
    ]);

    expect(revisionDe('Cola')['estado'])->toBe(RevisionDelSistema::FALLA);
});

it('sistema:revisar termina con error si algo falla', function () {
    $this->artisan('sistema:revisar')->assertFailed();
});

it('anota la última ejecución de cada tarea programada', function () {
    Artisan::all();
    $tarea = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'backup:run'));

    event(new ScheduledTaskFailed($tarea, new RuntimeException('mysqldump no encontrado')));

    $anotada = app(SeguimientoDelProgramador::class)->tareas()->firstWhere('nombre', 'Copia diaria de la base de datos');
    expect($anotada['bien'])->toBeFalse()
        ->and($anotada['error'])->toBe('mysqldump no encontrado')
        ->and(app(SeguimientoDelProgramador::class)->ultimoLatido())->not->toBeNull();
});

it('programa la cola, las copias y la purga de accesos', function () {
    Artisan::all();
    $tareas = collect(app(Schedule::class)->events())
        ->mapWithKeys(fn ($e) => [trim(preg_replace("/^.*?['\"]?artisan['\"]?\s+/", '', $e->command)) => $e->expression]);

    expect($tareas->all())->toMatchArray([
        'queue:work --stop-when-empty --max-time=50 --tries=3' => '* * * * *',
        'backup:clean' => '0 1 * * *',
        'backup:run --only-db' => '30 1 * * *',
        'backup:enviar' => '30 2 * * 1',
        'activitylog:clean acceso --days=365 --force' => '40 3 * * *',
        'backup:monitor' => '30 7 * * 1-5',
    ]);
});

it('la pantalla de estado es para administradores', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Metrologo)->create());
    $this->get(EstadoDelSistema::getUrl())->assertForbidden();

    $this->actingAs(User::factory()->conRol(RolSistema::Admin)->create());
    $this->get(EstadoDelSistema::getUrl())->assertOk()->assertSee('Copia diaria de la base de datos');
});
