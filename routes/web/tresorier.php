<?php

use Illuminate\Support\Facades\Route;

// Trésorier de Classe (middleware auth + role:conducteur + vérif trésorier en controller)
Route::middleware(['auth', 'role:conducteur'])->group(function () {
    Route::get('/tresorier/tresorerie', [\App\Http\Controllers\Conducteur\TresorerieController::class, 'indexTresorier'])
        ->name('tresorier.tresorerie.index');
    Route::post('/tresorier/tresorerie/paiements', [\App\Http\Controllers\Conducteur\TresorerieController::class, 'storePaiement'])
        ->name('tresorier.tresorerie.paiements.store');
    Route::post('/tresorier/tresorerie/dons', [\App\Http\Controllers\Conducteur\TresorerieController::class, 'storeDon'])
        ->name('tresorier.tresorerie.dons.store');
    Route::post('/tresorier/tresorerie/rappels', [\App\Http\Controllers\Conducteur\TresorerieController::class, 'storeRappelTresorier'])
        ->name('tresorier.tresorerie.rappels.store');
});