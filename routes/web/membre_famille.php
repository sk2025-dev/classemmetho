<?php

use Illuminate\Support\Facades\Route;

// Membre Famille
Route::middleware(['auth', 'role:membre_famille'])->group(function () {
    Route::get('/membre-famille/annuaire', [\App\Http\Controllers\MembreFamille\AnnuaireController::class, 'index'])->name('membre_famille.annuaire.index');
    Route::get('/membre-famille/prieres', [\App\Http\Controllers\MembreFamille\Prieres\PrieresController::class, 'index'])->name('membre_famille.prieres.index');
    Route::get('/membre-famille/dashboard', [\App\Http\Controllers\MembreFamille\DashboardController::class, 'index'])->name('membre_famille.dashboard');
    Route::get('/membre-famille/presences', [\App\Http\Controllers\MembreFamille\PresencesController::class, 'index'])->name('membre_famille.presences.index');
    Route::post('/membre-famille/prieres', [\App\Http\Controllers\MembreFamille\Prieres\PrieresController::class, 'store'])->name('membre_famille.prieres.store');
    Route::patch('/membre-famille/prieres/{priere}/commentaire', [\App\Http\Controllers\MembreFamille\Prieres\PrieresController::class, 'updateTestimony'])->name('membre_famille.prieres.testimony');
    Route::post('/membre-famille/prieres/{priere}/mark-read', [\App\Http\Controllers\MembreFamille\Prieres\PrieresController::class, 'markAsRead'])->name('membre_famille.prieres.mark-read');
    Route::patch('/membre-famille/prieres/{priere}/status', [\App\Http\Controllers\MembreFamille\Prieres\PrieresController::class, 'updateStatus'])->name('membre_famille.prieres.status');
    Route::patch('/membre-famille/prieres/{priere}/exaucee', [\App\Http\Controllers\MembreFamille\Prieres\PrieresController::class, 'markFulfilled'])->name('membre_famille.prieres.fulfilled');
    Route::patch('/membre-famille/prieres/{priere}/non-exaucee', [\App\Http\Controllers\MembreFamille\Prieres\PrieresController::class, 'markUnfulfilled'])->name('membre_famille.prieres.unfulfilled');
    Route::get('/membre-famille/sondages', [\App\Http\Controllers\MembreFamille\Sondage\SondageController::class, 'index'])->name('membre_famille.sondages.index');
    Route::get('/membre-famille/sondages/{id}', [\App\Http\Controllers\MembreFamille\Sondage\SondageController::class, 'show'])->whereNumber('id')->name('membre_famille.sondages.show');
    Route::post('/membre-famille/sondages/{id}/reponses', [\App\Http\Controllers\MembreFamille\Sondage\SondageController::class, 'storeResponse'])->whereNumber('id')->name('membre_famille.sondages.responses.store');
    Route::get('/membre-famille/inscriptions', [\App\Http\Controllers\MembreFamille\InscriptionsController::class, 'index'])->name('membre_famille.inscriptions');
    Route::get('/membre-famille/tribu', [\App\Http\Controllers\MembreFamille\TribuController::class, 'index'])->name('membre_famille.tribu.index');
    Route::get('/membre-famille/tribu/finances', [\App\Http\Controllers\MembreFamille\TribuController::class, 'finances'])->name('membre_famille.tribu.finances');
    Route::post('/membre-famille/tribu/membres/{user}/relancer', [\App\Http\Controllers\MembreFamille\TribuController::class, 'relancerMembre'])->name('membre_famille.tribu.membres.relancer');
    Route::post('/membre-famille/tribu/membres/relancer-tous', [\App\Http\Controllers\MembreFamille\TribuController::class, 'relancerTousRetardataires'])->name('membre_famille.tribu.membres.relancer-tous');
    Route::get('/membre-famille/tribu/presences', [\App\Http\Controllers\MembreFamille\TribuController::class, 'presences'])->name('membre_famille.tribu.presences');
    Route::post('/membre-famille/tribu/presences/{activite}/membres/{membre}/justifier', [\App\Http\Controllers\MembreFamille\TribuController::class, 'justifierAbsence'])->name('membre_famille.tribu.presences.justifier');
    Route::get('/membre-famille/tribu/assigner', [\App\Http\Controllers\MembreFamille\TribuController::class, 'assigner'])->name('membre_famille.tribu.assigner');
    Route::get('/membre-famille/tribu/historique-transferts', [\App\Http\Controllers\MembreFamille\TribuController::class, 'historique'])->name('membre_famille.tribu.historique-transferts');
    Route::post('/membre-famille/tribu/demander-transfert', [\App\Http\Controllers\MembreFamille\TribuController::class, 'demanderTransfert'])->name('membre_famille.tribu.demander-transfert');
    Route::post('/membre-famille/tribu/demandes/{demande}/valider', [\App\Http\Controllers\MembreFamille\TribuController::class, 'validerTransfert'])->name('membre_famille.tribu.demandes.valider');
    Route::post('/membre-famille/tribu/demandes/{demande}/refuser', [\App\Http\Controllers\MembreFamille\TribuController::class, 'refuserTransfert'])->name('membre_famille.tribu.demandes.refuser');
    Route::post('/membre-famille/tribu/demandes/valider-plusieurs', [\App\Http\Controllers\MembreFamille\TribuController::class, 'validerTransfertBulk'])->name('membre_famille.tribu.demandes.valider-bulk');
    Route::post('/membre-famille/tribu/demandes/refuser-plusieurs', [\App\Http\Controllers\MembreFamille\TribuController::class, 'refuserTransfertBulk'])->name('membre_famille.tribu.demandes.refuser-bulk');
    Route::get('/membre-famille/profile/edit', [\App\Http\Controllers\MembreFamille\ProfileController::class, 'edit'])->name('membre_famille.profile.edit');
    Route::put('/membre-famille/profile/update', [\App\Http\Controllers\MembreFamille\ProfileController::class, 'update'])->name('membre_famille.profile.update');
    Route::get('/membre-famille/liturgie', [\App\Http\Controllers\MembreFamille\LiturgieController::class, 'index'])->name('membre_famille.liturgie.index');
    Route::get('/membre-famille/liturgie/nouvelle', [\App\Http\Controllers\MembreFamille\LiturgieController::class, 'create'])->name('membre_famille.liturgie.create');
    Route::get('/membre-famille/liturgie/nouvelle/formulaire', [\App\Http\Controllers\MembreFamille\LiturgieController::class, 'createForm'])->name('membre_famille.liturgie.form');
    Route::post('/membre-famille/liturgie', [\App\Http\Controllers\MembreFamille\LiturgieController::class, 'store'])->name('membre_famille.liturgie.store');
    Route::get('/membre-famille/liturgie/{id}/certificat', [\App\Http\Controllers\MembreFamille\LiturgieController::class, 'certificat'])->name('membre_famille.liturgie.certificat');
    Route::post('/membre-famille/annonces', [\App\Http\Controllers\MembreFamille\AnnonceController::class, 'store'])->name('membre_famille.annonces.store');
    Route::post('/membre-famille/flash-annonces', [\App\Http\Controllers\MembreFamille\FlashAnnonceController::class, 'store'])->name('membre_famille.flash_annonces.store');
    Route::get('/membre-famille/annonces/{id}/fiche', [\App\Http\Controllers\MembreFamille\AnnonceController::class, 'fiche'])->name('membre_famille.annonces.fiche');

    // Finances (MembreFamille)
    Route::get('/membre-famille/tresorerie', [\App\Http\Controllers\MembreFamille\FinancesController::class, 'index'])
        ->name('membre_famille.finances.index');
    Route::post('/membre-famille/finances/paiements', [\App\Http\Controllers\MembreFamille\FinancesController::class, 'storePaiement'])
        ->middleware('throttle:payments')
        ->name('membre_famille.finances.paiements.store');
    Route::post('/membre-famille/finances/paiements/initiate', [\App\Http\Controllers\MembreFamille\FinancesController::class, 'initiatePaiement'])
        ->middleware('throttle:payments')
        ->name('membre_famille.finances.paiements.initiate');
    Route::post('/membre-famille/finances/dons', [\App\Http\Controllers\MembreFamille\FinancesController::class, 'storeDon'])
        ->middleware('throttle:payments')
        ->name('membre_famille.finances.dons.store');
    Route::get('/membre-famille/finances/paiement/{paiement}/verify', [\App\Http\Controllers\MembreFamille\FinancesController::class, 'verifyPaiement'])
        ->name('membre_famille.finances.paiement.verify');

    // Programmes Membre (LECTURE SEULE)
    Route::get('/membre-famille/programmes', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'index'])->name('membre_famille.programmes');
    Route::get('/membre-famille/programmes/all', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'allProgrammes'])->name('membre_famille.programmes.all');
    Route::get('/membre-famille/programmes/history', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'historyProgrammes'])->name('membre_famille.programmes.history');
    Route::get('/membre-famille/api/events/by-month', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'getEventsByMonth'])->name('membre_famille.api.events.by-month');
    Route::get('/membre-famille/api/events/{id}', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'showEvent'])->name('membre_famille.api.events.show');
    Route::get('/membre-famille/api/gallery/media', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'getGalleryMedia'])->name('membre_famille.api.gallery.index');
    Route::get('/membre-famille/api/gallery/media/{id}', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'showMedia'])->name('membre_famille.api.gallery.show');
    Route::get('/membre-famille/api/events/{eventId}/media', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'getMediaByEvent'])->name('membre_famille.api.events.media');
    Route::get('/membre-famille/programmes/history/filter', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'getHistoryProgrammes'])->name('membre_famille.programmes.history.filter');
    Route::get('/membre-famille/galerie/filter', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'getGalleryMediaFiltered'])->name('membre_famille.galerie.filter');
});

// Marquage présences - accessible à membre_famille et responsable_famille marqués "marqueur de présence"
Route::middleware(['auth', 'role:membre_famille,responsable_famille'])->group(function () {
    Route::get('/membre-famille/presences/marquage', [\App\Http\Controllers\PresenceConducteurController::class, 'indexMarqueur'])
        ->name('membre_famille.presences.marquage.index');
    Route::get('/membre-famille/presences/marquage/programmes-activites', [\App\Http\Controllers\PresenceConducteurController::class, 'activitesProgramme'])
        ->name('membre_famille.presences.marquage.programmes_activites');
    Route::get('/membre-famille/presences/marquage/programmes/{event}/presences', [\App\Http\Controllers\Api\PresenceController::class, 'programmeSummary'])
        ->whereNumber('event')
        ->name('membre_famille.presences.marquage.programmes.presences');
    Route::post('/membre-famille/presences/marquage/marquer', [\App\Http\Controllers\Api\PresenceController::class, 'marquerPresenceManuelle'])
        ->name('membre_famille.presences.marquage.marquer');
});