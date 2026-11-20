<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\PhotoUploadController;
use App\Http\Controllers\PhotoController;

// Upload photo authentifié - rate limiting 'api' (60 req/min user)
Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::post('/photo/upload', [PhotoController::class, 'upload']);
    Route::post('/profile/photo/upload', [PhotoUploadController::class, 'uploadProfilePhoto']);
    Route::delete('/profile/photo/delete', [PhotoUploadController::class, 'deleteProfilePhoto']);
    Route::delete('/photo/delete', [PhotoController::class, 'delete']);
});