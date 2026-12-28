<?php

use App\Http\Controllers\Auth\AzureController;
use App\Http\Controllers\Publico\EnlaceCortoController;
use App\Http\Controllers\Publico\SeguimientoController;
use App\Http\Controllers\Publico\VerificacionController;
use Illuminate\Support\Facades\Route;

// La portada pública es el seguimiento de órdenes.
Route::redirect('/', '/seguimiento');

// Seguimiento sin login (RF-05/06). La consulta tiene un límite por IP para
// que no se puedan probar códigos y documentos al azar.
Route::get('/seguimiento', [SeguimientoController::class, 'formulario'])->name('seguimiento');
Route::post('/seguimiento', [SeguimientoController::class, 'consultar'])
    ->middleware('throttle:seguimiento')->name('seguimiento.consultar');
Route::get('/seguimiento/{codigo}', [SeguimientoController::class, 'orden'])->name('seguimiento.orden');
Route::get('/seguimiento/{codigo}/fotos/{item}/{indice}', [SeguimientoController::class, 'foto'])
    ->middleware('signed')->whereNumber('indice')->name('seguimiento.foto');

// Verificación pública de certificados (RF-12): la URL corta de la etiqueta
// es /v; el QR apunta a /v/{código}.
Route::middleware('throttle:verificacion')->group(function () {
    Route::get('/v', [VerificacionController::class, 'formulario'])->name('verificacion');
    Route::post('/v', [VerificacionController::class, 'consultar'])->name('verificacion.consultar');
    Route::get('/v/{codigo}', [VerificacionController::class, 'ver'])->name('verificacion.ver');
    Route::get('/v/{codigo}/pdf', [VerificacionController::class, 'pdf'])->name('verificacion.pdf');
});
Route::redirect('/verificar', '/v');

// URL corta propia (App\Services\EnlacesCortos\EnlacesCortos): /s/{código de
// la OT} abre el seguimiento con el código puesto; /e/{código} redirige al
// destino de un enlace corto y cuenta la visita.
Route::middleware('throttle:enlaces')->group(function () {
    Route::get('/s/{codigo}', [SeguimientoController::class, 'corto'])
        ->where('codigo', '[A-Za-z0-9-]{1,20}')->name('seguimiento.corto');
    Route::get('/e/{codigo}', EnlaceCortoController::class)->where('codigo', '[A-Za-z0-9-]{1,30}')->name('enlace');
});

Route::middleware('throttle:20,1')->group(function () {
    Route::get('/auth/azure', [AzureController::class, 'redirigir'])->name('auth.azure');
    Route::get('/auth/azure/callback', [AzureController::class, 'volver'])->name('auth.azure.callback');
});
