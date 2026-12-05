<?php

use Illuminate\Support\Facades\Route;

// Admin - Middleware role:admin
Route::middleware(['auth', 'role:admin'])->group(function () {
    // Tableau de bord Admin
    Route::get('/admin/dashboard', [\App\Http\Controllers\Admin\DashboardController::class, 'index'])->name('admin.dashboard');
    Route::get('/admin/prieres', [\App\Http\Controllers\Admin\PrieresController::class, 'index'])->name('admin.prieres.index');
    Route::get('/admin/sondages', [\App\Http\Controllers\Admin\Sondage\SondageController::class, 'index'])->name('admin.sondages.index');
    Route::get('/admin/sondages/{id}/export', [\App\Http\Controllers\Admin\Sondage\SondageController::class, 'export'])->whereNumber('id')->name('admin.sondages.export');
    Route::get('/admin/sondages/{id}', [\App\Http\Controllers\Admin\Sondage\SondageController::class, 'show'])->whereNumber('id')->name('admin.sondages.show');
    Route::get('/admin/inscriptions/type-selection', [\App\Http\Controllers\Admin\InscriptionsController::class, 'typeSelection'])->name('admin.inscriptions.type-selection');
    Route::post('/admin/inscriptions/import-excel', [\App\Http\Controllers\ExcelImportController::class, 'import'])->name('admin.inscriptions.import-excel');

    // Routes pour créer inscriptions directement
    Route::get('/admin/inscriptions/famille/create', [\App\Http\Controllers\Admin\AdminInscriptionsController::class, 'createFamilyForm'])->name('admin.inscriptions.famille.create');
    Route::get('/admin/inscriptions/conducteur/create', [\App\Http\Controllers\Admin\AdminInscriptionsController::class, 'createConductorForm'])->name('admin.inscriptions.conducteur.create');
    Route::get('/admin/inscriptions/pasteur/create', [\App\Http\Controllers\Admin\AdminInscriptionsController::class, 'createPastorForm'])->name('admin.inscriptions.pasteur.create');
    Route::post('/admin/inscriptions/famille', [\App\Http\Controllers\Admin\AdminInscriptionsController::class, 'storeFamily'])->name('admin.inscriptions.famille.store');
    Route::post('/admin/inscriptions/conducteur', [\App\Http\Controllers\Admin\AdminInscriptionsController::class, 'storeConductor'])->name('admin.inscriptions.conducteur.store');
    Route::post('/admin/inscriptions/pasteur', [\App\Http\Controllers\Admin\AdminInscriptionsController::class, 'storePastor'])->name('admin.inscriptions.pasteur.store');

    Route::get('/admin/administration', [\App\Http\Controllers\Admin\AdministrationController::class, 'index'])->name('admin.administration');

    // Module Annuaire (Admin - accès global)
    Route::prefix('admin/annuaire')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\AnnuaireController::class, 'index'])->name('admin.annuaire.index');
        Route::get('/search', [\App\Http\Controllers\Admin\AnnuaireController::class, 'search'])->name('admin.annuaire.search');
        Route::get('/export', [\App\Http\Controllers\Admin\AnnuaireController::class, 'export'])->name('admin.annuaire.export');
        Route::get('/stats', [\App\Http\Controllers\Admin\AnnuaireController::class, 'stats'])->name('admin.annuaire.stats');
    });

    // Classes
    Route::resource('/admin/classes', \App\Http\Controllers\Admin\ClasseController::class)
        ->parameters(['classes' => 'classe']);
    Route::patch('/admin/classes/{classe}/status', [\App\Http\Controllers\Admin\ClasseController::class, 'toggleStatus'])->name('classes.toggle-status');

    // Paramètres du site
    Route::post('/admin/parametres/carte-theme', [\App\Http\Controllers\Admin\SiteSettingController::class, 'updateCarteTheme'])->name('admin.parametres.carte-theme');
    Route::post('/admin/parametres/pasteur-principal', [\App\Http\Controllers\Admin\SiteSettingController::class, 'updatePasteurPrincipal'])->name('admin.parametres.pasteur-principal');
    Route::post('/admin/parametres/consentement', [\App\Http\Controllers\Admin\SiteSettingController::class, 'updateConsentement'])->name('admin.parametres.consentement');

    // Fonctions
    Route::resource('/admin/fonctions', \App\Http\Controllers\Admin\FonctionController::class);

    // Notifications
    Route::get('/admin/notifications', [\App\Http\Controllers\Admin\NotificationsController::class, 'index'])->name('admin.notifications');
    Route::get('/admin/notifications/{id}', [\App\Http\Controllers\Admin\NotificationsController::class, 'show'])->name('admin.notifications.show');

    // Annonces (Admin - flash info paroissial)
    Route::get('/admin/annonces', [\App\Http\Controllers\Admin\AnnonceController::class, 'index'])->name('admin.annonces.index');
    Route::post('/admin/annonces', [\App\Http\Controllers\Admin\AnnonceController::class, 'store'])->name('admin.annonces.store');
    Route::post('/admin/annonces/{id}/archiver', [\App\Http\Controllers\Admin\AnnonceController::class, 'archiver'])->name('admin.annonces.archiver');
    Route::post('/admin/annonces/{id}/valider', [\App\Http\Controllers\Admin\AnnonceController::class, 'valider'])->name('admin.annonces.valider');
    Route::post('/admin/annonces/{id}/rejeter', [\App\Http\Controllers\Admin\AnnonceController::class, 'rejeter'])->name('admin.annonces.rejeter');
    Route::delete('/admin/annonces/{id}', [\App\Http\Controllers\Admin\AnnonceController::class, 'destroy'])->name('admin.annonces.destroy');

    // Module Présences (Admin)
    Route::get('/admin/presences', [\App\Http\Controllers\Admin\PresencesController::class, 'index'])->name('admin.presences.index');
    Route::get('/admin/presences/export', [\App\Http\Controllers\Admin\PresencesController::class, 'export'])->name('admin.presences.export');

    // Module Actes Liturgiques (Admin)
    Route::get('/admin/liturgie', [\App\Http\Controllers\Admin\LiturgieController::class, 'index'])->name('admin.liturgie.index');
    Route::post('/admin/liturgie', [\App\Http\Controllers\Admin\LiturgieController::class, 'store'])->name('admin.liturgie.store');
    Route::put('/admin/liturgie/{id}', [\App\Http\Controllers\Admin\LiturgieController::class, 'update'])->name('admin.liturgie.update');
    Route::post('/admin/liturgie/{id}/transition', [\App\Http\Controllers\Admin\LiturgieController::class, 'transition'])->name('admin.liturgie.transition');
    Route::post('/admin/liturgie/{id}/refuse', [\App\Http\Controllers\Admin\LiturgieController::class, 'refuse'])->name('admin.liturgie.refuse');
    Route::delete('/admin/liturgie/{id}', [\App\Http\Controllers\Admin\LiturgieController::class, 'destroy'])->name('admin.liturgie.destroy');
    Route::get('/admin/liturgie/{id}/certificat', [\App\Http\Controllers\Pasteur\LiturgieController::class, 'certificat'])->name('admin.liturgie.certificat');
    Route::get('/admin/liturgie/{id}/fiche', [\App\Http\Controllers\Pasteur\LiturgieController::class, 'fiche'])->name('admin.liturgie.fiche');

    // Campagnes sacrements
    Route::get('/admin/liturgie/campagne-sacrements', [\App\Http\Controllers\Admin\CampagneSacrementController::class, 'index'])
        ->name('admin.liturgie.campagne_sacrements.index');
    Route::post('/admin/liturgie/campagne-sacrements', [\App\Http\Controllers\Admin\CampagneSacrementController::class, 'store'])
        ->name('admin.liturgie.campagne_sacrements.store');
    Route::post('/admin/liturgie/campagne-sacrements/{campagne}/fermer', [\App\Http\Controllers\Admin\CampagneSacrementController::class, 'fermer'])
        ->name('admin.liturgie.campagne_sacrements.fermer');
    Route::post('/admin/liturgie/campagne-sacrements/{campagne}/reouvrir', [\App\Http\Controllers\Admin\CampagneSacrementController::class, 'reouvrir'])
        ->name('admin.liturgie.campagne_sacrements.reouvrir');
    Route::post('/admin/liturgie/campagne-sacrements/{campagne}/archiver', [\App\Http\Controllers\Admin\CampagneSacrementController::class, 'archiver'])
        ->name('admin.liturgie.campagne_sacrements.archiver');

    // Module Trésorerie (Admin)
    Route::get('/admin/tresorerie', [\App\Http\Controllers\Admin\TresorerieController::class, 'index'])
        ->name('admin.tresorerie.index');
    Route::get('/admin/tresorerie/export', [\App\Http\Controllers\Admin\TresorerieController::class, 'export'])
        ->name('admin.tresorerie.export');

    // Codes familles
    Route::get('/admin/families', [\App\Http\Controllers\Admin\FamilyCodeController::class, 'index'])->name('admin.families.index');
    Route::post('/admin/families/generate-all', [\App\Http\Controllers\Admin\FamilyCodeController::class, 'generateAll'])->name('admin.families.generate-all');
    Route::post('/admin/families/{id}/generate', [\App\Http\Controllers\Admin\FamilyCodeController::class, 'generate'])->name('admin.families.generate');

    // Actions Legacy (Approve/Reject)
    Route::post('/inscriptions/{id}/approve', [\App\Http\Controllers\Admin\InscriptionApprovalController::class, 'approve'])->name('inscriptions.approve');
    Route::post('/inscriptions/{id}/reject', [\App\Http\Controllers\Admin\InscriptionApprovalController::class, 'reject'])->name('inscriptions.reject');

    // Actions CRUD (Comptes, Membres, Status)
    Route::put('/comptes/{id}', [\App\Http\Controllers\Admin\AdministrationController::class, 'updateCompte'])->name('comptes.update');
    Route::delete('/comptes/{id}', [\App\Http\Controllers\Admin\AdministrationController::class, 'destroyCompte'])->name('comptes.destroy');

    Route::post('/membres', [\App\Http\Controllers\Admin\AdministrationController::class, 'storeMembre'])->name('membres.store');
    Route::put('/membres/{id}', [\App\Http\Controllers\Admin\AdministrationController::class, 'updateMembre'])->name('membres.update');
    Route::delete('/membres/{id}', [\App\Http\Controllers\Admin\AdministrationController::class, 'destroyMembre'])->name('membres.destroy');
    Route::post('/admin/membres', [\App\Http\Controllers\Admin\AdministrationController::class, 'storeMembre'])->name('admin.membres.store');
    Route::get('/admin/membres/{id}', [\App\Http\Controllers\Admin\UserManagementController::class, 'show'])->name('admin.membres.show');
    Route::put('/admin/membres/{id}', [\App\Http\Controllers\Admin\AdministrationController::class, 'updateMembre'])->name('admin.membres.update');
    Route::delete('/admin/membres/{id}', [\App\Http\Controllers\Admin\AdministrationController::class, 'destroyMembre'])->name('admin.membres.destroy');
    Route::patch('/admin/membres/{id}/status', [\App\Http\Controllers\Admin\UserManagementController::class, 'updateStatus'])->name('admin.membres.status');
    Route::post('/admin/membres/{id}/president-conducteurs', [\App\Http\Controllers\Admin\AdministrationController::class, 'assignPresidentConducteurs'])->name('admin.membres.president_conducteurs.assign');
    Route::delete('/admin/membres/{id}/president-conducteurs', [\App\Http\Controllers\Admin\AdministrationController::class, 'unassignPresidentConducteurs'])->name('admin.membres.president_conducteurs.unassign');
    Route::post('/admin/membres/{id}/secretariat', [\App\Http\Controllers\Admin\AdministrationController::class, 'assignSecretariat'])->name('admin.membres.secretariat.assign');
    Route::delete('/admin/membres/{id}/secretariat', [\App\Http\Controllers\Admin\AdministrationController::class, 'unassignSecretariat'])->name('admin.membres.secretariat.unassign');

    // Détails
    Route::get('/inscriptions/{id}', [\App\Http\Controllers\Admin\AdministrationController::class, 'getInscriptionDetails'])
        ->name('admin.inscriptions.details');
    Route::get('/actes/{id}', [\App\Http\Controllers\Admin\AdministrationController::class, 'getActeDetails'])
        ->name('admin.actes.details');
    Route::put('/status/{id}/{type}', [\App\Http\Controllers\Admin\AdministrationController::class, 'updateStatus'])
        ->name('admin.updateStatus');

    // Programmes Pasteur
    Route::get('/admin/programmes', [\App\Http\Controllers\Pasteur\ProgrammesPasteurController::class, 'index'])->name('admin.programmes');
    Route::get('/admin/programmes/classe/{id}', [\App\Http\Controllers\Pasteur\ProgrammesPasteurController::class, 'getClassProgrammes'])->name('admin.programmes.classe');
});