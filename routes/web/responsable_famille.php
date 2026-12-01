<?php

use Illuminate\Support\Facades\Route;

// Responsable Famille
Route::middleware(['auth', 'role:responsable_famille'])->group(function () {
    Route::get('/responsable-famille/annuaire', [\App\Http\Controllers\ResponsableFamille\AnnuaireController::class, 'index'])->name('responsable_famille.annuaire.index');
    Route::get('/responsable-famille/dashboard', [\App\Http\Controllers\ResponsableFamille\DashboardController::class, 'index'])->name('responsable_famille.dashboard');
    Route::get('/responsable-famille/tribu', [\App\Http\Controllers\MembreFamille\TribuController::class, 'index'])->name('responsable_famille.tribu.index');
    Route::get('/responsable-famille/tribu/finances', [\App\Http\Controllers\MembreFamille\TribuController::class, 'finances'])->name('responsable_famille.tribu.finances');
    Route::post('/responsable-famille/tribu/membres/{user}/relancer', [\App\Http\Controllers\MembreFamille\TribuController::class, 'relancerMembre'])->name('responsable_famille.tribu.membres.relancer');
    Route::post('/responsable-famille/tribu/membres/relancer-tous', [\App\Http\Controllers\MembreFamille\TribuController::class, 'relancerTousRetardataires'])->name('responsable_famille.tribu.membres.relancer-tous');
    Route::get('/responsable-famille/tribu/presences', [\App\Http\Controllers\MembreFamille\TribuController::class, 'presences'])->name('responsable_famille.tribu.presences');
    Route::post('/responsable-famille/tribu/presences/{activite}/membres/{membre}/justifier', [\App\Http\Controllers\MembreFamille\TribuController::class, 'justifierAbsence'])->name('responsable_famille.tribu.presences.justifier');
    Route::get('/responsable-famille/tribu/assigner', [\App\Http\Controllers\MembreFamille\TribuController::class, 'assigner'])->name('responsable_famille.tribu.assigner');
    Route::get('/responsable-famille/tribu/historique-transferts', [\App\Http\Controllers\MembreFamille\TribuController::class, 'historique'])->name('responsable_famille.tribu.historique-transferts');
    Route::post('/responsable-famille/tribu/demander-transfert', [\App\Http\Controllers\MembreFamille\TribuController::class, 'demanderTransfert'])->name('responsable_famille.tribu.demander-transfert');
    Route::post('/responsable-famille/tribu/demandes/{demande}/valider', [\App\Http\Controllers\MembreFamille\TribuController::class, 'validerTransfert'])->name('responsable_famille.tribu.demandes.valider');
    Route::post('/responsable-famille/tribu/demandes/{demande}/refuser', [\App\Http\Controllers\MembreFamille\TribuController::class, 'refuserTransfert'])->name('responsable_famille.tribu.demandes.refuser');
    Route::post('/responsable-famille/tribu/demandes/valider-plusieurs', [\App\Http\Controllers\MembreFamille\TribuController::class, 'validerTransfertBulk'])->name('responsable_famille.tribu.demandes.valider-bulk');
    Route::post('/responsable-famille/tribu/demandes/refuser-plusieurs', [\App\Http\Controllers\MembreFamille\TribuController::class, 'refuserTransfertBulk'])->name('responsable_famille.tribu.demandes.refuser-bulk');
    Route::get('/responsable-famille/prieres', [\App\Http\Controllers\ResponsableFamille\Prieres\PrieresController::class, 'index'])->name('responsable_famille.prieres.index');
    Route::post('/responsable-famille/prieres', [\App\Http\Controllers\ResponsableFamille\Prieres\PrieresController::class, 'store'])->name('responsable_famille.prieres.store');
    Route::patch('/responsable-famille/prieres/{priere}/commentaire', [\App\Http\Controllers\ResponsableFamille\Prieres\PrieresController::class, 'updateTestimony'])->name('responsable_famille.prieres.testimony');
    Route::post('/responsable-famille/prieres/{priere}/mark-read', [\App\Http\Controllers\ResponsableFamille\Prieres\PrieresController::class, 'markAsRead'])->name('responsable_famille.prieres.mark-read');
    Route::patch('/responsable-famille/prieres/{priere}/status', [\App\Http\Controllers\ResponsableFamille\Prieres\PrieresController::class, 'updateStatus'])->name('responsable_famille.prieres.status');
    Route::patch('/responsable-famille/prieres/{priere}/exaucee', [\App\Http\Controllers\ResponsableFamille\Prieres\PrieresController::class, 'markFulfilled'])->name('responsable_famille.prieres.fulfilled');
    Route::patch('/responsable-famille/prieres/{priere}/non-exaucee', [\App\Http\Controllers\ResponsableFamille\Prieres\PrieresController::class, 'markUnfulfilled'])->name('responsable_famille.prieres.unfulfilled');
    Route::get('/responsable-famille/sondages', [\App\Http\Controllers\ResponsableFamille\Sondage\SondageController::class, 'index'])->name('responsable_famille.sondages.index');
    Route::get('/responsable-famille/sondages/{id}', [\App\Http\Controllers\ResponsableFamille\Sondage\SondageController::class, 'show'])->name('responsable_famille.sondages.show');
    Route::post('/responsable-famille/sondages/{id}/reponses', [\App\Http\Controllers\ResponsableFamille\Sondage\SondageController::class, 'storeResponse'])->name('responsable_famille.sondages.responses.store');
    Route::get('/responsable-famille/inscriptions', [\App\Http\Controllers\ResponsableFamille\InscriptionsController::class, 'index'])->name('responsable_famille.inscriptions');
    Route::get('/responsable-famille/family/edit', [\App\Http\Controllers\ResponsableFamille\FamilyController::class, 'edit'])->name('responsable_famille.family.edit');
    Route::post('/responsable-famille/family/update', [\App\Http\Controllers\ResponsableFamille\FamilyController::class, 'update'])->name('responsable_famille.family.update');
    Route::post('/responsable-famille/family/transfer-responsable', [\App\Http\Controllers\ResponsableFamille\FamilyController::class, 'transferResponsable'])->name('responsable_famille.family.transfer_responsable');
    Route::get('/responsable-famille/members/create', [\App\Http\Controllers\ResponsableFamille\MemberController::class, 'create'])->name('responsable_famille.members.create');
    Route::post('/responsable-famille/members/store', [\App\Http\Controllers\ResponsableFamille\MemberController::class, 'store'])->name('responsable_famille.members.store');
    Route::get('/responsable-famille/members/{id}', [\App\Http\Controllers\ResponsableFamille\MemberController::class, 'show'])->name('responsable_famille.members.show');
    Route::get('/responsable-famille/members/{id}/edit', [\App\Http\Controllers\ResponsableFamille\MemberController::class, 'edit'])->name('responsable_famille.members.edit');
    Route::put('/responsable-famille/members/{id}', [\App\Http\Controllers\ResponsableFamille\MemberController::class, 'update'])->name('responsable_famille.members.update');
    Route::delete('/responsable-famille/members/{id}', [\App\Http\Controllers\ResponsableFamille\MemberController::class, 'destroy'])->name('responsable_famille.members.destroy');
    // Flash Info (Responsable Famille → soumission admin)
    Route::get('/responsable-famille/flash-annonces', [\App\Http\Controllers\ResponsableFamille\FlashAnnonceController::class, 'index'])->name('responsable_famille.flash_annonces.index');
    Route::post('/responsable-famille/flash-annonces', [\App\Http\Controllers\ResponsableFamille\FlashAnnonceController::class, 'store'])->name('responsable_famille.flash_annonces.store');

    Route::get('/responsable-famille/liturgie', [\App\Http\Controllers\ResponsableFamille\LiturgieController::class, 'index'])->name('responsable_famille.liturgie.index');
    Route::get('/responsable-famille/liturgie/nouvelle', [\App\Http\Controllers\ResponsableFamille\LiturgieController::class, 'create'])->name('responsable_famille.liturgie.create');
    Route::get('/responsable-famille/liturgie/nouvelle/formulaire', [\App\Http\Controllers\ResponsableFamille\LiturgieController::class, 'createForm'])->name('responsable_famille.liturgie.form');
    Route::post('/responsable-famille/liturgie', [\App\Http\Controllers\ResponsableFamille\LiturgieController::class, 'store'])->name('responsable_famille.liturgie.store');
    Route::put('/responsable-famille/liturgie/{id}/ceremonie', [\App\Http\Controllers\ResponsableFamille\LiturgieController::class, 'updateCeremonie'])->name('responsable_famille.liturgie.ceremonie.update');
    Route::put('/responsable-famille/liturgie/{id}/programme', [\App\Http\Controllers\ResponsableFamille\LiturgieController::class, 'updateProgramme'])->name('responsable_famille.liturgie.programme.update');
    Route::get('/responsable-famille/liturgie/{id}/certificat', [\App\Http\Controllers\ResponsableFamille\LiturgieController::class, 'certificat'])->name('responsable_famille.liturgie.certificat');
    Route::get('/responsable-famille/liturgie/{id}/fiche', [\App\Http\Controllers\ResponsableFamille\LiturgieController::class, 'fiche'])->name('responsable_famille.liturgie.fiche');

    // Présences (ResponsableFamille)
    Route::get('/responsable-famille/presences', [\App\Http\Controllers\ResponsableFamille\PresencesController::class, 'index'])->name('responsable_famille.presences.index');

    // Annonces (ResponsableFamille)
    Route::get('/responsable-famille/annonces', [\App\Http\Controllers\ResponsableFamille\AnnonceController::class, 'index'])->name('responsable_famille.annonces.index');
    Route::get('/responsable-famille/annonces/create', [\App\Http\Controllers\ResponsableFamille\AnnonceController::class, 'create'])->name('responsable_famille.annonces.create');
    Route::post('/responsable-famille/annonces', [\App\Http\Controllers\ResponsableFamille\AnnonceController::class, 'store'])->name('responsable_famille.annonces.store');
    Route::get('/responsable-famille/annonces/{id}', [\App\Http\Controllers\ResponsableFamille\AnnonceController::class, 'show'])->name('responsable_famille.annonces.show');
    Route::get('/responsable-famille/annonces/{id}/fiche', [\App\Http\Controllers\ResponsableFamille\AnnonceController::class, 'fiche'])->name('responsable_famille.annonces.fiche');
    Route::get('/responsable-famille/annonces/{id}/edit', [\App\Http\Controllers\ResponsableFamille\AnnonceController::class, 'edit'])->name('responsable_famille.annonces.edit');
    Route::put('/responsable-famille/annonces/{id}', [\App\Http\Controllers\ResponsableFamille\AnnonceController::class, 'update'])->name('responsable_famille.annonces.update');
    Route::delete('/responsable-famille/annonces/{id}', [\App\Http\Controllers\ResponsableFamille\AnnonceController::class, 'destroy'])->name('responsable_famille.annonces.destroy');

    // Trésorerie (ResponsableFamille)
    Route::get('/responsable-famille/tresorerie', [\App\Http\Controllers\ResponsableFamille\TresorerieController::class, 'index'])
        ->name('responsable_famille.tresorerie.index');
    Route::post('/responsable-famille/tresorerie/paiements', [\App\Http\Controllers\ResponsableFamille\TresorerieController::class, 'storePaiement'])
        ->middleware('throttle:payments')
        ->name('responsable_famille.tresorerie.paiements.store');
    Route::post('/responsable-famille/tresorerie/paiements/initiate', [\App\Http\Controllers\ResponsableFamille\TresorerieController::class, 'initiatePaiement'])
        ->middleware('throttle:payments')
        ->name('responsable_famille.tresorerie.paiements.initiate');
    Route::post('/responsable-famille/tresorerie/fimeco-souscription', [\App\Http\Controllers\ResponsableFamille\TresorerieController::class, 'setFimecoSouscription'])
        ->middleware('throttle:payments')
        ->name('responsable_famille.tresorerie.fimeco-souscription');
    Route::post('/responsable-famille/tresorerie/dons', [\App\Http\Controllers\ResponsableFamille\TresorerieController::class, 'storeDon'])
        ->middleware('throttle:payments')
        ->name('responsable_famille.tresorerie.dons.store');
    Route::post('/responsable-famille/tresorerie/dons/initiate', [\App\Http\Controllers\ResponsableFamille\TresorerieController::class, 'initiateDonLibre'])
        ->middleware('throttle:payments')
        ->name('responsable_famille.tresorerie.dons.initiate');
    Route::get('/responsable-famille/tresorerie/dons/verify', [\App\Http\Controllers\ResponsableFamille\TresorerieController::class, 'verifyDonLibre'])
        ->name('responsable_famille.tresorerie.dons.verify');
    Route::get('/responsable-famille/tresorerie/paiement/{paiement}/verify', [\App\Http\Controllers\ResponsableFamille\TresorerieController::class, 'verifyPaiement'])
        ->name('responsable_famille.tresorerie.paiement.verify');

    // Transferts
    Route::get('/responsable-famille/transferts', [\App\Http\Controllers\ResponsableFamille\TransferController::class, 'index'])->name('responsable_famille.transferts.index');
    Route::post('/responsable-famille/transferts', [\App\Http\Controllers\ResponsableFamille\TransferController::class, 'store'])->name('responsable_famille.transferts.store');
    Route::post('/responsable-famille/transfer', [\App\Http\Controllers\ResponsableFamille\TransferController::class, 'transfer'])->name('responsable_famille.transfer');

    // Programmes Responsable Famille (LECTURE SEULE)
    Route::get('/responsable-famille/programmes', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'index'])->name('responsable_famille.programmes');
    Route::get('/responsable-famille/programmes/all', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'allProgrammes'])->name('responsable_famille.programmes.all');
    Route::get('/responsable-famille/programmes/history', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'historyProgrammes'])->name('responsable_famille.programmes.history');
    Route::get('/responsable-famille/api/events/by-month', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'getEventsByMonth'])->name('responsable_famille.api.events.by-month');
    Route::get('/responsable-famille/api/events/{id}', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'showEvent'])->name('responsable_famille.api.events.show');
    Route::get('/responsable-famille/api/gallery/media', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'getGalleryMedia'])->name('responsable_famille.api.gallery.index');
    Route::get('/responsable-famille/api/gallery/media/{id}', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'showMedia'])->name('responsable_famille.api.gallery.show');
    Route::get('/responsable-famille/api/events/{eventId}/media', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'getMediaByEvent'])->name('responsable_famille.api.events.media');
    Route::get('/responsable-famille/galerie/filter', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'getGalleryMediaFiltered'])->name('responsable_famille.galerie.filter');
    Route::get('/responsable-famille/programmes/history/filter', [\App\Http\Controllers\MembreFamille\ProgrammesController::class, 'getHistoryProgrammes'])->name('responsable_famille.programmes.history.filter');
});