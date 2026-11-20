<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;

// Authentification par token (appli mobile / clients sans session navigateur)
// Blocage progressif géré dans AuthController::login()
Route::post('/auth/login', [AuthController::class, 'login']);
Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
});