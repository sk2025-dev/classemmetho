<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Page d'accueil
Route::get('/', function () {
    return Inertia::render('Welcome', [
        'paydunya_configured' => \App\Http\Controllers\Public\DonationController::isConfigured(),
    ]);
});

// Vérification certificat (page publique)
Route::get('/certificat/verification/{reference}', [\App\Http\Controllers\Public\CertificatVerificationController::class, 'show'])
    ->name('certificat.verification');

// Sondages publics - accessible aux invites pour voir, authentification requise pour repondre
Route::get('/sondages/public/{token}', [\App\Http\Controllers\Public\SondageController::class, 'show'])
    ->name('sondages.public.show');

Route::middleware(['auth', 'throttle:6,1'])->group(function () {
    Route::get('/sondages/public/{token}/repondre', [\App\Http\Controllers\Public\SondageController::class, 'respond'])
        ->name('sondages.public.respond');
    Route::post('/sondages/public/{token}/reponses', [\App\Http\Controllers\Public\SondageController::class, 'storeResponse'])
        ->name('sondages.public.responses.store');
});

// Dons anonymes
Route::post('/dons/anonyme', [\App\Http\Controllers\Public\DonationController::class, 'storeAnonymous'])
    ->middleware('throttle:payments')
    ->name('public.dons.anonyme.store');
Route::get('/dons/anonyme/verify', [\App\Http\Controllers\Public\DonationController::class, 'verifyAnonymous'])
    ->name('public.dons.anonyme.verify');
Route::get('/dons/recu/{reference}', [\App\Http\Controllers\Public\DonationController::class, 'downloadReceipt'])
    ->name('public.dons.recu');

// Page de scan présence (marqueur de présence)
Route::middleware(['auth'])->get('/presence/{token}', [\App\Http\Controllers\Public\PresenceScanController::class, 'show'])
    ->name('presence.scan.show');