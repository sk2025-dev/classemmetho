<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AddressController;

// Routes d'adresses - rate limiting via 'api' (anonyme: 15/min, auth: 60/min)
Route::middleware(['throttle:api'])->group(function () {
    Route::post('/address/autocomplete', [AddressController::class, 'autocomplete']);
    Route::post('/address/details', [AddressController::class, 'details']);
    Route::post('/address/validate', [AddressController::class, 'validate']);
});