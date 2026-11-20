<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\TresorerieController as AdminTresorerieController;
use App\Http\Controllers\Conducteur\TresorerieController as ConducteurTresorerieController;
use App\Http\Controllers\MembreFamille\FinancesController as MembreFamilleFinancesController;
use App\Http\Controllers\ResponsableFamille\TresorerieController as ResponsableFamilleTresorerieController;

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    // Trésorerie - Responsable de famille (paiements/dons = payments)
    Route::middleware(['role:responsable_famille', 'throttle:payments'])
        ->prefix('responsable-famille/tresorerie')
        ->group(function () {
            Route::post('/paiements', [ResponsableFamilleTresorerieController::class, 'storePaiement']);
            Route::post('/paiements/initiate', [ResponsableFamilleTresorerieController::class, 'initiatePaiement']);
            Route::post('/dons', [ResponsableFamilleTresorerieController::class, 'storeDon']);
        });

    // Trésorerie - Admin (paiements = payments)
    Route::middleware(['role:admin', 'throttle:payments'])
        ->prefix('admin/tresorerie')
        ->group(function () {
            Route::post('/cotisations', [AdminTresorerieController::class, 'storeCotisation']);
            Route::put('/cotisations/{cotisation}', [AdminTresorerieController::class, 'updateCotisation']);

            Route::post('/campagnes', [AdminTresorerieController::class, 'storeCampagne']);
            Route::put('/campagnes/{campagne}', [AdminTresorerieController::class, 'updateCampagne']);
            Route::post('/campagnes/{campagne}/close', [AdminTresorerieController::class, 'closeCampagne']);
        });

    // Trésorerie - Membre de famille (paiements/dons = payments)
    Route::middleware(['role:membre_famille', 'throttle:payments'])
        ->prefix('membre-famille/finances')
        ->group(function () {
            Route::post('/paiements', [MembreFamilleFinancesController::class, 'storePaiement']);
            Route::post('/dons', [MembreFamilleFinancesController::class, 'storeDon']);
        });

    // Trésorerie - Conducteur (cotisations = payments)
    Route::middleware(['role:conducteur', 'throttle:payments'])
        ->prefix('conducteur/tresorerie')
        ->group(function () {
            Route::post('/cotisations', [ConducteurTresorerieController::class, 'storeCotisation']);
        });

    // Programmes Conducteur - Présences (lecture = api standard)
    Route::middleware(['role:conducteur'])
        ->prefix('conducteur/programmes')
        ->group(function () {
            Route::get('/{event}/presences', [\App\Http\Controllers\Api\PresenceController::class, 'programmeSummary']);
        });
});