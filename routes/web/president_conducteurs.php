<?php

use Illuminate\Support\Facades\Route;

// Président des Conducteurs
Route::middleware(['auth', 'role:bureau_conducteur'])->group(function () {
    Route::get('/president-conducteurs/fiches-conducteurs', [\App\Http\Controllers\PresidentConducteurs\LiturgieController::class, 'fichesRegroupees'])->name('president_conducteurs.fiches_regroupees');
    Route::get('/president-conducteurs/dashboard', [\App\Http\Controllers\PresidentConducteurs\DashboardController::class, 'index'])->name('president_conducteurs.dashboard');

    // Présences - statistiques
    Route::get('/president-conducteurs/presences/stats', [\App\Http\Controllers\PresidentConducteurs\PresencesController::class, 'stats'])->name('president_conducteurs.presences.stats');

    // Validation des actes
    Route::get('/president-conducteurs/liturgie/historique', [\App\Http\Controllers\PresidentConducteurs\LiturgieController::class, 'historique'])->name('president_conducteurs.liturgie.historique');
    Route::post('/president-conducteurs/liturgie/{id}/transition', [\App\Http\Controllers\PresidentConducteurs\LiturgieController::class, 'transition'])->name('president_conducteurs.liturgie.transition');
    Route::put('/president-conducteurs/liturgie/{id}/programme', [\App\Http\Controllers\PresidentConducteurs\LiturgieController::class, 'updateProgramme'])->name('president_conducteurs.liturgie.programme.update');
    Route::post('/president-conducteurs/liturgie/{id}/programme/cloture', [\App\Http\Controllers\PresidentConducteurs\LiturgieController::class, 'clotureProgramme'])->name('president_conducteurs.liturgie.programme.cloture');
    Route::get('/president-conducteurs/liturgie/{id}/fiche-conducteur', [\App\Http\Controllers\PresidentConducteurs\LiturgieController::class, 'ficheConducteur'])->name('president_conducteurs.liturgie.fiche_conducteur');
    Route::get('/president-conducteurs/liturgie/{id}/fiche-priere', [\App\Http\Controllers\PresidentConducteurs\LiturgieController::class, 'fichePriere'])->name('president_conducteurs.liturgie.fiche_priere');
    Route::post('/president-conducteurs/annonces', [\App\Http\Controllers\PresidentConducteurs\AnnonceController::class, 'store'])->name('president_conducteurs.annonces.store');

    // Trésorerie
    Route::post('/president-conducteurs/tresorerie/encouragement', [\App\Http\Controllers\PresidentConducteurs\DashboardController::class, 'storeEncouragement'])->name('president_conducteurs.tresorerie.encouragement');

    // Flash info
    Route::post('/president-conducteurs/flash-info', [\App\Http\Controllers\PresidentConducteurs\DashboardController::class, 'storeFlashInfo'])->name('president_conducteurs.flash_info.store');
    Route::put('/president-conducteurs/flash-info/{flashInfo}', [\App\Http\Controllers\PresidentConducteurs\DashboardController::class, 'updateFlashInfo'])->name('president_conducteurs.flash_info.update');
    Route::delete('/president-conducteurs/flash-info/{flashInfo}', [\App\Http\Controllers\PresidentConducteurs\DashboardController::class, 'destroyFlashInfo'])->name('president_conducteurs.flash_info.destroy');

    // Sondages
    Route::get('/president-conducteurs/sondages/{id}/details', [\App\Http\Controllers\PresidentConducteurs\Sondage\SondageController::class, 'details'])->whereNumber('id')->name('president_conducteurs.sondages.details');
    Route::get('/president-conducteurs/sondages/{id}/export', [\App\Http\Controllers\PresidentConducteurs\Sondage\SondageController::class, 'export'])->whereNumber('id')->name('president_conducteurs.sondages.export');
});