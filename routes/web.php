<?php

use App\Http\Controllers\Auth\AzureController;
use App\Http\Controllers\Publico\SeguimientoController;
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

Route::middleware('throttle:20,1')->group(function () {
    Route::get('/auth/azure', [AzureController::class, 'redirigir'])->name('auth.azure');
    Route::get('/auth/azure/callback', [AzureController::class, 'volver'])->name('auth.azure.callback');
});
