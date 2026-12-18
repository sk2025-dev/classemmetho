<?php

namespace Tests\Fixtures;

use App\Models\User;
use App\Models\Family;
use App\Models\Classe;
use App\Models\ActeLiturgique;
use App\Models\CampagneSacrement;
use App\Models\ListeSacrement;
use App\Models\FimecoSouscription;
use App\Models\Paiement;
use App\Models\Sondage;
use App\Models\SondageReponse;
use App\Models\Ville;
use App\Models\Fonction;
use App\Models\Cotisation;
use App\Models\Campagne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ParoisseTestFixtures
{
    private array $ids = [];

    public function seed(): array
    {
        $this->createVilles();
        $this->createFonctions();
        $this->createClasses();
        $this->createFamilies();
        $this->createUsers();
        $this->createActesLiturgiques();
        $this->createCampagnesSacraments();
        $this->createFimeco();
        $this->createSondages();
        $this->createAutresFixtures();

        return $this->ids;
    }

    /**
     * Fixtures dédiées aux routes paramétrées des tests de rôles :
     * activités de programmes, prières, transferts, annonces validées
     * et flash info. Elles permettent d'exercer les routes avec
     * {event}, {priere}, {id} (transfert), {id} (annonce) et
     * {flashInfo} sans laisser de markTestSkipped.
     */
    private function createAutresFixtures(): void
    {
        $classes = Classe::pluck('id')->toArray();
        $users = User::pluck('id')->toArray();

        // Activités du module Programmes (routes /presences/programme/{event}
        // et /programmes/classe/{id}). start_date/start_time : colonnes de
        // plage de dates utilisées par getClassProgrammes.
        DB::table('special_events')->insert([
            [
                'title' => 'Culte spécial fixture',
                'date' => now()->toDateString(),
                'time' => '09:00',
                'start_date' => now()->toDateString(),
                'start_time' => '09:00',
                'lieu' => 'Temple',
                'class_id' => $classes[0] ?? null,
                'created_by' => $users[0] ?? null,
                'is_parish' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'title' => 'Veillée de prière fixture',
                'date' => now()->addDays(7)->toDateString(),
                'time' => '20:00',
                'start_date' => now()->addDays(7)->toDateString(),
                'start_time' => '20:00',
                'lieu' => 'Salle annexe',
                'class_id' => $classes[1] ?? null,
                'created_by' => $users[0] ?? null,
                'is_parish' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        $this->ids['evenements'] = DB::table('special_events')->pluck('id')->toArray();

        // Inscription en attente (routes /inscriptions/{inscriptionId}/approve).
        DB::table('inscriptions')->insert([
            'user_id' => $users[0] ?? null,
            'family_id' => isset($this->ids['families'][0]) ? $this->ids['families'][0] : null,
            'classe_id' => $classes[0] ?? null,
            'type' => 'nouveau',
            'status' => 'en_attente',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->ids['inscriptions'] = DB::table('inscriptions')->pluck('id')->toArray();

        // Demande de transfert de tribu (routes /tribu/demandes/{demande}/valider
        // et /refuser) : statut d'attente, le guardChef renvoie 403 sans
        // déclencher le workflow complet.
        // Tribus fixture : la table est vide par défaut, le conducteur
        // n'avait aucun ID à tester pour /conducteur/tribus/{tribu}.
        foreach (array_slice($classes, 0, 2) as $tribuClasseId) {
            DB::table('tribus')->insert([
                'nom' => 'Tribu fixture ' . $tribuClasseId,
                'classe_id' => $tribuClasseId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $tribus = DB::table('tribus')->pluck('id')->toArray();
        // Exposées pour les routes /conducteur/tribus/{tribu}.
        $this->ids['tribus'] = $tribus;
        DB::table('tribu_transfert_demandes')->insert([
            'membre_id' => $users[0],
            'demandeur_id' => $users[0],
            'tribu_origine_id' => $tribus[0] ?? 1,
            'tribu_destination_id' => $tribus[1] ?? ($tribus[0] ?? 1),
            'statut' => 'en_attente_origine',
            'motif' => 'Transfert de tribu fixture',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->ids['demandes'] = DB::table('tribu_transfert_demandes')->pluck('id')->toArray();

        // Activité permanente (route POST /conducteur/presences/{activite} :
        // le binding PermanentActivity doit retrouver une ligne).
        DB::table('permanent_activities')->insert([
            'type' => 'culte',
            'tag' => 'DIMANCHE',
            'day' => 'dimanche',
            'time' => '09:00',
            'title' => 'Culte dominical fixture',
            'is_parish' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->ids['activites'] = DB::table('permanent_activities')->pluck('id')->toArray();

        // Demandes de prière (routes /prieres/{priere}/commentaire).
        DB::table('prieres')->insert([
            'user_id' => $users[0],
            'contenu' => 'Prière fixture pour les tests de rôles',
            'statut' => 'en_attente',
            // JSON vides et non NULL : les tableaux de bord passent ces
            // colonnes à json_each() (orWhereJsonContains).
            'destinataires_data' => '[]',
            'commentaires_data' => '[]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->ids['prieres'] = DB::table('prieres')->pluck('id')->toArray();

        // Notification (route /admin/notifications/{id} : findOrFail doit
        // retrouver une ligne pour éviter le 404 puis le skip du test).
        DB::table('notifications')->insert([
            'user_id' => $users[0],
            'channel' => 'database',
            'to' => 'fixture@example.com',
            'subject' => 'Notification fixture',
            'body' => 'Corps de la notification fixture pour les tests de rôles',
            'sent_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->ids['notifications'] = DB::table('notifications')->pluck('id')->toArray();

        // Demande de transfert (route /pasteur/transferts/{id}/approve) :
        // statut volontairement hors EN_ATTENTE_PASTEUR pour tester
        // l'accessibilité de la route sans déclencher le workflow complet.
        DB::table('class_transfer_requests')->insert([
            'classe_source_id' => $classes[0],
            'classe_cible_id' => $classes[1],
            'user_id' => $users[0],
            'statut' => 'EN_ATTENTE_SOURCE',
            'motif' => 'Transfert fixture',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->ids['transferts'] = DB::table('class_transfer_requests')->pluck('id')->toArray();

        // Annonce validée (routes /annonces/{id}/archiver du secrétariat
        // et de l'admin, + fiche PDF) : statut VALIDEE exigé par archiver().
        $annonceValidee = ActeLiturgique::create([
            'reference' => 'ANC-' . strtoupper(uniqid()),
            'type_acte' => 'priere',
            'statut' => 'VALIDEE',
            'membre_id' => $users[array_rand($users)],
            'classe_id' => $classes[array_rand($classes)],
            'created_by' => $users[0],
            'details' => ['titre' => 'Prière fixture', 'contenu' => 'Contenu fixture'],
            'est_annonce' => true,
            'date_souhaitee' => now(),
        ]);
        $this->ids['annonces_valid'] = [$annonceValidee->id];

        // Flash info paroissiale (routes /flash-info/{flashInfo}).
        $flashInfo = ActeLiturgique::create([
            'reference' => 'FLASH-' . strtoupper(uniqid()),
            'type_acte' => 'annonce_liturgique',
            'statut' => 'PUBLIEE',
            'classe_id' => $classes[array_rand($classes)],
            'created_by' => $users[0],
            'details' => ['titre' => 'Flash fixture', 'contenu' => 'Contenu fixture'],
            'est_annonce' => true,
            'date_publication' => now(),
        ]);
        $this->ids['flash_infos'] = [$flashInfo->id];
    }

    private function createVilles(): void
    {
        $villes = ['Abidjan', 'Yamoussoukro', 'Bouaké', 'Daloa', 'San-Pédro'];
        foreach ($villes as $nom) {
            Ville::firstOrCreate(['nom' => $nom], ['code_postal' => '01 BP']);
        }
        $this->ids['villes'] = Ville::pluck('id')->toArray();
    }

    private function createFonctions(): void
    {
        $fonctions = ['Pasteur', 'Conducteur', 'Trésorier', 'Secrétaire', 'Membre', 'Président des conducteurs', 'Responsable FIMECO', 'Point Focal FIMECO'];
        foreach ($fonctions as $nom) {
            Fonction::firstOrCreate(['nom' => $nom], ['is_forbidden' => false]);
        }
        $this->ids['fonctions'] = Fonction::pluck('id')->toArray();
    }

    private function createClasses(): void
    {
        $classes = ['Classe Wesley', 'Classe Béthanie', 'Classe Ebenezer', 'Classe Canaan', 'Classe Shalom'];
        foreach ($classes as $nom) {
            Classe::firstOrCreate(['nom' => $nom], ['status' => 'active']);
        }
        $this->ids['classes'] = Classe::pluck('id')->toArray();
    }

    private function createFamilies(): void
    {
        $noms = ['Kouassi', 'Koné', 'Traoré', 'Ouattara', 'Diallo', 'Bamba', 'Coulibaly', 'Diabaté', 'Soro', 'Koffi', 'Yao', 'N\'Guessan', 'Amani', 'Kacou', 'Dosso', 'Sangaré', 'Touré', 'Bakayoko', 'Camara', 'Fofana'];
        $prenomsM = ['Jean', 'Pierre', 'Paul', 'Jacques', 'André', 'Michel', 'François', 'Thomas', 'David', 'Samuel'];
        $prenomsF = ['Marie', 'Anne', 'Catherine', 'Thérèse', 'Élisabeth', 'Marguerite', 'Jeanne', 'Lucie', 'Sophie', 'Claire'];
        $classes = Classe::pluck('id')->toArray();
        $villes = Ville::pluck('id')->toArray();

        foreach ($noms as $i => $nom) {
            // Créer d'abord le responsable
            $resp = User::firstOrCreate(
                ['email' => "responsable.famille{$i}@paroisse.ci"],
                [
                    'identifier' => 'RESP' . str_pad($i + 1, 3, '0', STR_PAD_LEFT),
                    'code_membre' => 'R' . str_pad($i + 1, 3, '0', STR_PAD_LEFT),
                    'nom' => $noms[$i],
                    'prenom' => $prenomsM[$i % count($prenomsM)],
                    'genre' => 'M',
                    'date_naissance' => '1970-05-15',
                    'password' => Hash::make('11111'),
                    'role' => 'responsable_famille',
                    'is_family_responsible' => true,
                    'classe_id' => $classes[$i % count($classes)],
                    'ville_id' => $villes[0],
                    'email_verified_at' => now(),
                    'status' => 'active',
                    'is_modified' => false,
                    'is_deleted' => false,
                    'family_id_locked' => true,
                ]
            );

            $family = Family::firstOrCreate(
                ['code_famille' => 'FAM' . str_pad($i + 1, 3, '0', STR_PAD_LEFT)],
                [
                    'nom' => 'Famille ' . $nom,
                    'classe_id' => $classes[$i % count($classes)],
                    'ville_id' => $villes[0],
                    'telephone' => '+225 07' . str_pad($i + 1, 2, '0', STR_PAD_LEFT) . '00' . str_pad(rand(1000, 9999), 4, '0', STR_PAD_LEFT),
                    'responsable_id' => $resp->id,
                    'contact_urgence' => 'Contact Urgence',
                    'contact_urgence_tel' => '0700000000',
                ]
            );

            // Conjointe
            User::firstOrCreate(
                ['email' => "conjointe.famille{$i}@paroisse.ci"],
                [
                    'identifier' => 'CONJ' . str_pad($i + 1, 3, '0', STR_PAD_LEFT),
                    'code_membre' => 'CJ' . str_pad($i + 1, 3, '0', STR_PAD_LEFT),
                    'nom' => $noms[$i],
                    'prenom' => $prenomsF[$i % count($prenomsF)],
                    'genre' => 'F',
                    'date_naissance' => '1975-08-20',
                    'password' => Hash::make('11111'),
                    'role' => 'membre_famille',
                    'family_id' => $family->id,
                    'classe_id' => $classes[$i % count($classes)],
                    'relation' => 'conjointe',
                    'email_verified_at' => now(),
                    'status' => 'active',
                    'family_id_locked' => true,
                ]
            );

            // 2-3 enfants
            for ($j = 0; $j < rand(2, 3); $j++) {
                $isMale = rand(0, 1);
                User::firstOrCreate(
                    ['email' => "enfant{$j}.famille{$i}@paroisse.ci"],
                    [
                        'identifier' => 'ENF' . str_pad($i + 1, 2, '0', STR_PAD_LEFT) . str_pad($j + 1, 2, '0', STR_PAD_LEFT),
                        'code_membre' => 'E' . str_pad($i + 1, 2, '0', STR_PAD_LEFT) . str_pad($j + 1, 2, '0', STR_PAD_LEFT),
                        'nom' => $noms[$i],
                        'prenom' => $isMale ? $prenomsM[$j % count($prenomsM)] : $prenomsF[$j % count($prenomsF)],
                        'genre' => $isMale ? 'M' : 'F',
                        'date_naissance' => '2005-' . str_pad(rand(1, 12), 2, '0', STR_PAD_LEFT) . '-' . str_pad(rand(1, 28), 2, '0', STR_PAD_LEFT),
                        'password' => Hash::make('11111'),
                        'role' => 'membre_famille',
                        'family_id' => $family->id,
                        'classe_id' => $classes[$i % count($classes)],
                        'relation' => 'enfant',
                        'email_verified_at' => now(),
                        'status' => 'active',
                        'family_id_locked' => true,
                    ]
                );
            }
        }
        $this->ids['families'] = Family::pluck('id')->toArray();
    }

    private function createUsers(): void
    {
        $password = Hash::make('11111');
        $classes = Classe::pluck('id')->toArray();
        $families = Family::pluck('id')->toArray();
        $fonctions = Fonction::pluck('id')->toArray();
        $villes = Ville::pluck('id')->toArray();

        $users = [
            ['email' => 'admin@paroisse.ci', 'role' => 'admin', 'nom' => 'Admin', 'prenom' => 'Paroisse', 'classe_id' => null, 'family_id' => null],
            ['email' => 'pasteur@paroisse.ci', 'role' => 'pasteur', 'nom' => 'Pasteur', 'prenom' => 'Principal', 'classe_id' => $classes[0], 'family_id' => $families[0], 'is_family_responsible' => true],
            ['email' => 'pasteur.adjoint@paroisse.ci', 'role' => 'pasteur', 'nom' => 'Pasteur', 'prenom' => 'Adjoint', 'classe_id' => $classes[1], 'family_id' => $families[1], 'is_family_responsible' => true],
            ['email' => 'bureau.conducteur@paroisse.ci', 'role' => 'bureau_conducteur', 'nom' => 'Bureau', 'prenom' => 'Conducteur', 'classe_id' => $classes[2], 'family_id' => $families[2], 'fonction_id' => $fonctions[0]],
            ['email' => 'bureau.conducteur2@paroisse.ci', 'role' => 'bureau_conducteur', 'nom' => 'Bureau', 'prenom' => 'Conducteur2', 'classe_id' => $classes[3], 'family_id' => $families[3], 'fonction_id' => $fonctions[0]],
            ['email' => 'conducteur1@paroisse.ci', 'role' => 'conducteur', 'nom' => 'Conducteur', 'prenom' => 'Un', 'classe_id' => $classes[0], 'family_id' => $families[4], 'fonction_id' => $fonctions[1]],
            ['email' => 'conducteur2@paroisse.ci', 'role' => 'conducteur', 'nom' => 'Conducteur', 'prenom' => 'Deux', 'classe_id' => $classes[1], 'family_id' => $families[5], 'fonction_id' => $fonctions[1]],
            ['email' => 'conducteur3@paroisse.ci', 'role' => 'conducteur', 'nom' => 'Conducteur', 'prenom' => 'Trois', 'classe_id' => $classes[2], 'family_id' => $families[6], 'fonction_id' => $fonctions[1]],
            ['email' => 'tresorier@paroisse.ci', 'role' => 'tresorier', 'nom' => 'Tresorier', 'prenom' => 'Paroisse', 'classe_id' => $classes[0], 'family_id' => $families[7], 'fonction_id' => $fonctions[2]],
        ];

        foreach ($users as $u) {
            $user = User::firstOrCreate(
                ['email' => $u['email']],
                array_merge($u, [
                    'identifier' => 'USER' . strtoupper(substr(md5($u['email']), 0, 8)),
                    'code_membre' => 'A' . rand(1000, 9999),
                    'password' => $password,
                    'email_verified_at' => now(),
                    'status' => 'active',
                    'ville_id' => $villes[0],
                    'is_nouveau' => false,
                    'is_deceased' => false,
                    'is_modified' => false,
                    'is_deleted' => false,
                    'family_id_locked' => false,
                ])
            );
            $this->ids['users'][$u['role']][] = $user->id;
        }

        // Créer des membres de familles
        $prenomsM = ['Jean', 'Pierre', 'Paul', 'Jacques', 'André', 'Michel', 'François', 'Thomas', 'David', 'Samuel'];
        $prenomsF = ['Marie', 'Anne', 'Catherine', 'Thérèse', 'Élisabeth', 'Marguerite', 'Jeanne', 'Lucie', 'Sophie', 'Claire'];
        $noms = ['Kouassi', 'Koné', 'Traoré', 'Ouattara', 'Diallo', 'Bamba', 'Coulibaly', 'Diabaté', 'Soro', 'Koffi'];

        foreach ($families as $i => $familyId) {
            $family = Family::find($familyId);
            if (!$family) continue;

            // Responsable
            $resp = User::firstOrCreate(
                ['email' => "responsable.famille{$i}@paroisse.ci"],
                [
                    'identifier' => 'RESP' . str_pad($i + 1, 3, '0', STR_PAD_LEFT),
                    'code_membre' => 'R' . str_pad($i + 1, 3, '0', STR_PAD_LEFT),
                    'nom' => $noms[$i % count($noms)],
                    'prenom' => $prenomsM[$i % count($prenomsM)],
                    'genre' => 'M',
                    'date_naissance' => '1970-05-15',
                    'password' => $password,
                    'role' => 'responsable_famille',
                    'is_family_responsible' => true,
                    'family_id' => $familyId,
                    'classe_id' => $family->classe_id,
                    'ville_id' => $villes[0],
                    'email_verified_at' => now(),
                    'status' => 'active',
                    'is_modified' => false,
                    'is_deleted' => false,
                    'family_id_locked' => true,
                ]
            );
            $family->update(['responsable_id' => $resp->id]);

            // Conjointe
            User::firstOrCreate(
                ['email' => "conjointe.famille{$i}@paroisse.ci"],
                [
                    'identifier' => 'CONJ' . str_pad($i + 1, 3, '0', STR_PAD_LEFT),
                    'code_membre' => 'CJ' . str_pad($i + 1, 3, '0', STR_PAD_LEFT),
                    'nom' => $noms[$i % count($noms)],
                    'prenom' => $prenomsF[$i % count($prenomsF)],
                    'genre' => 'F',
                    'date_naissance' => '1975-08-20',
                    'password' => $password,
                    'role' => 'membre_famille',
                    'family_id' => $familyId,
                    'classe_id' => $family->classe_id,
                    'ville_id' => $villes[0],
                    'relation' => 'conjointe',
                    'email_verified_at' => now(),
                    'status' => 'active',
                    'is_modified' => false,
                    'is_deleted' => false,
                    'family_id_locked' => true,
                ]
            );

            // 2-3 enfants
            for ($j = 0; $j < rand(2, 3); $j++) {
                $isMale = rand(0, 1);
                User::firstOrCreate(
                    ['email' => "enfant{$j}.famille{$i}@paroisse.ci"],
                    [
                        'identifier' => 'ENF' . str_pad($i + 1, 2, '0', STR_PAD_LEFT) . str_pad($j + 1, 2, '0', STR_PAD_LEFT),
                        'code_membre' => 'E' . str_pad($i + 1, 2, '0', STR_PAD_LEFT) . str_pad($j + 1, 2, '0', STR_PAD_LEFT),
                        'nom' => $noms[$i % count($noms)],
                        'prenom' => $isMale ? $prenomsM[$j % count($prenomsM)] : $prenomsF[$j % count($prenomsF)],
                        'genre' => $isMale ? 'M' : 'F',
                        'date_naissance' => '2005-' . str_pad(rand(1, 12), 2, '0', STR_PAD_LEFT) . '-' . str_pad(rand(1, 28), 2, '0', STR_PAD_LEFT),
                        'password' => $password,
                        'role' => 'membre_famille',
                        'family_id' => $familyId,
                        'classe_id' => $family->classe_id,
                        'ville_id' => $villes[0],
                        'relation' => 'enfant',
                        'email_verified_at' => now(),
                        'status' => 'active',
                        'is_modified' => false,
                        'is_deleted' => false,
                        'family_id_locked' => true,
                    ]
                );
            }
        }

        $this->ids['users']['membre_famille'] = User::where('role', 'membre_famille')->pluck('id')->toArray();
        $this->ids['users']['responsable_famille'] = User::where('role', 'responsable_famille')->pluck('id')->toArray();
    }

    private function createActesLiturgiques(): void
    {
        $types = ['mariage', 'naissance', 'deces', 'annonce', 'annonce_liturgique', 'priere', 'grace', 'felicitations', 'generale', 'bapteme', 'premiere_communion', 'bapteme_premiere_communion'];
        $statuts = ['SOUMISE', 'EN_ATTENTE_CONDUCTEUR', 'TRANSMISE_AU_PASTEUR', 'VALIDEE', 'CELEBRE', 'TERMINE', 'PUBLIEE', 'REFUSEE_PAR_CONDUCTEUR', 'REFUSEE_PAR_PASTEUR', 'ANNULEE'];

        $users = User::pluck('id')->toArray();
        $classes = Classe::pluck('id')->toArray();
        $families = Family::pluck('id')->toArray();

        for ($i = 0; $i < 50; $i++) {
            $type = $types[$i % count($types)];
            $statut = $statuts[$i % count($statuts)];

            $acte = ActeLiturgique::create([
                'reference' => 'ACT-' . strtoupper(uniqid()),
                'type_acte' => $type,
                'statut' => $statut,
                'membre_id' => $users[array_rand($users)],
                'classe_id' => $classes[array_rand($classes)],
                'family_id' => $families[array_rand($families)],
                'created_by' => $users[array_rand($users)],
                'details' => ['titre' => 'Acte ' . $type, 'contenu' => 'Contenu de l\'acte ' . $type],
                'date_souhaitee' => now()->subDays(rand(1, 180)),
                'est_annonce' => in_array($type, ['annonce', 'annonce_liturgique', 'priere', 'grace', 'felicitations', 'generale']),
            ]);

            // Créer un historique pour certains actes
            if (in_array($statut, ['VALIDEE', 'CELEBRE', 'TERMINE', 'PUBLIEE', 'ANNULEE'])) {
                \App\Models\ActeLiturgiqueHistorique::create([
                    'acte_id' => $acte->id,
                    'statut_precedent' => 'TRANSMISE_AU_PASTEUR',
                    'statut_nouveau' => $statut,
                    'acteur_id' => $users[array_rand($users)],
                    'commentaire' => 'Historique pour ' . $acte->reference,
                ]);
            }
        }

        $this->ids['actes'] = ActeLiturgique::pluck('id')->toArray();
    }

    private function createCampagnesSacraments(): void
    {
        $users = User::pluck('id')->toArray();
        $classes = Classe::pluck('id')->toArray();

        // Campagne archivée (année précédente)
        $campagneArchivee = CampagneSacrement::firstOrCreate(
            ['annee' => now()->year - 1],
            [
                'titre' => 'Campagne Baptême ' . (now()->year - 1),
                'date_ouverture' => now()->subYear()->startOfYear(),
                'date_fermeture' => now()->subYear()->endOfYear(),
                'statut' => 'fermee',
                'archivee_at' => now()->subMonths(2),
                'created_by' => $users[0],
            ]
        );

        // Campagne active (année courante)
        $campagneActive = CampagneSacrement::firstOrCreate(
            ['annee' => now()->year],
            [
                'titre' => 'Campagne Baptême ' . now()->year,
                'date_ouverture' => now()->startOfYear(),
                'date_fermeture' => now()->endOfYear(),
                'statut' => 'ouverte',
                'created_by' => $users[0],
            ]
        );

        $this->ids['campagnes'] = [$campagneArchivee->id, $campagneActive->id];

        // Créer des listes de sacrements avec différents états
        $etapes = ['soumis', 'a_corriger', 'controle', 'transmis', 'admis', 'partiel', 'celebre', 'reporte', 'refuse', 'annule', 'archive'];
        $types = ['bapteme', 'premiere_communion', 'bapteme_premiere_communion'];

        foreach ([$campagneArchivee, $campagneActive] as $campagne) {
            foreach ($classes as $classeId) {
                $liste = ListeSacrement::create([
                    'classe_id' => $classeId,
                    'campagne_id' => $campagne->id,
                    'version' => 1,
                    'statut' => 'pasteur',
                    'candidats' => [],
                    'journal' => [],
                ]);

                // Créer des dossiers dans différents états
                for ($i = 0; $i < 3; $i++) {
                    $type = $types[$i % count($types)];
                    $etape = $etapes[$i % count($etapes)];

                    $acte = ActeLiturgique::create([
                        'reference' => 'SAC-' . strtoupper(uniqid()),
                        'type_acte' => $type,
                        'statut' => 'TRANSMISE_AU_PASTEUR',
                        'membre_id' => $users[array_rand($users)],
                        'classe_id' => $classeId,
                        'campagne_id' => $campagne->id,
                        'liste_sacrement_id' => $liste->id,
                        'suivi_sacrement' => [
                            'etape' => $etape,
                            'revision' => 1,
                            'date' => now()->subDays(rand(1, 90))->toISOString(),
                        ],
                        'details' => ['type' => $type, 'etape' => $etape],
                    ]);

                    $liste->candidats = array_merge($liste->candidats ?? [], [[
                        'id' => $acte->id,
                        'nom' => 'Candidat ' . $acte->id,
                        'type' => $type,
                        'reference' => $acte->reference,
                    ]]);
                }

                $liste->save();
            }
        }

        $this->ids['listes_sacrements'] = ListeSacrement::pluck('id')->toArray();
    }

    private function createFimeco(): void
    {
        $users = User::pluck('id')->toArray();
        $families = Family::pluck('id')->toArray();
        $classes = Classe::pluck('id')->toArray();

        // Campagnes FIMECO
        $campagnePrecedente = Campagne::firstOrCreate(
            ['titre' => 'FIMECO ' . (now()->year - 1)],
            [
                'objectif_montant' => 10000000,
                'montant_collecte' => 9500000,
                'scope' => 'GLOBAL',
                'date_debut' => now()->subYear()->startOfYear(),
                'date_fin' => now()->subYear()->endOfYear(),
                'statut' => 'CLOTUREE',
            ]
        );

        $campagneActive = Campagne::firstOrCreate(
            ['titre' => 'FIMECO ' . now()->year],
            [
                'objectif_montant' => 15000000,
                'montant_collecte' => 5000000,
                'scope' => 'GLOBAL',
                'date_debut' => now()->startOfYear(),
                'date_fin' => now()->endOfYear(),
                'statut' => 'ACTIVE',
            ]
        );

        // Cotisations
        $cotisations = [
            ['nom' => 'Cotisation mensuelle', 'montant' => 5000, 'periodicite' => 'MENSUEL', 'target_scope' => 'FAMILLE'],
            ['nom' => 'Cotisation annuelle', 'montant' => 50000, 'periodicite' => 'ANNUEL', 'target_scope' => 'FAMILLE'],
            ['nom' => 'Cotisation jeunesse', 'montant' => 2500, 'periodicite' => 'MENSUEL', 'target_scope' => 'INDIVIDUELLE'],
        ];

        foreach ($cotisations as $c) {
            Cotisation::firstOrCreate(
                ['nom' => $c['nom']],
                array_merge($c, [
                    'statut' => 'ACTIVE',
                    'classe_id' => null,
                    'created_by' => $users[0],
                    'date_debut' => now()->startOfYear(),
                    'date_fin' => now()->endOfYear(),
                ])
            );
        }

        // Souscriptions FIMECO
        $montants = [25000, 50000, 100000, 250000];
        foreach ($families as $familyId) {
            FimecoSouscription::firstOrCreate(
                ['family_id' => $familyId, 'annee' => now()->year],
                [
                    'classe_id' => Family::find($familyId)->classe_id,
                    'montant_souscrit' => $montants[array_rand($montants)],
                    'created_by' => $users[array_rand($users)],
                ]
            );
        }

        // Paiements
        $statuts = ['PAYE', 'PARTIELLEMENT_PAYE', 'EN_RETARD', 'ANNULE'];
        $modes = ['MOBILE_MONEY', 'ESPECES', 'VIREMENT'];
        $providers = ['wave', 'orange', 'mtn'];

        $cotisation = Cotisation::first();

        // payment_status ENUM values: INITIE, EN_ATTENTE, PAYE, ECHEC, ANNULE, EXPIRE
        $paymentStatuses = ['INITIE', 'EN_ATTENTE', 'PAYE', 'ECHEC', 'ANNULE', 'EXPIRE'];

        for ($i = 0; $i < 50; $i++) {
            Paiement::create([
                'family_id' => $families[array_rand($families)],
                'user_id' => $users[array_rand($users)],
                'cotisation_id' => $cotisation->id,
                'montant' => round($montants[array_rand($montants)] / rand(1, 4), 0),
                'year' => now()->year,
                'mode_paiement' => $modes[array_rand($modes)],
                'provider' => $providers[array_rand($providers)],
                'date_paiement' => now()->subDays(rand(1, 180)),
                'reference_recu' => 'REC-' . strtoupper(uniqid()),
                'statut' => $statuts[array_rand($statuts)],
                'payment_status' => $paymentStatuses[array_rand($paymentStatuses)],
            ]);
        }

        $this->ids['campagnes_fimeco'] = [$campagnePrecedente->id, $campagneActive->id];
        $this->ids['cotisations'] = Cotisation::pluck('id')->toArray();
        $this->ids['paiements'] = Paiement::pluck('id')->toArray();
    }

    private function createSondages(): void
    {
        $users = User::pluck('id')->toArray();
        $classes = Classe::pluck('id')->toArray();

        $sondages = [
            [
                'titre' => 'Bilan de la retraite spirituelle paroissiale',
                'description' => 'Évaluation de la retraite spirituelle de l\'année',
                'statut' => 'cloture',
                'questions' => [
                    ['type' => 'radio', 'label' => 'Comment évaluez-vous la retraite ?', 'options' => ['Excellent', 'Bon', 'Moyen', 'Passable'], 'required' => true],
                    ['type' => 'checkbox', 'label' => 'Quels aspects avez-vous appréciés ?', 'options' => ['Enseignements', 'Louange', 'Fraternité', 'Organisation'], 'required' => true],
                    ['type' => 'echelle', 'label' => 'Note globale (1-10)', 'min' => 1, 'max' => 10, 'required' => true],
                    ['type' => 'text', 'label' => 'Suggestions d\'amélioration', 'required' => false],
                    ['type' => 'radio', 'label' => 'Recommanderiez-vous cette retraite ?', 'options' => ['Oui', 'Non'], 'required' => true],
                ],
            ],
            [
                'titre' => 'Évaluation de l\'école du dimanche et de la jeunesse',
                'description' => 'Évaluation des activités jeunesse',
                'statut' => 'cloture',
                'questions' => [
                    ['type' => 'radio', 'label' => 'Votre enfant participe-t-il à l\'école du dimanche ?', 'options' => ['Oui', 'Non'], 'required' => true],
                    ['type' => 'echelle', 'label' => 'Qualité de l\'encadrement (1-10)', 'min' => 1, 'max' => 10, 'required' => true],
                    ['type' => 'checkbox', 'label' => 'Quelles activités appréciez-vous ?', 'options' => ['Chants', 'Histoires bibliques', 'Jeux', 'Sorties'], 'required' => true],
                    ['type' => 'text', 'label' => 'Commentaires', 'required' => false],
                ],
            ],
            [
                'titre' => 'Horaires des cultes et organisation de la fête des moissons',
                'description' => 'Préparation de la fête des moissons',
                'statut' => 'publie',
                'questions' => [
                    ['type' => 'radio', 'label' => 'Quel horaire préférez-vous pour le culte ?', 'options' => ['8h00', '9h00', '10h00', '11h00'], 'required' => true],
                    ['type' => 'checkbox', 'label' => 'Quelles contributions pouvez-vous apporter ?', 'options' => ['Nourriture', 'Boissons', 'Décoration', 'Logistique'], 'required' => true],
                    ['type' => 'echelle', 'label' => 'Importance de cette fête (1-10)', 'min' => 1, 'max' => 10, 'required' => true],
                    ['type' => 'text', 'label' => 'Suggestions pour la fête', 'required' => false],
                    ['type' => 'radio', 'label' => 'Participerez-vous à la fête ?', 'options' => ['Oui', 'Non', 'Peut-être'], 'required' => true],
                ],
            ],
            [
                'titre' => 'Préparation du camp annuel des jeunes',
                'description' => 'Préparation du camp annuel',
                'statut' => 'brouillon',
                'questions' => [
                    ['type' => 'radio', 'label' => 'Souhaitez-vous participer au camp ?', 'options' => ['Oui', 'Non'], 'required' => true],
                    ['type' => 'checkbox', 'label' => 'Quelles activités souhaitez-vous ?', 'options' => ['Sport', 'Musique', 'Théâtre', 'Étude biblique'], 'required' => true],
                    ['type' => 'echelle', 'label' => 'Budget disponible (1-10)', 'min' => 1, 'max' => 10, 'required' => true],
                    ['type' => 'text', 'label' => 'Autres suggestions', 'required' => false],
                ],
            ],
        ];

        foreach ($sondages as $s) {
            $sondage = Sondage::firstOrCreate(
                ['code' => 'SND' . strtoupper(substr(md5($s['titre']), 0, 6))],
                array_merge($s, [
                    'public_token' => Str::random(32),
                    'classe_id' => $classes[array_rand($classes)],
                    'created_by' => $users[array_rand($users)],
                    'description' => $s['description'],
                    'objectif' => 'Évaluation paroissiale',
                    'audience' => 'Tous les membres',
                    'date_echeance' => now()->addDays(30),
                    'anonymat' => true,
                    'diffusion' => 'Lien partage',
                ])
            );

            // Créer des réponses pour les sondages clôturés et publiés
            if (in_array($s['statut'], ['cloture', 'publie'])) {
                for ($i = 0; $i < rand(15, 25); $i++) {
                    SondageReponse::create([
                        'sondage_id' => $sondage->id,
                        'respondent_key' => 'RESP-' . strtoupper(uniqid()),
                        'respondent_profile' => ['nom' => 'Membre ' . $i, 'classe' => 'Classe ' . rand(1, 5)],
                        'reponses' => array_map(function ($q) {
                            if ($q['type'] === 'radio') return $q['options'][array_rand($q['options'])];
                            if ($q['type'] === 'checkbox') return array_slice($q['options'], 0, rand(1, count($q['options'])));
                            if ($q['type'] === 'echelle') return rand($q['min'], $q['max']);
                            return 'Réponse texte libre';
                        }, $s['questions']),
                        'submitted_at' => now()->subDays(rand(1, 60)),
                    ]);
                }
            }
        }

        $this->ids['sondages'] = Sondage::pluck('id')->toArray();
    }
}