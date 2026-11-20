<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\ClasseController;
use App\Http\Controllers\Api\FamilleController;
use App\Http\Controllers\Api\VilleController;
use App\Http\Controllers\Api\FonctionController;
use App\Http\Controllers\Api\PhotoUploadController;
use App\Http\Controllers\Api\PaymentController;

// Routes publiques (sans authentification) - rate limiting anonyme via 'api'
Route::middleware(['throttle:api'])->group(function () {
    Route::get('/classes', [ClasseController::class, 'index']);
    Route::get('/familles', [FamilleController::class, 'index']);
    Route::get('/villes', [VilleController::class, 'index']);
    Route::get('/fonctions', [FonctionController::class, 'index']);

    // Route publique pour uploader des photos lors de l'inscription (avant authentification)
    Route::post('/photo/upload-inscription', [PhotoUploadController::class, 'uploadInscriptionPhoto']);

    // Paiement public (don en ligne depuis Welcome) - double limite payments
    Route::post('/payment', [PaymentController::class, 'store'])->middleware('throttle:payments');
});

// Webhook PayDunya (sans authentification, pas de rate limiting strict)
Route::post('/paydunya/webhook', [PaymentController::class, 'webhook'])->name('paydunya.webhook');