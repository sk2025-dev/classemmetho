<?php

use Illuminate\Support\Facades\Route;

// Photos en direct (conducteur + marqueur de présence) — session web requise
Route::middleware(['auth'])->group(function () {
    Route::post('/activities/{eventId}/quick-photo', [\App\Http\Controllers\Api\LivePhotoController::class, 'store'])->name('activities.quick-photo');
    Route::get('/activities/{eventId}/photos-count', [\App\Http\Controllers\Api\LivePhotoController::class, 'count'])->name('activities.photos-count');
});

// Pointage de sa propre présence via scan caméra intégré (membre connecté)
Route::middleware(['auth'])->group(function () {
    Route::post('/presence/scan-self', [\App\Http\Controllers\Api\PresenceController::class, 'scanSelf'])->name('presence.scan-self');
});