<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\PresenceController;

// Présence via QR code (authentifié + marqueur de présence + rate limiting)
Route::middleware(['auth:sanctum', 'throttle:30,1'])->post('/presence', [PresenceController::class, 'store']);