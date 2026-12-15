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
        $statuts = ['SOUMISE', 'EN_ATTENTE_CONDUCTEUR', 'TRANSMISE_AU_PASTEUR', 'VALIDEE', 'CELEBRE', 'TERMINE', 'PUBLIEE', 'REFUSEE_PAR_CONDUCTEUR', 'REFUSEE_PAR_PASTEUR', 'ANNULEE'];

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
            }

            $dateSouhaitee = now()->subDays(rand(1, 180));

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

            // Créer un historique pour certains actes
            if (in_array($statut, ['VALIDEE', 'CELEBRE', 'TERMINE', 'PUBLIEE', 'ANNULEE', 'REFUSEE_PAR_CONDUCTEUR', 'REFUSEE_PAR_PASTEUR', 'REFUSEE_PAR_ADMIN'])) {
                // Créer les étapes intermédiaires
                if ($statut !== 'SOUMISE') {
                    ActeLiturgiqueHistorique::firstOrCreate(
                        ['acte_id' => $acte->id, 'statut_nouveau' => 'EN_ATTENTE_CONDUCTEUR'],
                        [
                            'statut_precedent' => 'SOUMISE',
                            'acteur_id' => $conducteurId ?? $users[array_rand($users)],
                            'commentaire' => 'Prise en charge par le conducteur',
                        ]
                    );
                }

                if (in_array($statut, ['TRANSMISE_AU_PASTEUR', 'VALIDEE', 'CELEBRE', 'PUBLIEE', 'TERMINE', 'REFUSEE_PAR_PASTEUR'])) {
                    ActeLiturgiqueHistorique::firstOrCreate(
                        ['acte_id' => $acte->id, 'statut_nouveau' => 'TRANSMISE_AU_PASTEUR'],
                        [
                            'statut_precedent' => 'TRANSMISE_AU_BUREAU_CONDUCTEUR',
                            'acteur_id' => $conducteurId ?? $users[array_rand($users)],
                            'commentaire' => 'Transmission au pasteur',
                        ]
                    );
                }

                $commentaire = $statut === 'ANNULEE' ? 'Annulation demandée' : 'Décision pastorale : ' . $statut;
                if (in_array($statut, ['REFUSEE_PAR_CONDUCTEUR', 'REFUSEE_PAR_PASTEUR', 'REFUSEE_PAR_ADMIN'])) {
                    $commentaire = 'Refus : motif non spécifié dans le seed';
                }

                ActeLiturgiqueHistorique::firstOrCreate(
                    ['acte_id' => $acte->id, 'statut_nouveau' => $statut],
                    [
                        'statut_precedent' => 'TRANSMISE_AU_PASTEUR',
                        'acteur_id' => $pasteurId ?? $users[array_rand($users)],
                        'commentaire' => $commentaire,
                    ]
                );
            }
        }

        $this->command->info('Actes liturgiques : ' . ActeLiturgique::count() . ' créés (tous types et statuts avec historiques).');
    }
}