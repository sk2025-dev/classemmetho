<?php

use Illuminate\Support\Facades\Route;

// Module FIMECO global
Route::middleware(['auth', 'fimeco'])->prefix('fimeco')->name('fimeco.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Fimeco\DashboardController::class, 'index'])->name('index');
    Route::post('/souscriptions', [\App\Http\Controllers\Fimeco\DashboardController::class, 'storeSouscription'])
        ->middleware('throttle:payments')
        ->name('souscriptions.store');
    Route::post('/versements', [\App\Http\Controllers\Fimeco\DashboardController::class, 'storeVersement'])
        ->middleware('throttle:payments')
        ->name('versements.store');
    Route::post('/cotisation', [\App\Http\Controllers\Fimeco\DashboardController::class, 'ensureCotisation'])
        ->middleware('throttle:payments')
        ->name('cotisation.ensure');
    Route::get('/familles/{family}/versements', [\App\Http\Controllers\Fimeco\DashboardController::class, 'familyVersements'])->name('familles.versements');
    // Imports bulk - PAS de throttle:payments (traitement en lot)
    Route::post('/import/souscriptions', [\App\Http\Controllers\Fimeco\ImportController::class, 'importSouscriptions'])->name('import.souscriptions');
    Route::post('/import/versements', [\App\Http\Controllers\Fimeco\ImportController::class, 'importVersements'])->name('import.versements');
});

// Point Focal FIMECO
Route::middleware(['auth', 'fimeco.classe'])->prefix('fimeco/classe')->name('fimeco.classe.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Fimeco\PointFocalController::class, 'index'])->name('index');
    Route::get('/familles/{family}/versements', [\App\Http\Controllers\Fimeco\PointFocalController::class, 'familyVersements'])->name('familles.versements');
});