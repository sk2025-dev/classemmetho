<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Models\ActeLiturgique;
use App\Models\ActeLiturgiqueHistorique;
use App\Models\User;
use App\Models\Classe;
use App\Models\Family;

class ParoisseLiturgieSeeder extends Seeder
{
    public function run(): void
    {
        $types = ['mariage', 'naissance', 'deces', 'annonce', 'annonce_liturgique', 'priere', 'grace', 'felicitations', 'generale', 'bapteme', 'premiere_communion', 'bapteme_premiere_communion'];
        // ARCHIVEE en fin de liste : sans lui, aucune annonce « Archivée » n'existe
        // en seed et le groupe de filtre « Archivée » de l'onglet Annonces reste vide.
        $statuts = ['SOUMISE', 'EN_ATTENTE_CONDUCTEUR', 'TRANSMISE_AU_PASTEUR', 'VALIDEE', 'CELEBRE', 'TERMINE', 'PUBLIEE', 'REFUSEE_PAR_CONDUCTEUR', 'REFUSEE_PAR_PASTEUR', 'ANNULEE', 'ARCHIVEE'];

        $users = User::pluck('id')->toArray();
        $classes = Classe::pluck('id')->toArray();
        $families = Family::pluck('id')->toArray();

        if (empty($users) || empty($classes) || empty($families)) {
            $this->command->warn('Données de référence manquantes pour ParoisseLiturgieSeeder.');
            return;
        }

        $adminId = User::where('email', 'admin@paroisse.ci')->first()?->id;
        $pasteurId = User::where('email', 'pasteur@paroisse.ci')->first()?->id;
        $conducteurId = User::where('email', 'conducteur1@paroisse.ci')->first()?->id;

        // Un membre du bureau des conducteurs pour les événements intermédiaires :
        // l'étape « Bureau » de la stepline unifiée s'appuie sur l'événement
        // TRANSMISE_AU_BUREAU_CONDUCTEUR → TRANSMISE_AU_PASTEUR.
        $bureauConducteurId = User::where('role', 'bureau_conducteur')->value('id') ?? $conducteurId;

        // Auteurs possibles pour les annonces, avec leur famille et leur classe réelles :
        // l'auteur, la famille et la classe d'une annonce doivent rester cohérents
        // (sinon l'admin voit une famille qui n'est pas celle de l'auteur).
        $membresAvecFamille = User::whereIn('role', ['responsable_famille', 'membre_famille'])
            ->whereNotNull('family_id')
            ->whereNotNull('classe_id')
            ->get(['id', 'role', 'family_id', 'classe_id']);
        $conducteursDeClasse = User::where('role', 'conducteur')
            ->whereNotNull('classe_id')
            ->get(['id', 'role', 'family_id', 'classe_id']);

        // Titres et contenus variés pour les annonces
        $annonceTitles = [
            'Information paroissiale importante',
            'Rappel : Réunion mensuelle des conducteurs',
            'Célébration de la fête patronale',
            'Collecte pour les plus démunis',
            'Horaires des messes de la semaine',
            'Inscriptions catéchisme ouvertes',
            'Veillée de prière vendredi soir',
            'Formation des nouveaux servants d\'autel',
            'Bénédiction des couples',
            'Journée de recollection spirituelle',
        ];

        $annonceContenus = [
            'Chers paroissiens, nous vous informons que...',
            'La paroisse organise...',
            'Dans le cadre de notre vie communautaire...',
            'Nous vous rappelons l\'importance de...',
            'Veuillez prendre note des changements suivants...',
        ];

        $priereTitles = [
            'Action de grâce pour une guérison',
            'Prière pour un examen réussi',
            'Demande de prière pour un malade',
            'Action de grâce pour un nouveau né',
            'Prière pour la paix dans les foyers',
            'Intercession pour les vocations',
            'Prière pour les défunts de la paroisse',
            'Remerciement pour une grâce reçue',
            'Prière pour les couples en difficulté',
            'Intentions pour la rentrée scolaire',
        ];

        $priereContenus = [
            'Nous rendons grâce à Dieu pour...',
            'Seigneur, nous te prions pour...',
            'Accorde-nous la grâce de...',
            'Nous te confions nos intentions...',
            'Que ta volonté soit faite...',
        ];

        // Compteur de mariages : sert à semer des états de cérémonie variés
        // (voir la branche « mariage » plus bas).
        $mariageIndex = 0;

        // Crée une ligne d'historique avec une date de création ÉTALÉE.
        // `created_at` n'est pas fillable sur ActeLiturgiqueHistorique :
        // on désactive les timestamps et on assigne la date directement,
        // sinon toutes les étapes de la stepline porteraient la même heure
        // (now()) et l'affichage « qui + date » resterait peu lisible.
        $creerHistorique = function (ActeLiturgique $acte, ?string $precedent, string $nouveau, ?int $acteurId, string $commentaire, $date) {
            $h = ActeLiturgiqueHistorique::firstWhere(['acte_id' => $acte->id, 'statut_nouveau' => $nouveau]);
            if (! $h) {
                $h = new ActeLiturgiqueHistorique();
                $h->acte_id = $acte->id;
                $h->statut_precedent = $precedent;
                $h->statut_nouveau = $nouveau;
            }
            $h->acteur_id = $acteurId;
            $h->commentaire = $commentaire;
            $h->timestamps = false;
            $h->created_at = $date;
            $h->updated_at = $date;
            $h->save();
        };

        for ($i = 0; $i < 55; $i++) {
            $type = $types[$i % count($types)];
            $statut = $statuts[$i % count($statuts)];

            // Ne pas créer d'actes pour admin (certaines annonces)
            if ($type === 'annonce' && $i % 5 === 0) {
                continue; // Skip certaines annonces pour admin
            }

            $isAnnonceType = in_array($type, ['annonce', 'annonce_liturgique', 'priere', 'grace', 'felicitations', 'generale']);
            $isAnnonceParoissiale = in_array($type, ['annonce', 'annonce_liturgique']);
            $isPriereFamiliale = in_array($type, ['priere', 'grace', 'felicitations', 'generale']);

            // Valeurs par défaut (actes non-annonces : logique inchangée)
            $familyId = $families[array_rand($families)];
            $creatorId = $users[array_rand($users)];
            $membreId = $users[array_rand($users)];
            $classeId = $classes[array_rand($classes)];

            // Date souhaitée spécifique à une cérémonie de mariage (null ailleurs)
            $ceremonieDateSouhaitee = null;

            if ($isAnnonceParoissiale) {
                // Flash info : jamais de family_id (cf. contrôleurs Conducteur/MembreFamille)
                $familyId = null;

                if (in_array($statut, ['PUBLIEE', 'ARCHIVEE']) || ($conducteursDeClasse->isEmpty() && $membresAvecFamille->isEmpty())) {
                    // Publiée directement par l'administration : pas de classe ni de membre
                    $creatorId = $adminId ?? $creatorId;
                    $membreId = null;
                    $classeId = null;
                } else {
                    // Soumise (puis validée/refusée par l'admin) par un conducteur ou un membre, en alternance
                    $auteur = ($i % 2 === 0 && $conducteursDeClasse->isNotEmpty()) || $membresAvecFamille->isEmpty()
                        ? $conducteursDeClasse->random()
                        : $membresAvecFamille->random();
                    $creatorId = $auteur->id;
                    $classeId = $auteur->classe_id;
                    // Un membre se désigne lui-même ; un conducteur ne cible pas de membre
                    $membreId = $auteur->role === 'conducteur' ? null : $auteur->id;
                }
            } elseif ($isPriereFamiliale && $membresAvecFamille->isNotEmpty()) {
                // Annonce familiale : famille, classe et membre = ceux de l'auteur
                $auteur = $membresAvecFamille->random();
                $creatorId = $auteur->id;
                $familyId = $auteur->family_id;
                $classeId = $auteur->classe_id;
                $membreId = $auteur->id;
            }

            // Générer titre et contenu appropriés
            if ($isAnnonceParoissiale) {
                $title = $annonceTitles[array_rand($annonceTitles)];
                $content = $annonceContenus[array_rand($annonceContenus)];
                $details = ['titre' => $title, 'contenu' => $content];
                $reference = 'ADM-' . strtoupper(uniqid());
                $targetRole = ['all', 'conducteur', 'responsable_famille', 'pasteur'][array_rand(['all', 'conducteur', 'responsable_famille', 'pasteur'])];
            } elseif ($isPriereFamiliale) {
                $title = $priereTitles[array_rand($priereTitles)];
                $content = $priereContenus[array_rand($priereContenus)];
                $details = ['titre' => $title, 'contenu' => $content, 'motif' => ['guerison', 'deuil', 'mariage', 'autres_bienfaits'][array_rand(['guerison', 'deuil', 'mariage', 'autres_bienfaits'])]];
                $reference = 'PRI-' . strtoupper(uniqid());
                $targetRole = null;
            } else {
                $details = ['titre' => 'Acte ' . $type, 'contenu' => 'Contenu de l\'acte ' . $type . ' - ' . $i];
                $reference = 'ACT-' . strtoupper(uniqid());
                $targetRole = null;

                // ── Cérémonies de mariage ──────────────────────────────────────
                // Sans details.ceremonie_statut, les onglets « Dates choisies »
                // et « Calendrier » du Conducteur restent permanement vides avec
                // les données de seed. On sème donc des états réalistes et des
                // conjoints recherchables (filtre conjoint/membre du calendrier).
                if ($type === 'mariage') {
                    $details['conjoint_prenom'] = ['Adjoua', 'Aya', 'Marie', 'Rébecca', 'Christelle'][$mariageIndex % 5];
                    $details['conjoint_nom'] = ['Kouassi', 'Yao', 'Konan', 'Traoré', 'Bamba'][$mariageIndex % 5];
                    $details['epoux_prenom'] = ['Koffi', 'Armand', 'Serge', 'Ismaël', 'Didier'][$mariageIndex % 5];
                    $details['epoux_nom'] = ['N\'Guessan', 'Kouadio', 'Assamoi', 'Coulibaly', 'Diomandé'][$mariageIndex % 5];

                    switch ($mariageIndex % 5) {
                        case 0:
                            // En attente de décision du conducteur (« Dates choisies »)
                            $details['ceremonie_statut'] = 'CEREMONIE_SOUMISE_AU_CONDUCTEUR';
                            $details['ceremonie_soumise_at'] = now()->subDays(rand(1, 5))->toISOString();
                            $ceremonieDateSouhaitee = now()->addDays(rand(10, 60));
                            break;
                        case 1:
                            // Transmise au pasteur, décision en attente
                            $details['ceremonie_statut'] = 'CEREMONIE_TRANSMISE_AU_PASTEUR';
                            $details['ceremonie_soumise_at'] = now()->subDays(rand(6, 12))->toISOString();
                            $details['ceremonie_transmise_pasteur_at'] = now()->subDays(rand(1, 5))->toISOString();
                            $ceremonieDateSouhaitee = now()->addDays(rand(15, 45));
                            break;
                        case 2:
                            // Cérémonie validée, date dans le MOIS EN COURS
                            // (visible immédiatement dans le calendrier).
                            $details['ceremonie_statut'] = 'CEREMONIE_VALIDEE_PAR_PASTEUR';
                            $details['ceremonie_soumise_at'] = now()->subDays(rand(20, 40))->toISOString();
                            $details['ceremonie_transmise_pasteur_at'] = now()->subDays(rand(10, 19))->toISOString();
                            $details['ceremonie_validee_pasteur_at'] = now()->subDays(rand(1, 9))->toISOString();
                            $ceremonieDateSouhaitee = now()->addDays(rand(1, 25));
                            break;
                        case 3:
                            // Cérémonie validée, date le mois prochain
                            // (démonstration du filtre « mois » du calendrier).
                            $details['ceremonie_statut'] = 'CEREMONIE_VALIDEE_PAR_PASTEUR';
                            $details['ceremonie_soumise_at'] = now()->subDays(rand(30, 50))->toISOString();
                            $details['ceremonie_transmise_pasteur_at'] = now()->subDays(rand(15, 29))->toISOString();
                            $details['ceremonie_validee_pasteur_at'] = now()->subDays(rand(5, 14))->toISOString();
                            $ceremonieDateSouhaitee = now()->addMonth(rand(1, 1))->startOfMonth()->addDays(rand(3, 20));
                            break;
                        case 4:
                            // Cérémonie refusée par le pasteur (historique)
                            $details['ceremonie_statut'] = 'CEREMONIE_REFUSEE_PAR_PASTEUR';
                            $details['ceremonie_soumise_at'] = now()->subDays(rand(10, 20))->toISOString();
                            $details['ceremonie_transmise_pasteur_at'] = now()->subDays(rand(5, 9))->toISOString();
                            $details['ceremonie_decision_pasteur_at'] = now()->subDays(rand(1, 4))->toISOString();
                            $ceremonieDateSouhaitee = now()->addDays(rand(20, 50));
                            break;
                    }
                    $mariageIndex++;
                }
            }

            $dateSouhaitee = $ceremonieDateSouhaitee ?? now()->subDays(rand(1, 180));

            $acte = ActeLiturgique::firstOrCreate(
                ['reference' => $reference],
                [
                    'type_acte' => $type,
                    'statut' => $statut,
                    'membre_id' => $membreId,
                    'classe_id' => $classeId,
                    'family_id' => $familyId,
                    'created_by' => $creatorId,
                    'details' => $details,
                    'date_souhaitee' => $dateSouhaitee,
                    'est_annonce' => $isAnnonceType,
                    // Champs spécifiques aux annonces : toute annonce publiée l'est par l'admin
                    'publiee_par' => $isAnnonceType && in_array($statut, ['PUBLIEE', 'ARCHIVEE']) ? ($adminId ?? $creatorId) : null,
                    'date_publication' => in_array($statut, ['PUBLIEE', 'ARCHIVEE']) ? $dateSouhaitee : null,
                    'date_expiration' => $isAnnonceParoissiale && rand(0, 1) ? now()->addDays(rand(7, 60)) : null,
                    'target_role' => $targetRole,
                ]
            );

            // Chaîne d'historique COMPLÈTE pour que la stepline unifiée
            // (buildStepline) affiche chaque étape franchie avec son exécuteur
            // et sa date : les événements sont appariés par paires
            // (statut_precedent → statut_nouveau), donc un maillon manquant
            // laisse l'étape correspondante sans nom ni date.
            $statutsAvecHistorique = [
                'EN_ATTENTE_CONDUCTEUR', 'TRANSMISE_AU_PASTEUR', 'VALIDEE', 'CELEBRE',
                'TERMINE', 'PUBLIEE', 'ARCHIVEE', 'ANNULEE',
                'REFUSEE_PAR_CONDUCTEUR', 'REFUSEE_PAR_PASTEUR', 'REFUSEE_PAR_ADMIN',
            ];
            if (in_array($statut, $statutsAvecHistorique)) {
                $conducteurActeur = $conducteurId ?? $users[array_rand($users)];
                $pasteurActeur = $pasteurId ?? $users[array_rand($users)];

                // Dates étalées : chaque événement est posé quelques jours
                // après le précédent pour un historique lisible.
                $base = $acte->created_at?->copy() ?? now()->subDays(rand(30, 90));
                $suivant = fn ($date) => $date->copy()->addDays(rand(2, 6))->addHours(rand(0, 9));

                // Étape « Conducteur » : prise en charge depuis SOUMISE.
                $d1 = $suivant($base);
                $creerHistorique($acte, 'SOUMISE', 'EN_ATTENTE_CONDUCTEUR', $conducteurActeur, 'Prise en charge par le conducteur', $d1);

                $evenements = [];
                $dernierDate = $d1;

                if ($statut !== 'EN_ATTENTE_CONDUCTEUR') {
                    // Sans l'événement EN_ATTENTE_CONDUCTEUR → TRANSMISE_AU_BUREAU_CONDUCTEUR,
                    // l'étape « Conducteur » ne trouve aucun événement franchi.
                    $d2 = $suivant($dernierDate);
                    $evenements[] = ['EN_ATTENTE_CONDUCTEUR', 'TRANSMISE_AU_BUREAU_CONDUCTEUR', $conducteurActeur, 'Transmise au bureau des conducteurs', $d2];
                    $dernierDate = $d2;

                    $d3 = $suivant($dernierDate);
                    $evenements[] = ['TRANSMISE_AU_BUREAU_CONDUCTEUR', 'TRANSMISE_AU_PASTEUR', $bureauConducteurId ?? $conducteurActeur, 'Liste transmise au pasteur', $d3];
                    $dernierDate = $d3;
                }

                // Un acte « Célébré » / « Terminé » doit porter l'événement VALIDEE,
                // sinon l'étape « Pasteur » reste sans date ; une annonce archivée
                // passe d'abord par PUBLIEE (prédicat de l'étape « Pasteur »).
                $precedentFinal = 'TRANSMISE_AU_PASTEUR';
                if (in_array($statut, ['CELEBRE', 'TERMINE'])) {
                    $d4 = $suivant($dernierDate);
                    $evenements[] = ['TRANSMISE_AU_PASTEUR', 'VALIDEE', $pasteurActeur, 'Décision pastorale : validée', $d4];
                    $precedentFinal = 'VALIDEE';
                    $dernierDate = $d4;
                } elseif ($statut === 'ARCHIVEE') {
                    $d4 = $suivant($dernierDate);
                    $evenements[] = ['TRANSMISE_AU_PASTEUR', 'PUBLIEE', $adminId ?? $pasteurActeur, 'Annonce publiée', $d4];
                    $precedentFinal = 'PUBLIEE';
                    $dernierDate = $d4;
                }

                foreach ($evenements as [$precedent, $nouveau, $acteur, $commentaire, $date]) {
                    $creerHistorique($acte, $precedent, $nouveau, $acteur, $commentaire, $date);
                }

                // Événement final (décision), sauf quand le statut est déjà
                // couvert par les événements intermédiaires.
                if ($statut !== 'TRANSMISE_AU_PASTEUR') {
                    $commentaire = $statut === 'ANNULEE' ? 'Annulation demandée' : 'Décision pastorale : ' . $statut;
                    if (in_array($statut, ['REFUSEE_PAR_CONDUCTEUR', 'REFUSEE_PAR_PASTEUR', 'REFUSEE_PAR_ADMIN'])) {
                        $commentaire = 'Refus : motif non spécifié dans le seed';
                    }
                    $dFinal = $suivant($dernierDate);
                    $acteurFinal = in_array($statut, ['PUBLIEE', 'ARCHIVEE']) ? ($adminId ?? $pasteurActeur) : $pasteurActeur;
                    $creerHistorique($acte, $precedentFinal, $statut, $acteurFinal, $commentaire, $dFinal);
                }
            }
        }

        // ── Mariages dédiés aux comptes conducteurs de test ─────────────────────────
        // Les onglets « Dates choisies » et « Calendrier » ne montrent que les mariages
        // dont la classe est gérée par le conducteur connecté (getManagedClasses = sa
        // propre classe). La boucle principale sème ses mariages dans des classes
        // aléatoires ; ce bloc garantit des données pour les comptes de test :
        //  - dates en attente (CEREMONIE_SOUMISE_AU_CONDUCTEUR) pour « Dates choisies » ;
        //  - mariages validés / publiés / célébrés sur le mois courant (décembre 2026)
        //    et les mois prochains (janvier / février 2027) pour « Calendrier ».
        $comptesConducteursTest = User::whereIn('email', [
            'conducteur1@paroisse.ci',
            'conducteur2@paroisse.ci',
            'bureau.conducteur@paroisse.ci',
        ])->get();

        $moisCourant = now()->startOfMonth();
        $jourFinCourant = (int) $moisCourant->copy()->endOfMonth()->day;
        // Pas de mariage « à venir » dans le passé : au plus tôt aujourd'hui.
        $jourCourant = rand(max(1, (int) now()->day), $jourFinCourant);
        $moisSuivant = $moisCourant->copy()->addMonth();
        $moisApres = $moisCourant->copy()->addMonths(2);

        // Borne un jour au nombre de jours réels du mois (février, etc.).
        $dateAu = function ($baseMois, int $jour) {
            $jourBorne = min($jour, (int) $baseMois->copy()->endOfMonth()->day);
            return $baseMois->copy()->setDate($baseMois->year, $baseMois->month, $jourBorne)->setTime(10, 0);
        };

        $semerMariageTest = function (
            string $reference,
            User $compte,
            array $details,
            string $statutActe,
            $dateSouhaitee,
            array $etapesHistorique
        ) use ($creerHistorique) {
            // Un vrai membre de la classe du compte, pour que le calendrier affiche
            // un nom et que la recherche conjoint/membre trouve quelque chose.
            $membreDeClasse = User::whereIn('role', ['membre_famille', 'responsable_famille'])
                ->where('classe_id', $compte->classe_id)
                ->inRandomOrder()
                ->first();

            $acte = ActeLiturgique::firstOrCreate(
                ['reference' => $reference],
                [
                    'type_acte' => 'mariage',
                    'statut' => $statutActe,
                    'membre_id' => $membreDeClasse?->id,
                    'classe_id' => $compte->classe_id,
                    'family_id' => $membreDeClasse->family_id ?? $compte->family_id,
                    'created_by' => $membreDeClasse?->id ?? $compte->id,
                    'details' => $details,
                    'date_souhaitee' => $dateSouhaitee,
                    'est_annonce' => false,
                ]
            );

            // Chaîne d'historique complète : chaque étape franchie de la stepline
            // (conducteur → bureau → pasteur → décision) porte son exécuteur et sa date.
            foreach ($etapesHistorique as [$precedent, $nouveau, $acteurId, $commentaire, $date]) {
                $creerHistorique($acte, $precedent, $nouveau, $acteurId, $commentaire, $date);
            }

            return $acte;
        };

        // Chaîne « circuit complet jusqu'à la décision pastorale » (conducteur, bureau,
        // pasteur), avec des dates étalées à partir d'une base donnée.
        $chainJusquaValidee = function (User $compte, $base) use ($conducteurId, $bureauConducteurId) {
            $d = fn (int $jours) => $base->copy()->addDays($jours)->addHours(rand(1, 8));
            return [
                ['SOUMISE', 'EN_ATTENTE_CONDUCTEUR', $conducteurId ?? $compte->id, 'Prise en charge par le conducteur', $d(2)],
                ['EN_ATTENTE_CONDUCTEUR', 'TRANSMISE_AU_BUREAU_CONDUCTEUR', $conducteurId ?? $compte->id, 'Transmise au bureau des conducteurs', $d(5)],
                ['TRANSMISE_AU_BUREAU_CONDUCTEUR', 'TRANSMISE_AU_PASTEUR', $bureauConducteurId ?? $conducteurId, 'Liste transmise au pasteur', $d(8)],
            ];
        };

        $conjointesTest = ['Adjoua', 'Aya', 'Marie'];
        $epouxTest = ['Koffi', 'Armand', 'Serge'];
        $lieuxTest = ['Cathédrale Saint-Paul', 'Chapelle Saint-Jean', 'Grande église paroissiale'];

        foreach ($comptesConducteursTest as $indexCompte => $compte) {
            $conjointe = $conjointesTest[$indexCompte % 3];
            $epoux = $epouxTest[$indexCompte % 3];
            $lieu = $lieuxTest[$indexCompte % 3];
            $conjointComplet = ['conjoint_prenom' => $conjointe, 'conjoint_nom' => 'Kouassi', 'epoux_prenom' => $epoux, 'epoux_nom' => "N'Guessan", 'lieu_ceremonie' => $lieu];

            // 1) Date choisie EN ATTENTE de décision du conducteur (« Dates choisies ») :
            //    statut SOUMISE (hors calendrier) + cérémonie soumise au conducteur.
            $baseAttente = now()->subDays(rand(3, 7));
            $semerMariageTest(
                'TEST-MARIAGE-ATTENTE-' . ($indexCompte + 1),
                $compte,
                [
                    'titre' => 'Mariage ' . $conjointe . ' & ' . $epoux,
                    'contenu' => 'Demande de célébration de mariage (seed compte de test).',
                    ...$conjointComplet,
                    'ceremonie_statut' => 'CEREMONIE_SOUMISE_AU_CONDUCTEUR',
                    'ceremonie_soumise_at' => $baseAttente->toISOString(),
                ],
                'SOUMISE',
                $dateAu($indexCompte % 2 === 0 ? $moisSuivant : $moisApres, 12 + $indexCompte),
                [],
            );

            // 2) Mariage au MOIS COURANT (décembre 2026), décision pastorale prise :
            //    statut VALIDEE ou CELEBRE + cérémonie validée par le pasteur.
            $baseCourant = now()->subDays(rand(35, 55));
            $statutCourant = $indexCompte % 3 === 2 ? 'CELEBRE' : 'VALIDEE';
            $evenementsCourants = $chainJusquaValidee($compte, $baseCourant);
            $dValidation = end($evenementsCourants)[4]->copy()->addDays(3);
            $evenementsCourants[] = ['TRANSMISE_AU_PASTEUR', 'VALIDEE', $pasteurId, 'Date de célébration validée par le pasteur', $dValidation];
            if ($statutCourant === 'CELEBRE') {
                $evenementsCourants[] = ['VALIDEE', 'CELEBRE', $pasteurId, 'Célébration enregistrée', $dValidation->copy()->addDays(2)];
            }
            $semerMariageTest(
                'TEST-MARIAGE-MOIS-COURANT-' . ($indexCompte + 1),
                $compte,
                [
                    'titre' => 'Mariage ' . $conjointe . ' & ' . $epoux,
                    'contenu' => 'Mariage célébré le mois courant (seed compte de test).',
                    ...$conjointComplet,
                    'ceremonie_statut' => 'CEREMONIE_VALIDEE_PAR_PASTEUR',
                    'ceremonie_soumise_at' => $evenementsCourants[0][4]->toISOString(),
                    'ceremonie_transmise_pasteur_at' => $evenementsCourants[2][4]->toISOString(),
                    'ceremonie_validee_pasteur_at' => $evenementsCourants[3][4]->toISOString(),
                    'ceremonie_decision_pasteur_at' => $evenementsCourants[3][4]->toISOString(),
                ],
                $statutCourant,
                $dateAu($moisCourant, $jourCourant),
                $evenementsCourants,
            );
        }

        // 3) Couverture complémentaire du CALENDRIER :
        //    - janvier : statut VALIDEE + cérémonie ENCORE TRANSMISE AU PASTEUR ;
        //    - février : statut PUBLIEE + cérémonie validée (cas limite du circuit).
        if ($compteConducteur2 = User::where('email', 'conducteur2@paroisse.ci')->first()) {
            $baseJanvier = now()->subDays(rand(25, 40));
            $evenementsJanvier = $chainJusquaValidee($compteConducteur2, $baseJanvier);
            $semerMariageTest(
                'TEST-MARIAGE-JANVIER',
                $compteConducteur2,
                [
                    'titre' => 'Mariage Aya & Armand',
                    'contenu' => 'Mariage en attente de décision du pasteur (seed compte de test).',
                    'conjoint_prenom' => 'Aya', 'conjoint_nom' => 'Yao',
                    'epoux_prenom' => 'Armand', 'epoux_nom' => 'Kouadio',
                    'lieu_ceremonie' => 'Chapelle Saint-Jean',
                    'ceremonie_statut' => 'CEREMONIE_TRANSMISE_AU_PASTEUR',
                    'ceremonie_soumise_at' => $evenementsJanvier[0][4]->toISOString(),
                    'ceremonie_transmise_pasteur_at' => $evenementsJanvier[2][4]->toISOString(),
                ],
                'VALIDEE',
                $dateAu($moisSuivant, 17),
                $evenementsJanvier,
            );
        }
        if ($compteBureau = User::where('email', 'bureau.conducteur@paroisse.ci')->first()) {
            $baseFevrier = now()->subDays(rand(20, 30));
            $evenementsFevrier = $chainJusquaValidee($compteBureau, $baseFevrier);
            $dValidationFevrier = end($evenementsFevrier)[4]->copy()->addDays(3);
            $evenementsFevrier[] = ['TRANSMISE_AU_PASTEUR', 'VALIDEE', $pasteurId, 'Date de célébration validée par le pasteur', $dValidationFevrier];
            $evenementsFevrier[] = ['VALIDEE', 'PUBLIEE', $adminId ?? $pasteurId, 'Célébration publiée', $dValidationFevrier->copy()->addDays(2)];
            $semerMariageTest(
                'TEST-MARIAGE-FEVRIER',
                $compteBureau,
                [
                    'titre' => 'Mariage Marie & Serge',
                    'contenu' => 'Mariage publié pour le mois d\'après-demain (seed compte de test).',
                    'conjoint_prenom' => 'Marie', 'conjoint_nom' => 'Konan',
                    'epoux_prenom' => 'Serge', 'epoux_nom' => 'Assamoi',
                    'lieu_ceremonie' => 'Grande église paroissiale',
                    'ceremonie_statut' => 'CEREMONIE_VALIDEE_PAR_PASTEUR',
                    'ceremonie_soumise_at' => $evenementsFevrier[0][4]->toISOString(),
                    'ceremonie_transmise_pasteur_at' => $evenementsFevrier[2][4]->toISOString(),
                    'ceremonie_validee_pasteur_at' => $evenementsFevrier[3][4]->toISOString(),
                ],
                'PUBLIEE',
                $dateAu($moisApres, 8),
                $evenementsFevrier,
            );
        }

        $this->command->info('Actes liturgiques : ' . ActeLiturgique::count() . ' créés (tous types et statuts avec historiques, mariages de test pour Dates choisies / Calendrier).');
    }
}