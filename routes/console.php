<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Tareas programadas
|--------------------------------------------------------------------------
|
| En el servidor (Windows + IIS) el Programador de tareas ejecuta cada
| minuto `php artisan schedule:run` desde la carpeta del proyecto. No hay
| un worker permanente: la cola se atiende aquí, minuto a minuto.
|
*/

// Cola: correos, copias y demás trabajos en segundo plano. Se detiene
// cuando la cola queda vacía o a los 50 segundos, antes del siguiente minuto.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->description('Atender la cola');

// Copias: primero se borran las viejas según la retención, luego la diaria
// de la base de datos. Los archivos se copian a mano o en la completa.
Schedule::command('backup:clean')
    ->dailyAt('01:00')
    ->description('Limpiar copias viejas');

Schedule::command('backup:run --only-db')
    ->dailyAt('01:30')
    ->description('Copia diaria de la base de datos');

Schedule::command('backup:enviar')
    ->weeklyOn(1, '02:30')
    ->description('Enviar la copia de los lunes');

// El historial de accesos se guarda un año.
Schedule::command('activitylog:clean acceso --days=365 --force')
    ->dailyAt('03:40')
    ->description('Purgar accesos de más de un año');

// Avisa por correo si la última copia es vieja o el disco se llena.
Schedule::command('backup:monitor')
    ->weekdays()
    ->at('07:30')
    ->description('Vigilar las copias');

// Patrones vencidos o por vencer en 30 días: aviso a administradores y
// directores técnicos (campana del panel y correo).
Schedule::command('patrones:avisar')
    ->dailyAt('06:30')
    ->description('Avisar patrones por vencer');

// Acreditación ONAC por vencer (180, 90, 60, 30, 15, 7 y 1 día antes y el
// día que vence; vencida, cada lunes): aviso a administración.
Schedule::command('acreditacion:avisar')
    ->dailyAt('06:45')
    ->description('Avisar vencimiento de la acreditación ONAC');

// Calibración de los equipos de los clientes por vencer (30 y 15 días antes
// y el día que vence): correo al cliente y aviso en el panel a recepción y
// administración. Antes de la jornada, para que el correo llegue temprano.
Schedule::command('certificados:avisar-vencimientos')
    ->dailyAt('07:00')
    ->description('Avisar vencimientos de calibración de equipos');

// Los ZIP de certificados del portal valen 24 horas.
Schedule::command('portal:limpiar-paquetes')
    ->hourly()
    ->description('Borrar los ZIP viejos del portal');
