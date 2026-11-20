<?php

use Illuminate\Support\Facades\Route;

// Circuit des listes de baptême / première communion
Route::middleware('auth')->prefix('sacrements')->name('sacrements.')->group(function () {
    Route::get('/', [\App\Http\Controllers\SacrementController::class, 'index'])->name('index');
    Route::post('/dossiers', [\App\Http\Controllers\SacrementController::class, 'store'])->name('store');
    Route::post('/actions', [\App\Http\Controllers\SacrementController::class, 'action'])->name('action');
    Route::post('/reprendre', [\App\Http\Controllers\SacrementController::class, 'reprendre'])->name('reprendre');
    Route::post('/transmettre', [\App\Http\Controllers\SacrementController::class, 'transmit'])->name('transmit');
    Route::post('/listes/{liste}/candidats/{candidate}/refuser', [\App\Http\Controllers\SacrementController::class, 'refuseCandidate'])->name('refuse_candidate');
    Route::post('/candidats/decision-pastorale', [\App\Http\Controllers\SacrementController::class, 'decidePastoralCandidates'])->name('decide_pastoral_candidates');
    Route::post('/listes/validation-groupee', [\App\Http\Controllers\SacrementController::class, 'decideBatch'])->name('decide_batch');
    Route::post('/listes/{liste}/decision', [\App\Http\Controllers\SacrementController::class, 'decide'])->name('decide');
    Route::post('/campagnes', [\App\Http\Controllers\SacrementController::class, 'campaign'])->name('campaign');
    Route::get('/pieces/{piece}', [\App\Http\Controllers\SacrementController::class, 'piece'])->name('piece');
    Route::get('/dossiers/{acte}/certificat/{type}', [\App\Http\Controllers\SacrementController::class, 'certificate'])->name('certificate');
    Route::get('/listes/{liste}/pdf', [\App\Http\Controllers\SacrementController::class, 'listPdf'])->name('list_pdf');
});