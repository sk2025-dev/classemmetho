<?php

use Illuminate\Support\Facades\Route;

// Pasteur
Route::middleware(['auth', 'role:pasteur'])->group(function () {
    // Transferts
    Route::get('/pasteur/transferts', [\App\Http\Controllers\Pasteur\TransferController::class, 'index'])->name('pasteur.transferts.index');
    Route::post('/pasteur/transferts', [\App\Http\Controllers\Pasteur\TransferController::class, 'store'])->name('pasteur.transferts.store');
    Route::post('/pasteur/transferts/{id}/approve', [\App\Http\Controllers\Pasteur\TransferController::class, 'approve'])->name('pasteur.transferts.approve');
    Route::post('/pasteur/transferts/{id}/refuse', [\App\Http\Controllers\Pasteur\TransferController::class, 'refuse'])->name('pasteur.transferts.refuse');

    Route::get('/pasteur/annuaire', [\App\Http\Controllers\Pasteur\AnnuaireController::class, 'index'])->name('pasteur.annuaire.index');
    Route::get('/pasteur/dashboard', [\App\Http\Controllers\Pasteur\DashboardController::class, 'index'])->name('pasteur.dashboard');
    Route::get('/pasteur/prieres', [\App\Http\Controllers\Pasteur\Prieres\PrieresController::class, 'index'])->name('pasteur.prieres.index');
    Route::patch('/pasteur/prieres/{priere}/status', [\App\Http\Controllers\Pasteur\Prieres\PrieresController::class, 'updateStatus'])->name('pasteur.prieres.status');
    Route::patch('/pasteur/prieres/{priere}/commentaire', [\App\Http\Controllers\Pasteur\Prieres\PrieresController::class, 'addComment'])->name('pasteur.prieres.comment');
    Route::patch('/pasteur/prieres/{priere}/reaction', [\App\Http\Controllers\Pasteur\Prieres\PrieresController::class, 'toggleReaction'])->name('pasteur.prieres.reaction');
    Route::get('/pasteur/sondages', [\App\Http\Controllers\Pasteur\Sondage\SondageController::class, 'index'])->name('pasteur.sondages.index');
    Route::get('/pasteur/sondages/{id}/export', [\App\Http\Controllers\Pasteur\Sondage\SondageController::class, 'export'])->whereNumber('id')->name('pasteur.sondages.export');
    Route::get('/pasteur/sondages/{id}', [\App\Http\Controllers\Pasteur\Sondage\SondageController::class, 'show'])->whereNumber('id')->name('pasteur.sondages.show');
    Route::get('/pasteur/inscriptions', [\App\Http\Controllers\Pasteur\InscriptionsController::class, 'index'])->name('pasteur.inscriptions');

    Route::get('/pasteur/family/edit', [\App\Http\Controllers\Pasteur\FamilyController::class, 'edit'])->name('pasteur.family.edit');
    Route::post('/pasteur/family/update', [\App\Http\Controllers\Pasteur\FamilyController::class, 'update'])->name('pasteur.family.update');
    Route::get('/pasteur/members/create', [\App\Http\Controllers\Pasteur\MemberController::class, 'create'])->name('pasteur.members.create');
    Route::post('/pasteur/members/store', [\App\Http\Controllers\Pasteur\MemberController::class, 'store'])->name('pasteur.members.store');
    Route::get('/pasteur/members/{id}', [\App\Http\Controllers\Pasteur\MemberController::class, 'show'])->name('pasteur.members.show');
    Route::get('/pasteur/members/{id}/edit', [\App\Http\Controllers\Pasteur\MemberController::class, 'edit'])->name('pasteur.members.edit');
    Route::put('/pasteur/members/{id}', [\App\Http\Controllers\Pasteur\MemberController::class, 'update'])->name('pasteur.members.update');
    Route::get('/pasteur/liturgie', [\App\Http\Controllers\Pasteur\LiturgieController::class, 'index'])->name('pasteur.liturgie.index');
    Route::get('/pasteur/liturgie/nouvelle', [\App\Http\Controllers\Pasteur\LiturgieController::class, 'create'])->name('pasteur.liturgie.create');
    Route::get('/pasteur/liturgie/nouvelle/formulaire', [\App\Http\Controllers\Pasteur\LiturgieController::class, 'createForm'])->name('pasteur.liturgie.create_form');
    Route::post('/pasteur/liturgie', [\App\Http\Controllers\Pasteur\LiturgieController::class, 'store'])->name('pasteur.liturgie.store');
    Route::post('/pasteur/liturgie/{id}/transition', [\App\Http\Controllers\Pasteur\LiturgieController::class, 'transition'])->name('pasteur.liturgie.transition');
    Route::post('/pasteur/liturgie/{id}/ceremonie/decision', [\App\Http\Controllers\Pasteur\LiturgieController::class, 'decisionCeremonie'])->name('pasteur.liturgie.ceremonie.decision');
    Route::get('/pasteur/liturgie/{id}/certificat', [\App\Http\Controllers\Pasteur\LiturgieController::class, 'certificat'])->name('pasteur.liturgie.certificat');
    Route::get('/pasteur/liturgie/{id}/fiche-conducteur', [\App\Http\Controllers\Pasteur\LiturgieController::class, 'ficheConducteur'])->name('pasteur.liturgie.fiche_conducteur');
    Route::get('/pasteur/liturgie/{id}/fiche', [\App\Http\Controllers\Pasteur\LiturgieController::class, 'fiche'])->name('pasteur.liturgie.fiche');
    Route::get('/pasteur/liturgie/{id}/fiche-priere', [\App\Http\Controllers\Pasteur\LiturgieController::class, 'fichePriere'])->name('pasteur.liturgie.fiche_priere');
    Route::post('/pasteur/liturgie/fiche/envoyer', [\App\Http\Controllers\Pasteur\LiturgieController::class, 'envoyerFiche'])->name('pasteur.liturgie.fiche.envoyer');
    Route::get('/pasteur/liturgie/bapteme/liste-pdf', [\App\Http\Controllers\Pasteur\LiturgieController::class, 'ficheBaptemeList'])->name('pasteur.liturgie.bapteme.liste_pdf');
    Route::post('/pasteur/liturgie/bapteme/fiche/envoyer', [\App\Http\Controllers\Pasteur\LiturgieController::class, 'envoyerFicheBapteme'])->name('pasteur.liturgie.bapteme.fiche.envoyer');

    // Annonces (Pasteur)
    Route::post('/pasteur/annonces', [\App\Http\Controllers\Pasteur\AnnonceController::class, 'store'])->name('pasteur.annonces.store');
    Route::get('/pasteur/annonces', [\App\Http\Controllers\Pasteur\AnnonceController::class, 'index'])->name('pasteur.annonces.index');
    Route::get('/pasteur/annonces/{id}', [\App\Http\Controllers\Pasteur\AnnonceController::class, 'show'])->name('pasteur.annonces.show');
    Route::get('/pasteur/annonces/{id}/fiche', [\App\Http\Controllers\Pasteur\AnnonceController::class, 'fiche'])->name('pasteur.annonces.fiche');
    Route::post('/pasteur/annonces/{id}/valider', [\App\Http\Controllers\Pasteur\AnnonceController::class, 'valider'])->name('pasteur.annonces.valider');
    Route::post('/pasteur/annonces/{id}/rejeter', [\App\Http\Controllers\Pasteur\AnnonceController::class, 'rejeter'])->name('pasteur.annonces.rejeter');
    Route::post('/pasteur/annonces/{id}/publier', [\App\Http\Controllers\Pasteur\AnnonceController::class, 'publier'])->name('pasteur.annonces.publier');
    Route::post('/pasteur/annonces/{id}/reprogrammer', [\App\Http\Controllers\Pasteur\AnnonceController::class, 'reprogrammer'])->name('pasteur.annonces.reprogrammer');
    Route::post('/pasteur/annonces/{id}/archiver', [\App\Http\Controllers\Pasteur\AnnonceController::class, 'archiver'])->name('pasteur.annonces.archiver');

    // Trésorerie (Pasteur)
    Route::get('/pasteur/tresorerie', [\App\Http\Controllers\Pasteur\TresorerieController::class, 'index'])
        ->name('pasteur.tresorerie.index');
    Route::post('/pasteur/tresorerie/encouragement', [\App\Http\Controllers\Pasteur\TresorerieController::class, 'storeEncouragement'])
        ->name('pasteur.tresorerie.encouragement');

    // Programmes Pasteur
    Route::get('/pasteur/programmes', [\App\Http\Controllers\Pasteur\ProgrammesPasteurController::class, 'index'])->name('pasteur.programmes');
    Route::get('/pasteur/programmes/classe/{id}', [\App\Http\Controllers\Pasteur\ProgrammesPasteurController::class, 'getClassProgrammes'])->name('pasteur.programmes.classe');

    // Présences (Pasteur)
    Route::get('/pasteur/presences', [\App\Http\Controllers\Pasteur\PresencesController::class, 'index'])->name('pasteur.presences.index');
    Route::get('/pasteur/presences/export', [\App\Http\Controllers\Pasteur\PresencesController::class, 'export'])->name('pasteur.presences.export');
});