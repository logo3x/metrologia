<?php

namespace App\Console\Commands;

use App\Enums\RolSistema;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

use function Laravel\Prompts\text;

/**
 * Crea (o promueve) el superadministrador. La contraseña es aleatoria y
 * temporal: se muestra una sola vez y obliga a cambiarla al entrar.
 */
class CrearSuperAdmin extends Command
{
    protected $signature = 'usuarios:superadmin
        {--correo= : Correo de la cuenta}
        {--nombre= : Nombre completo (solo si la cuenta es nueva)}
        {--documento= : Cédula, opcional}';

    protected $description = 'Crea o promueve un superadministrador con contraseña temporal';

    public function handle(): int
    {
        $this->callSilently('db:seed', ['--class' => RolesPermissionsSeeder::class, '--force' => true]);

        $correo = mb_strtolower(trim($this->option('correo') ?? text('Correo', required: true)));

        if (Validator::make(['correo' => $correo], ['correo' => 'email'])->fails()) {
            $this->error('El correo no es válido.');

            return self::FAILURE;
        }

        $contrasena = self::contrasenaTemporal();
        $user = User::where('email', $correo)->first();

        if ($user === null) {
            $user = User::create([
                'name' => $this->option('nombre') ?? text('Nombre completo', required: true),
                'email' => $correo,
                'documento_identidad' => $this->option('documento'),
                'password' => $contrasena,
                'activo' => true,
                'debe_cambiar_contrasena' => true,
            ]);
            $this->info("Cuenta creada para {$user->name}.");
        } else {
            $user->forceFill([
                'password' => $contrasena,
                'activo' => true,
                'debe_cambiar_contrasena' => true,
            ])->save();
            $this->info("La cuenta de {$user->name} ya existía: se activó y se le puso una contraseña temporal nueva.");
        }

        $user->assignRole(RolSistema::SuperAdmin->value);

        $this->newLine();
        $this->line("  Correo:               <comment>{$user->email}</comment>");
        $this->line("  Contraseña temporal:  <comment>{$contrasena}</comment>");
        $this->newLine();
        $this->warn('Se muestra una sola vez. Al entrar, el sistema pedirá cambiarla.');

        return self::SUCCESS;
    }

    /** 16 caracteres con letras y números (cumple la política de contraseñas). */
    public static function contrasenaTemporal(): string
    {
        do {
            $clave = Str::password(16, symbols: false);
        } while (! preg_match('/[A-Za-z]/', $clave) || ! preg_match('/\d/', $clave));

        return $clave;
    }
}
