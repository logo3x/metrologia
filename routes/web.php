<?php

use App\Http\Controllers\Auth\AzureController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('throttle:20,1')->group(function () {
    Route::get('/auth/azure', [AzureController::class, 'redirigir'])->name('auth.azure');
    Route::get('/auth/azure/callback', [AzureController::class, 'volver'])->name('auth.azure.callback');
});
