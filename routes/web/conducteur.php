<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Conducteur
Route::middleware(['auth', 'role:conducteur'])->group(function () {
    Route::get('/conducteur/annuaire', [\App\Http\Controllers\Conducteur\AnnuaireController::class, 'index'])->name('conducteur.annuaire.index');
    Route::get('/conducteur/prieres', [\App\Http\Controllers\Conducteur\Prieres\PrieresController::class, 'index'])->name('conducteur.prieres.index');
    Route::get('/conducteur/dashboard', [\App\Http\Controllers\Conducteur\DashboardController::class, 'index'])->name('conducteur.dashboard');
    Route::get('/conducteur/presences', [\App\Http\Controllers\PresenceConducteurController::class, 'index'])->name('presences.index');
    Route::get('/conducteur/presences/programmes-activites', [\App\Http\Controllers\PresenceConducteurController::class, 'activitesProgramme'])
        ->name('presences.programmes_activites');
    Route::post('/conducteur/presences/assign-marqueur', [\App\Http\Controllers\PresenceConducteurController::class, 'assignPresenceMarker'])
        ->name('presences.assign_marqueur');
    Route::post('/conducteur/presences/corriger', [\App\Http\Controllers\Api\PresenceController::class, 'corrigerPresence'])
        ->name('presences.corriger');
    Route::post('/conducteur/presences/unassign-marqueur', [\App\Http\Controllers\PresenceConducteurController::class, 'unassignPresenceMarker'])
        ->name('presences.unassign_marqueur');
    Route::post('/conducteur/presences/programme/{event}', [\App\Http\Controllers\PresenceConducteurController::class, 'enregistrerProgramme'])
        ->whereNumber('event')
        ->name('presences.enregistrer_programme');
    Route::post('/conducteur/presences/{activite}', [\App\Http\Controllers\PresenceConducteurController::class, 'enregistrer'])
        ->whereNumber('activite')
        ->name('presences.enregistrer');
    Route::post('/conducteur/prieres', [\App\Http\Controllers\Conducteur\Prieres\PrieresController::class, 'store'])->name('conducteur.prieres.store');
    Route::patch('/conducteur/prieres/{priere}/commentaire', [\App\Http\Controllers\Conducteur\Prieres\PrieresController::class, 'updateTestimony'])->name('conducteur.prieres.testimony');
    Route::post('/conducteur/prieres/{priere}/mark-read', [\App\Http\Controllers\Conducteur\Prieres\PrieresController::class, 'markAsRead'])->name('conducteur.prieres.mark-read');
    Route::patch('/conducteur/prieres/{priere}/status', [\App\Http\Controllers\Conducteur\Prieres\PrieresController::class, 'updateStatus'])->name('conducteur.prieres.status');
    Route::patch('/conducteur/prieres/{priere}/exaucee', [\App\Http\Controllers\Conducteur\Prieres\PrieresController::class, 'markFulfilled'])->name('conducteur.prieres.fulfilled');
    Route::patch('/conducteur/prieres/{priere}/non-exaucee', [\App\Http\Controllers\Conducteur\Prieres\PrieresController::class, 'markUnfulfilled'])->name('conducteur.prieres.unfulfilled');
    Route::get('/conducteur/sondages', [\App\Http\Controllers\Conducteur\Sondage\SondageController::class, 'index'])->name('conducteur.sondages.index');
    Route::get('/conducteur/sondages/create', [\App\Http\Controllers\Conducteur\Sondage\SondageController::class, 'create'])->name('conducteur.sondages.create');
    Route::get('/conducteur/sondages/{id}/edit', [\App\Http\Controllers\Conducteur\Sondage\SondageController::class, 'edit'])->whereNumber('id')->name('conducteur.sondages.edit');
    Route::get('/conducteur/sondages/{id}/repondre', [\App\Http\Controllers\Conducteur\Sondage\SondageController::class, 'respond'])->whereNumber('id')->name('conducteur.sondages.respond');
    Route::post('/conducteur/sondages/{id}/reponses', [\App\Http\Controllers\Conducteur\Sondage\SondageController::class, 'storeResponse'])->whereNumber('id')->name('conducteur.sondages.responses.store');
    Route::get('/conducteur/sondages/{id}/export', [\App\Http\Controllers\Conducteur\Sondage\SondageController::class, 'export'])->whereNumber('id')->name('conducteur.sondages.export');
    Route::get('/conducteur/sondages/{id}', [\App\Http\Controllers\Conducteur\Sondage\SondageController::class, 'show'])->whereNumber('id')->name('conducteur.sondages.show');
    Route::post('/conducteur/sondages', [\App\Http\Controllers\Conducteur\Sondage\SondageController::class, 'store'])->name('conducteur.sondages.store');
    Route::post('/conducteur/sondages/{id}/publish', [\App\Http\Controllers\Conducteur\Sondage\SondageController::class, 'publish'])->whereNumber('id')->name('conducteur.sondages.publish');
    Route::put('/conducteur/sondages/{id}', [\App\Http\Controllers\Conducteur\Sondage\SondageController::class, 'update'])->whereNumber('id')->name('conducteur.sondages.update');
    Route::get('/conducteur/sondages/preview/{id?}', [\App\Http\Controllers\Conducteur\Sondage\SondageController::class, 'preview'])->name('conducteur.sondages.preview');
    Route::post('/conducteur/dashboard/inscriptions/{inscriptionId}/approve', [\App\Http\Controllers\Conducteur\DashboardController::class, 'approveInscription'])->name('conducteur.dashboard.inscriptions.approve');
    Route::post('/conducteur/dashboard/inscriptions/{inscriptionId}/reject', [\App\Http\Controllers\Conducteur\DashboardController::class, 'rejectInscription'])->name('conducteur.dashboard.inscriptions.reject');

    Route::get('/conducteur/inscriptions', [\App\Http\Controllers\Conducteur\InscriptionsController::class, 'index'])->name('conducteur.inscriptions');
    Route::post('/conducteur/inscriptions/{inscriptionId}/approve', [\App\Http\Controllers\Conducteur\InscriptionsController::class, 'approveInscription'])->name('conducteur.inscriptions.approve');
    Route::post('/conducteur/inscriptions/{inscriptionId}/reject', [\App\Http\Controllers\Conducteur\InscriptionsController::class, 'rejectInscription'])->name('conducteur.inscriptions.reject');
    Route::get('/conducteur/register', function () {
        return Inertia::render('Conducteur/RegisterConducteur');
    })->name('conducteur.register');
    Route::post('/conducteur/register', [\App\Http\Controllers\Conducteur\RegisterMemberController::class, 'store'])->name('conducteur.register.store');

    Route::get('/conducteur/members/create', [\App\Http\Controllers\Conducteur\RegisterMemberController::class, 'create'])->name('conducteur.members.create');
    Route::post('/conducteur/members', [\App\Http\Controllers\Conducteur\RegisterMemberController::class, 'store'])->name('conducteur.members.store');
    Route::post('/conducteur/quick-member', [\App\Http\Controllers\Conducteur\QuickMemberController::class, 'store'])->name('conducteur.quick_member.store');
    Route::get('/conducteur/membres/{user}/carte', [\App\Http\Controllers\Conducteur\CarteVirtuelleController::class, 'show'])->name('conducteur.membres.carte');
    Route::get('/conducteur/nouveaux', [\App\Http\Controllers\Conducteur\NouveauxController::class, 'index'])->name('conducteur.nouveaux.index');
    Route::post('/conducteur/nouveaux/assign-gestionnaire', [\App\Http\Controllers\Conducteur\NouveauxController::class, 'assignGestionnaire'])->name('conducteur.nouveaux.assign-gestionnaire');
    Route::post('/conducteur/nouveaux/unassign-gestionnaire', [\App\Http\Controllers\Conducteur\NouveauxController::class, 'unassignGestionnaire'])->name('conducteur.nouveaux.unassign-gestionnaire');
    Route::post('/conducteur/nouveaux/{membre}/integrer', [\App\Http\Controllers\Conducteur\NouveauxController::class, 'integrer'])->name('conducteur.nouveaux.integrer');
    Route::get('/conducteur/check-email', [\App\Http\Controllers\Conducteur\QuickMemberController::class, 'checkEmail'])->name('conducteur.check_email');

    Route::put('/conducteur/members/{memberId}', [\App\Http\Controllers\Conducteur\InscriptionsController::class, 'update'])->name('conducteur.members.update');
    Route::delete('/conducteur/members/{memberId}', [\App\Http\Controllers\Conducteur\InscriptionsController::class, 'destroy'])->name('conducteur.members.destroy');
    Route::put('/conducteur/members/{memberId}/validate', [\App\Http\Controllers\Conducteur\InscriptionsController::class, 'validateMember'])->name('conducteur.members.validate');
    Route::put('/conducteur/members/{memberId}/reject', [\App\Http\Controllers\Conducteur\InscriptionsController::class, 'rejectMember'])->name('conducteur.members.reject');
    Route::post('/conducteur/inscriptions', [\App\Http\Controllers\Conducteur\InscriptionsController::class, 'store'])->name('conducteur.inscriptions.store');
    Route::post('/conducteur/inscriptions/famille/store', [\App\Http\Controllers\Conducteur\InscriptionsController::class, 'storeFamily'])->name('conducteur.inscriptions.famille.store');
    Route::put('/conducteur/inscriptions/{inscriptionId}', [\App\Http\Controllers\Conducteur\InscriptionsController::class, 'updateInscription'])->name('conducteur.inscriptions.update');
    Route::delete('/conducteur/inscriptions/{memberId}', [\App\Http\Controllers\Conducteur\InscriptionsController::class, 'destroy'])->name('conducteur.inscriptions.destroy');

    // Module Tribu (Conducteur) - classe Israël uniquement
    Route::get('/conducteur/tribus', [\App\Http\Controllers\Conducteur\TribuController::class, 'index'])->name('conducteur.tribus.index');
    Route::get('/conducteur/tribus/creer', [\App\Http\Controllers\Conducteur\TribuController::class, 'create'])->name('conducteur.tribus.create');
    Route::post('/conducteur/tribus', [\App\Http\Controllers\Conducteur\TribuController::class, 'store'])->name('conducteur.tribus.store');
    Route::get('/conducteur/tribus/assigner', [\App\Http\Controllers\Conducteur\TribuController::class, 'affectation'])->name('conducteur.tribus.affectation');
    Route::post('/conducteur/tribus/membres/bulk', [\App\Http\Controllers\Conducteur\TribuController::class, 'bulkAssignerMembresGlobal'])->name('conducteur.tribus.membres.bulk-global');
    Route::get('/conducteur/tribus/finances', [\App\Http\Controllers\Conducteur\TribuController::class, 'financesOverview'])->name('conducteur.tribus.finances-overview');
    Route::get('/conducteur/tribus/presences', [\App\Http\Controllers\Conducteur\TribuController::class, 'presencesOverview'])->name('conducteur.tribus.presences-overview');
    Route::post('/conducteur/tribus/membres/relancer-tous', [\App\Http\Controllers\Conducteur\TribuController::class, 'relancerRetardataires'])->name('conducteur.tribus.membres.relancer-tous');
    Route::post('/conducteur/tribus/membres/{user}/relancer', [\App\Http\Controllers\Conducteur\TribuController::class, 'relancerMembre'])->name('conducteur.tribus.membres.relancer');
    Route::put('/conducteur/tribus/{tribu}', [\App\Http\Controllers\Conducteur\TribuController::class, 'update'])->name('conducteur.tribus.update');
    Route::delete('/conducteur/tribus/{tribu}', [\App\Http\Controllers\Conducteur\TribuController::class, 'destroy'])->name('conducteur.tribus.destroy');
    Route::post('/conducteur/tribus/{tribu}/membres', [\App\Http\Controllers\Conducteur\TribuController::class, 'assignMembre'])->name('conducteur.tribus.membres.assign');
    Route::delete('/conducteur/tribus/{tribu}/membres/{user}', [\App\Http\Controllers\Conducteur\TribuController::class, 'removeMembre'])->name('conducteur.tribus.membres.remove');
    Route::post('/conducteur/tribus/{tribu}/chef', [\App\Http\Controllers\Conducteur\TribuController::class, 'nommerChef'])->name('conducteur.tribus.chef.nommer');
    Route::delete('/conducteur/tribus/{tribu}/chef/{user}', [\App\Http\Controllers\Conducteur\TribuController::class, 'retirerChef'])->name('conducteur.tribus.chef.retirer');
    Route::get('/conducteur/tribus/{tribu}/finances', [\App\Http\Controllers\Conducteur\TribuController::class, 'finances'])->name('conducteur.tribus.finances');
    Route::get('/conducteur/tribus/{tribu}/assigner', [\App\Http\Controllers\Conducteur\TribuController::class, 'assigner'])->name('conducteur.tribus.assigner');
    Route::post('/conducteur/tribus/{tribu}/membres/bulk', [\App\Http\Controllers\Conducteur\TribuController::class, 'bulkAssignerMembres'])->name('conducteur.tribus.membres.bulk');
    Route::get('/conducteur/tribus/{tribu}/presences', [\App\Http\Controllers\Conducteur\TribuController::class, 'presences'])->name('conducteur.tribus.presences');

    Route::get('/users/{id}/sacrements', [\App\Http\Controllers\UserSacrementController::class, 'show'])->name('users.sacrements');

    // Module Actes Liturgiques (Conducteur)
    Route::get('/conducteur/liturgie', [\App\Http\Controllers\Conducteur\LiturgieController::class, 'index'])->name('conducteur.liturgie.index');
    Route::post('/conducteur/liturgie', [\App\Http\Controllers\Conducteur\LiturgieController::class, 'store'])->name('conducteur.liturgie.store');
    Route::post('/conducteur/liturgie/{id}/transition', [\App\Http\Controllers\Conducteur\LiturgieController::class, 'transition'])->name('conducteur.liturgie.transition');
    Route::post('/conducteur/liturgie/{id}/ceremonie/decision', [\App\Http\Controllers\Conducteur\LiturgieController::class, 'decisionCeremonie'])->name('conducteur.liturgie.ceremonie.decision');
    Route::put('/conducteur/liturgie/{id}/programme', [\App\Http\Controllers\Conducteur\LiturgieController::class, 'updateProgramme'])->name('conducteur.liturgie.programme.update');
    Route::post('/conducteur/liturgie/{id}/programme/cloture', [\App\Http\Controllers\Conducteur\LiturgieController::class, 'clotureProgramme'])->name('conducteur.liturgie.programme.cloture');
    Route::get('/conducteur/liturgie/{id}/certificat', [\App\Http\Controllers\Conducteur\LiturgieController::class, 'certificat'])->name('conducteur.liturgie.certificat');
    Route::get('/conducteur/liturgie/{id}/fiche-conducteur', [\App\Http\Controllers\Conducteur\LiturgieController::class, 'ficheConducteur'])->name('conducteur.liturgie.fiche_conducteur');
    Route::get('/conducteur/liturgie/{id}/fiche', [\App\Http\Controllers\Conducteur\LiturgieController::class, 'fiche'])->name('conducteur.liturgie.fiche');
    Route::get('/conducteur/liturgie/selection', function () {
        $user = Auth::user();
        $classIds = $user->getManagedClasses()->pluck('id')->toArray();
        $familyMembers = \App\Models\User::query()
            ->whereIn('classe_id', $classIds)
            ->select(['id', 'nom', 'prenom', 'classe_id'])
            ->orderBy('prenom')
            ->orderBy('nom')
            ->get();

        $campagneSacrement = app(\App\Services\CampagneSacrementService::class)->publicStatus();
        $peutInscrireSacrements = \App\Support\SacrementAccess::canRegister($user);

        return Inertia::render('Conducteur/Liturgie/Selection', [
            'familyMembers' => $familyMembers,
            'campagneSacrement' => $campagneSacrement,
            'peutInscrireSacrements' => $peutInscrireSacrements,
        ]);
    })->name('conducteur.liturgie.selection');
    Route::get('/conducteur/liturgie/nouvelle/formulaire', function (\Illuminate\Http\Request $request) {
        $type = $request->query('type_acte');
        $map = [
            'mariage' => 'MariageForm',
            'naissance' => 'NaissanceForm',
            'deces' => 'DecesForm',
        ];
        if (!isset($map[$type])) abort(404);

        $user = Auth::user();
        $classIds = $user->getManagedClasses()->pluck('id')->toArray();
        $columns = ['id', 'nom', 'prenom', 'classe_id', 'genre', 'date_naissance', 'lieu_naissance'];
        $familyMembers = \App\Models\User::query()
            ->whereIn('classe_id', $classIds)
            ->select($columns)
            ->orderBy('prenom')
            ->orderBy('nom')
            ->get()
            ->map(function ($member) {
                if (!empty($member->date_naissance)) {
                    $member->date_naissance = $member->date_naissance->format('Y-m-d');
                }
                return $member;
            });

        return Inertia::render('Conducteur/Liturgie/' . $map[$type], [
            'backHref' => '/conducteur/liturgie/selection',
            'submitUrl' => '/conducteur/liturgie',
            'familyMembers' => $familyMembers,
        ]);
    })->name('conducteur.liturgie.nouvelle.formulaire');

    // Annonces (Conducteur)
    Route::post('/conducteur/annonces', [\App\Http\Controllers\Conducteur\AnnonceController::class, 'store'])->name('conducteur.annonces.store');
    // Création d'annonce paroissiale (annonce liturgique / annonce générale)
    // depuis l'onglet fusionné « Annonces » de la page Liturgie du Conducteur.
    Route::post('/conducteur/liturgie/annonces', [\App\Http\Controllers\Conducteur\LiturgieController::class, 'storeAnnonceParoissiale'])->name('conducteur.liturgie.annonces.store');
    Route::post('/conducteur/flash-info', [\App\Http\Controllers\Conducteur\AnnonceController::class, 'storeFlashInfo'])->name('conducteur.flash_info.store');
    Route::get('/conducteur/annonces', [\App\Http\Controllers\Conducteur\AnnonceController::class, 'index'])->name('conducteur.annonces.index');
    Route::get('/conducteur/annonces/{id}', [\App\Http\Controllers\Conducteur\AnnonceController::class, 'show'])->name('conducteur.annonces.show');
    Route::post('/conducteur/annonces/{id}/valider', [\App\Http\Controllers\Conducteur\AnnonceController::class, 'valider'])->name('conducteur.annonces.valider');
    Route::post('/conducteur/annonces/{id}/transmettre', [\App\Http\Controllers\Conducteur\AnnonceController::class, 'transmettreAuPasteur'])->name('conducteur.annonces.transmettre');
    Route::post('/conducteur/annonces/{id}/rejeter', [\App\Http\Controllers\Conducteur\AnnonceController::class, 'rejeter'])->name('conducteur.annonces.rejeter');

    // Transferts (Conducteur)
    Route::get('/conducteur/transferts', [\App\Http\Controllers\Conducteur\TransferWorkflowController::class, 'index'])->name('conducteur.transferts.index');
    Route::post('/conducteur/transferts', [\App\Http\Controllers\Conducteur\TransferWorkflowController::class, 'store'])->name('conducteur.transferts.store');
    Route::post('/conducteur/transferts/{id}/approve-source', [\App\Http\Controllers\Conducteur\TransferWorkflowController::class, 'approveAsSource'])->name('conducteur.transferts.approve_source');
    Route::post('/conducteur/transferts/{id}/approve-accueil', [\App\Http\Controllers\Conducteur\TransferWorkflowController::class, 'approveAsAccueil'])->name('conducteur.transferts.approve_accueil');
    Route::post('/conducteur/transferts/{id}/refuse', [\App\Http\Controllers\Conducteur\TransferWorkflowController::class, 'refuse'])->name('conducteur.transferts.refuse');
    Route::post('/conducteur/annonces/{id}/publier', [\App\Http\Controllers\Conducteur\AnnonceController::class, 'publier'])->name('conducteur.annonces.publier');
    Route::post('/conducteur/annonces/{id}/archiver', [\App\Http\Controllers\Conducteur\AnnonceController::class, 'archiver'])->name('conducteur.annonces.archiver');
    Route::get('/conducteur/annonces/{id}/fiche', [\App\Http\Controllers\Conducteur\AnnonceController::class, 'fiche'])->name('conducteur.annonces.fiche');

    // Trésorerie (Conducteur)
    Route::get('/conducteur/tresorerie', [\App\Http\Controllers\Conducteur\TresorerieController::class, 'index'])
        ->name('conducteur.tresorerie.index');
    Route::get('/conducteur/tresorerie/export', [\App\Http\Controllers\Conducteur\TresorerieController::class, 'export'])
        ->name('conducteur.tresorerie.export');
    Route::post('/conducteur/tresorerie/cotisations', [\App\Http\Controllers\Conducteur\TresorerieController::class, 'storeCotisation'])
        ->middleware('throttle:payments')
        ->name('conducteur.tresorerie.cotisations.store');
    Route::get('/conducteur/tresorerie/cotisations/{cotisation}', [\App\Http\Controllers\Conducteur\TresorerieController::class, 'showCotisation'])
        ->name('conducteur.tresorerie.cotisations.show');
    Route::put('/conducteur/tresorerie/cotisations/{cotisation}', [\App\Http\Controllers\Conducteur\TresorerieController::class, 'updateCotisation'])
        ->name('conducteur.tresorerie.cotisations.update');
    Route::delete('/conducteur/tresorerie/cotisations/{cotisation}', [\App\Http\Controllers\Conducteur\TresorerieController::class, 'destroyCotisation'])
        ->name('conducteur.tresorerie.cotisations.destroy');
    Route::post('/conducteur/tresorerie/collectes', [\App\Http\Controllers\Conducteur\TresorerieController::class, 'storeCollecte'])
        ->middleware('throttle:payments')
        ->name('conducteur.tresorerie.collectes.store');
    Route::post('/conducteur/tresorerie/paiements', [\App\Http\Controllers\Conducteur\TresorerieController::class, 'storePaiement'])
        ->middleware('throttle:payments')
        ->name('conducteur.tresorerie.paiements.store');
    Route::post('/conducteur/tresorerie/dons', [\App\Http\Controllers\Conducteur\TresorerieController::class, 'storeDon'])
        ->middleware('throttle:payments')
        ->name('conducteur.tresorerie.dons.store');
    Route::post('/conducteur/tresorerie/rappels', [\App\Http\Controllers\Conducteur\TresorerieController::class, 'storeRappelTresorier'])
        ->middleware('throttle:payments')
        ->name('conducteur.tresorerie.rappels.store');
    Route::post('/conducteur/tresorerie/assign-tresorier', [\App\Http\Controllers\Conducteur\TresorerieController::class, 'assignTresorier'])
        ->middleware('throttle:payments')
        ->name('conducteur.tresorerie.assign-tresorier');
    Route::post('/conducteur/tresorerie/unassign-tresorier', [\App\Http\Controllers\Conducteur\TresorerieController::class, 'unassignTresorier'])
        ->middleware('throttle:payments')
        ->name('conducteur.tresorerie.unassign-tresorier');
    Route::post('/conducteur/tresorerie/fimeco-souscription', [\App\Http\Controllers\Conducteur\TresorerieController::class, 'setFimecoSouscription'])
        ->middleware('throttle:payments')
        ->name('conducteur.tresorerie.fimeco-souscription');

    // Programmes Conducteur
    Route::get('/conducteur/programmes', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'index'])->name('conducteur.programmes');
    Route::get('/conducteur/programmes/all', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'allProgrammes'])->name('conducteur.programmes.all');
    Route::post('/conducteur/programmes/event', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'storeEvent'])->name('conducteur.programmes.event');
    Route::post('/conducteur/programmes/events-multiple', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'storeMultipleEvents'])->name('conducteur.programmes.events-multiple');
    Route::put('/conducteur/programmes/event/{id}', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'updateEvent'])->name('conducteur.programmes.event.update');
    Route::patch('/conducteur/programmes/event/{id}/statut', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'updateStatutRealisation'])->name('conducteur.programmes.event.statut');
    Route::get('/conducteur/programmes/event/{id}/qr', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'qrCode'])->name('conducteur.programmes.event.qr');
    Route::get('/conducteur/programmes/{event}/presences', [\App\Http\Controllers\Api\PresenceController::class, 'programmeSummary'])
        ->whereNumber('event')
        ->name('conducteur.programmes.presences');
    Route::get('/conducteur/programmes/event/{id}/qr/fiche-pdf', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'qrSheetPdf'])->name('conducteur.programmes.event.qr.sheet-pdf');
    Route::get('/conducteur/programmes/event/{id}/qr/preview', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'qrPreview'])->name('conducteur.programmes.event.qr.preview');
    Route::get('/conducteur/programmes/event/{id}/qr/data', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'qrData'])->name('conducteur.programmes.event.qr.data');
    Route::delete('/conducteur/programmes/event/{id}', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'destroy'])->name('conducteur.programmes.event.destroy');
    Route::post('/conducteur/programmes/import-events', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'importEvents'])->name('conducteur.programmes.import');
    Route::get('/conducteur/programmes/import-template', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'downloadImportTemplate'])->name('conducteur.programmes.import-template');
    Route::post('/conducteur/programmes/import-excel', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'importExcelFile'])->name('conducteur.programmes.import-excel');
    Route::get('/conducteur/programmes/events-by-month', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'getEventsByMonth'])->name('conducteur.programmes.events.by-month');
    Route::get('/conducteur/programmes/history', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'historyProgrammes'])->name('conducteur.programmes.history');
    Route::get('/conducteur/programmes/history/filter', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'getHistoryProgrammes'])->name('conducteur.programmes.history.filter');
    // Galerie Conducteur
    Route::post('/conducteur/galerie/add', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'addMedia'])->name('conducteur.galerie.add');
    Route::get('/conducteur/galerie', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'getGalleryMedia'])->name('conducteur.galerie');
    Route::delete('/conducteur/galerie/{id}', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'deleteMedia'])->name('conducteur.galerie.delete');
    Route::get('/conducteur/galerie/edit/{id}', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'editMedia'])->name('galerie.edit');
    Route::put('/conducteur/galerie/update/{id}', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'updateMedia'])->name('galerie.update');
    Route::put('/conducteur/galerie/set-featured/{id}', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'setFeaturedMedia']);
    Route::get('/conducteur/galerie/filter', [\App\Http\Controllers\Conducteur\ProgrammesClasseController::class, 'getGalleryMediaFiltered'])->name('conducteur.galerie.filter');
});