<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\InscriptionController;
use App\Http\Controllers\API\MemberController;
use App\Http\Controllers\AuthenticatedRegistrationController;

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    // Inscriptions API
    Route::get('/inscriptions/pending', [InscriptionController::class, 'pending']);
    Route::get('/inscriptions/{id}', [InscriptionController::class, 'show']);

    // Ajout de membre à la famille
    Route::post('/members/add-to-family', [MemberController::class, 'addToFamily']);

    // Enregistrement d'utilisateurs authentifiés (pas besoin d'approbation)
    Route::post('/authenticated/register/family', [AuthenticatedRegistrationController::class, 'registerFamily']);
    Route::post('/authenticated/register/conductor', [AuthenticatedRegistrationController::class, 'registerConductor']);
});