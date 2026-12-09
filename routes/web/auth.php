<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

// Pages d'authentification (Inertia)
Route::get('/login', function () {
    return Inertia::render('login');
})->middleware('guest')->name('login');

// Route de login protégée par le blocage progressif (géré dans LoginController)
Route::post('/login', [\App\Http\Controllers\Auth\LoginController::class, 'login'])->middleware('guest')->name('login.attempt');

// Routes authentifiées de base
Route::middleware(['auth'])->group(function () {
    // Route de déconnexion
    Route::post('/logout', [\App\Http\Controllers\Auth\LoginController::class, 'logout'])->name('logout');

    // Profil utilisateur
    Route::get('/profile', [\App\Http\Controllers\Profile\ProfileController::class, 'show'])->name('profile.show');
    Route::get('/ma-carte-virtuelle', [\App\Http\Controllers\CarteVirtuelleController::class, 'index'])->name('carte.virtuelle');
    Route::post('/profile/update', [\App\Http\Controllers\Profile\ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/photo', [\App\Http\Controllers\Profile\ProfileController::class, 'updatePhoto'])->name('profile.photo');
    Route::post('/profile/identifier', [\App\Http\Controllers\Profile\ProfileController::class, 'updateIdentifier'])->name('profile.identifier');
    Route::post('/profile/password', [\App\Http\Controllers\Profile\ProfileController::class, 'changePassword'])->name('profile.password');
    Route::post('/profile/signature', [\App\Http\Controllers\Profile\ProfileController::class, 'updateSignature'])->name('profile.signature');
    Route::post('/profile/classe-cachet', [\App\Http\Controllers\Profile\ProfileController::class, 'updateClasseCachet'])->name('profile.classe-cachet');
    Route::post('/profile/classe-theme', [\App\Http\Controllers\Profile\ProfileController::class, 'updateClasseTheme'])->name('profile.classe-theme');

    // Route générique /dashboard redirige selon le rôle connecté
    Route::get('/dashboard', function () {
        $user = Auth::user();
        if (!$user) return redirect()->route('login');

        switch ($user->role) {
            case 'admin':
                return redirect()->route('admin.dashboard');
            case 'conducteur':
            case 'bureau_conducteur':
                return redirect()->route('conducteur.dashboard');
            case 'pasteur':
                return redirect()->route('pasteur.dashboard');
            case 'responsable_famille':
                return redirect()->route('responsable_famille.dashboard');
            case 'membre_famille':
                return redirect()->route('membre_famille.dashboard');
            default:
                return Inertia::render('Dashboard');
        }
    })->name('dashboard');

    // Changement mot de passe
    Route::get('/profile/change-password', [\App\Http\Controllers\Profile\ChangePasswordController::class, 'show'])->name('profile.change-password');
    Route::post('/profile/change-password', [\App\Http\Controllers\Profile\ChangePasswordController::class, 'update'])->name('profile.change-password.update');
});