<?php

use App\Enums\RolSistema;
use App\Filament\Pages\CopiasDeSeguridad;
use App\Mail\CopiaDeSeguridad;
use App\Models\User;
use App\Services\Backup\Copias;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Foundation\Console\QueuedCommand;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesPermissionsSeeder::class);
    Storage::fake('local');
    config(['mail.default' => 'smtp', 'backup.backup.name' => 'lims-metrologia']);

    $this->admin = User::factory()->conRol(RolSistema::Admin)->create(['email' => 'admin@confipetrol.com']);
});

function guardarCopia(string $fecha, int $bytes = 100): string
{
    $ruta = 'lims-metrologia/'.$fecha.'.zip';
    Storage::disk('local')->put($ruta, str_repeat('x', $bytes));

    return $ruta;
}

it('lista las copias de la más nueva a la más vieja', function () {
    guardarCopia('2026-12-20-01-30-00');
    guardarCopia('2026-12-26-01-30-00');

    expect(app(Copias::class)->listar()->pluck('archivo')->all())
        ->toBe(['2026-12-26-01-30-00.zip', '2026-12-20-01-30-00.zip']);
});

it('genera la copia por la cola según el tipo', function (string $tipo, array $opciones) {
    Queue::fake();

    app(Copias::class)->generar($tipo, $this->admin);

    Queue::assertPushed(QueuedCommand::class, fn (QueuedCommand $tarea) => invade($tarea)->data === ['backup:run', $opciones]);
    expect(Activity::where('log_name', 'copias')->where('event', 'generar')->where('causer_id', $this->admin->id)->exists())->toBeTrue();
})->with([
    'completa' => [Copias::TODO, []],
    'solo base' => [Copias::SOLO_BASE, ['--only-db' => true]],
    'solo archivos' => [Copias::SOLO_ARCHIVOS, ['--only-files' => true]],
]);

it('solo envía la copia a administradores activos con correo', function () {
    Mail::fake();
    guardarCopia('2026-12-26-01-30-00');
    $metrologo = User::factory()->conRol(RolSistema::Metrologo)->create();
    $inactivo = User::factory()->conRol(RolSistema::Admin)->inactivo()->create();

    $enviados = app(Copias::class)->enviarLaUltima(collect([$this->admin, $metrologo, $inactivo]));

    expect($enviados->pluck('id')->all())->toBe([$this->admin->id]);
    Mail::assertQueued(CopiaDeSeguridad::class, 1);
    Mail::assertQueued(CopiaDeSeguridad::class, fn (CopiaDeSeguridad $correo) => $correo->hasTo('admin@confipetrol.com') && $correo->adjuntar);
});

it('envía sin adjunto la copia que no cabe en el correo', function () {
    Mail::fake();
    config(['backup.maximo_correo_mb' => 1]);
    guardarCopia('2026-12-26-01-30-00', 2 * 1024 * 1024);

    app(Copias::class)->enviarLaUltima(collect([$this->admin]));

    Mail::assertQueued(CopiaDeSeguridad::class, fn (CopiaDeSeguridad $correo) => ! $correo->adjuntar && $correo->attachments() === []);
});

it('no descarga ni borra rutas que no están en la lista de copias', function () {
    Storage::disk('local')->put('otra-cosa/secreto.zip', 'x');

    expect(fn () => app(Copias::class)->eliminar('otra-cosa/secreto.zip'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(Copias::class)->descargar('../.env'))->toThrow(InvalidArgumentException::class);

    Storage::disk('local')->assertExists('otra-cosa/secreto.zip');
});

it('borra una copia y lo deja anotado', function () {
    $ruta = guardarCopia('2026-12-26-01-30-00');

    app(Copias::class)->eliminar($ruta, $this->admin);

    Storage::disk('local')->assertMissing($ruta);
    expect(Activity::where('log_name', 'copias')->where('event', 'eliminar')->exists())->toBeTrue();
});

it('marca para la copia semanal solo a quienes pueden recibirla', function () {
    $metrologo = User::factory()->conRol(RolSistema::Metrologo)->create();

    app(Copias::class)->marcarSemanales([$this->admin->id, $metrologo->id]);

    expect($this->admin->fresh()->recibe_copia_semanal)->toBeTrue()
        ->and($metrologo->fresh()->recibe_copia_semanal)->toBeFalse();
});

it('backup:enviar manda la copia a los marcados para los lunes', function () {
    Mail::fake();
    guardarCopia('2026-12-26-01-30-00');
    $this->admin->update(['recibe_copia_semanal' => true]);
    User::factory()->conRol(RolSistema::Admin)->create(['email' => 'otro@confipetrol.com']);

    $this->artisan('backup:enviar')->assertSuccessful();

    Mail::assertQueued(CopiaDeSeguridad::class, 1);
    Mail::assertQueued(CopiaDeSeguridad::class, fn (CopiaDeSeguridad $correo) => $correo->hasTo('admin@confipetrol.com'));
});

it('backup:enviar rechaza correos que no son de administradores', function () {
    Mail::fake();
    guardarCopia('2026-12-26-01-30-00');

    $this->artisan('backup:enviar', ['--a' => ['extrano@gmail.com']])
        ->expectsOutputToContain('extrano@gmail.com no es un administrador activo')
        ->assertSuccessful();

    Mail::assertNothingQueued();
});

it('avisa cuando nadie recibe la copia semanal', function () {
    expect(app(Copias::class)->avisos())->toContain('Nadie está marcado para recibir la copia semanal de los lunes.');
});

it('la pantalla es solo para administradores', function () {
    $this->actingAs(User::factory()->conRol(RolSistema::Recepcion)->create());
    $this->get(CopiasDeSeguridad::getUrl())->assertForbidden();

    $this->actingAs($this->admin);
    guardarCopia('2026-12-26-01-30-00');
    $this->get(CopiasDeSeguridad::getUrl())->assertOk()->assertSee('2026-12-26-01-30-00.zip');
});

it('genera una copia desde la pantalla', function () {
    Queue::fake();
    $this->actingAs($this->admin);

    Livewire::test(CopiasDeSeguridad::class)
        ->callAction('generar', ['tipo' => Copias::SOLO_BASE])
        ->assertNotified();

    Queue::assertPushed(QueuedCommand::class);
});
