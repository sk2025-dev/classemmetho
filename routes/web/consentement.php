<?php

use Illuminate\Support\Facades\Route;

// Consentement aux conditions d'utilisation des données personnelles
Route::middleware(['auth'])->group(function () {
    Route::get('/consentement', [\App\Http\Controllers\ConsentementController::class, 'show'])
        ->name('consentement.show');
    Route::post('/consentement/valider', [\App\Http\Controllers\ConsentementController::class, 'valider'])
        ->name('consentement.valider');
});