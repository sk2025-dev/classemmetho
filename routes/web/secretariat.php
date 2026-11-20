<?php

use Illuminate\Support\Facades\Route;

// Secrétariat
Route::middleware(['auth', 'role:secretariat'])->group(function () {
    Route::get('/secretariat/dashboard', [\App\Http\Controllers\Secretariat\DashboardController::class, 'index'])->name('secretariat.dashboard');
    Route::post('/secretariat/annonces/{id}/archiver', [\App\Http\Controllers\Secretariat\AnnonceController::class, 'archiver'])->name('secretariat.annonces.archiver');
    Route::get('/secretariat/annonces/{id}/fiche', [\App\Http\Controllers\Secretariat\AnnonceController::class, 'fiche'])->name('secretariat.annonces.fiche');
});