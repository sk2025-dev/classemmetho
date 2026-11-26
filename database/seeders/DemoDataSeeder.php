<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Models\User;
use App\Models\Family;
use App\Models\Classe;
use App\Models\Fonction;
use App\Models\Ville;

class DemoDataSeeder extends Seeder
{
    /**
     * Seed demo data for local development.
     * Requires ReferenceDataSeeder to have run first (FK dependencies).
     */
    public function run(): void
    {
        $this->createFamilies();
        $this->createUsers();
        $this->createTribus();
        $this->createSpecialEvents();
        $this->createSondages();
        $this->createPrieres();
        $this->createCampagnesSacraments();
    }

    private function createFamilies(): void
    {
        $classes = Classe::all()->pluck('id')->toArray();
        $villes  = Ville::all()->pluck('id')->toArray();

        if (empty($classes) || empty($villes)) {
            $this->command->warn('Classes ou Villes manquantes — seed de référence requis.');
            return;
        }

        $families = [
            ['nom' => 'Famille Kouassi', 'code_famille' => 'FAM001', 'quartier' => 'Riviera', 'adresse' => 'Lot 123, Rue des Fleurs', 'telephone' => '0701020304', 'email' => 'kouassi.famille@test.local', 'responsable_id' => null, 'classe_id' => $classes[0], 'ville_id' => $villes[0]],
            ['nom' => 'Famille Koné', 'code_famille' => 'FAM002', 'quartier' => 'Angré', 'adresse' => 'Villa 45, Rue des Cocotiers', 'telephone' => '0702030405', 'email' => 'kone.famille@test.local', 'responsable_id' => null, 'classe_id' => $classes[1], 'ville_id' => $villes[1]],
            ['nom' => 'Famille Traoré', 'code_famille' => 'FAM003', 'quartier' => 'Cocody', 'adresse' => 'Cité ADO, Rue 12', 'telephone' => '0703040506', 'email' => 'traore.famille@test.local', 'responsable_id' => null, 'classe_id' => $classes[2], 'ville_id' => $villes[2]],
            ['nom' => 'Famille Ouattara', 'code_famille' => 'FAM004', 'quartier' => 'Yopougon', 'adresse' => 'Quartier Banco, Rue 7', 'telephone' => '0704050607', 'email' => 'ouattara.famille@test.local', 'responsable_id' => null, 'classe_id' => $classes[3], 'ville_id' => $villes[3]],
            ['nom' => 'Famille Diallo', 'code_famille' => 'FAM005', 'quartier' => 'Marcory', 'adresse' => 'Zone 4, Rue Principale', 'telephone' => '0705060708', 'email' => 'diallo.famille@test.local', 'responsable_id' => null, 'classe_id' => $classes[4], 'ville_id' => $villes[4]],
        ];

        $now = now();
        foreach ($families as $f) {
            Family::firstOrCreate(
                ['code_famille' => $f['code_famille']],
                array_merge($f, [
                    'contact_urgence' => 'Contact Urgence',
                    'contact_urgence_tel' => '0700000000',
                    'transfer_status' => null,
                    'transfer_label' => null,
                    'is_modified' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
            );
        }

        $this->command->info('Familles : ' . Family::count() . ' créées.');
    }

    private function createUsers(): void
    {
        $classes = Classe::all()->pluck('id')->toArray();
        $villes  = Ville::all()->pluck('id')->toArray();
        $fonctions = Fonction::all()->pluck('id')->toArray();
        $families = Family::all()->pluck('id')->toArray();

        if (empty($families)) {
            $this->command->warn('Familles manquantes.');
            return;
        }

        $password = Hash::make('password123');
        $now = now();

        // 1. Admin (already created by AdminSeeder, but ensure it exists)
        $admin = User::firstOrCreate(
            ['email' => 'admin@classemetho.local'],
            [
                'identifier' => 'ADMIN001',
                'code_membre' => 'A001',
                'nom' => 'Administrateur',
                'prenom' => 'Admin',
                'password' => $password,
                'role' => 'admin',
                'email_verified_at' => $now,
                'must_change_password' => true,
                'status' => 'active',
                'is_nouveau' => false,
                'is_deceased' => false,
                'hors_communaute' => false,
                'retrait' => false,
                'is_modified' => false,
                'is_deleted' => false,
                'is_family_responsible' => false,
                'family_id_locked' => false,
                'is_secretariat' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        // 2. Pasteurs / Conducteurs / Bureau
        $leaders = [
            ['email' => 'pasteur.jean@test.local', 'identifier' => 'PAS001', 'code_membre' => 'P001', 'nom' => 'Jean', 'prenom' => 'Kouamé', 'role' => 'pasteur', 'classe_id' => $classes[0], 'family_id' => $families[0], 'fonction_id' => $fonctions[array_search('Pasteur Principal', Fonction::pluck('nom', 'id')->toArray())] ?? null, 'is_family_responsible' => true],
            ['email' => 'conducteur.pierre@test.local', 'identifier' => 'COND001', 'code_membre' => 'C001', 'nom' => 'Pierre', 'prenom' => 'Traoré', 'role' => 'conducteur', 'classe_id' => $classes[1], 'family_id' => $families[1], 'fonction_id' => $fonctions[array_search('Conducteur', Fonction::pluck('nom', 'id')->toArray())] ?? null],
            ['email' => 'secretaire.marie@test.local', 'identifier' => 'SEC001', 'code_membre' => 'S001', 'nom' => 'Marie', 'prenom' => 'Koné', 'role' => 'secretariat', 'classe_id' => $classes[2], 'family_id' => $families[2], 'fonction_id' => $fonctions[array_search('Secrétaire', Fonction::pluck('nom', 'id')->toArray())] ?? null, 'is_secretariat' => true],
            ['email' => 'tresorier.paul@test.local', 'identifier' => 'TRES001', 'code_membre' => 'T001', 'nom' => 'Paul', 'prenom' => 'Diallo', 'role' => 'bureau_conducteur', 'classe_id' => $classes[3], 'family_id' => $families[3], 'fonction_id' => $fonctions[array_search('Trésorier', Fonction::pluck('nom', 'id')->toArray())] ?? null],
        ];

        foreach ($leaders as $l) {
            User::firstOrCreate(
                ['email' => $l['email']],
                array_merge($l, [
                    'password' => $password,
                    'email_verified_at' => $now,
                    'must_change_password' => true,
                    'status' => 'active',
                    'genre' => 'M',
                    'date_naissance' => '1975-01-15',
                    'profession' => 'Pasteur / Conducteur',
                    'employment_status' => 'TRAVAILLEUR',
                    'ville_id' => $villes[0],
                    'is_modified' => false,
                    'is_deleted' => false,
                    'family_id_locked' => false,
                    'is_nouveau' => false,
                    'is_deceased' => false,
                    'hors_communaute' => false,
                    'retrait' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
            );
        }

        // 3. Responsables de familles + membres
        $prenomsM = ['Jean', 'Pierre', 'Paul', 'Jacques', 'André', 'Michel', 'François', 'Thomas', 'David', 'Samuel'];
        $prenomsF = ['Marie', 'Anne', 'Catherine', 'Thérèse', 'Élisabeth', 'Marguerite', 'Jeanne', 'Lucie', 'Sophie', 'Claire'];
        $noms = ['Kouassi', 'Koné', 'Traoré', 'Ouattara', 'Diallo', 'Bamba', 'Coulibaly', 'Diabaté', 'Soro', 'Koffi'];

        foreach ($families as $i => $familyId) {
            $family = Family::find($familyId);
            if (! $family) continue;

            // Responsable (homme)
            $respUser = User::firstOrCreate(
                ['email' => "responsable.famille{$i}@test.local"],
                [
                    'identifier' => 'RESP' . str_pad($i+1, 3, '0', STR_PAD_LEFT),
                    'code_membre' => 'R' . str_pad($i+1, 3, '0', STR_PAD_LEFT),
                    'nom' => $noms[$i],
                    'prenom' => $prenomsM[$i],
                    'genre' => 'M',
                    'date_naissance' => '1970-05-15',
                    'lieu_naissance' => 'Abidjan',
                    'password' => $password,
                    'role' => 'responsable_famille',
                    'email_verified_at' => $now,
                    'must_change_password' => true,
                    'status' => 'active',
                    'profession' => 'Commerçant',
                    'employment_status' => 'TRAVAILLEUR',
                    'fonction_id' => $fonctions[array_search('Membre', Fonction::pluck('nom', 'id')->toArray())] ?? null,
                    'classe_id' => $family->classe_id,
                    'ville_id' => $family->ville_id,
                    'family_id' => $familyId,
                    'is_family_responsible' => true,
                    'family_id_locked' => true,
                    'is_modified' => false,
                    'is_deleted' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );

            $family->update(['responsable_id' => $respUser->id]);

            // Conjointe
            User::firstOrCreate(
                ['email' => "conjointe.famille{$i}@test.local"],
                [
                    'identifier' => 'CONJ' . str_pad($i+1, 3, '0', STR_PAD_LEFT),
                    'code_membre' => 'CJ' . str_pad($i+1, 3, '0', STR_PAD_LEFT),
                    'nom' => $noms[$i],
                    'prenom' => $prenomsF[$i],
                    'genre' => 'F',
                    'date_naissance' => '1975-08-20',
                    'lieu_naissance' => 'Abidjan',
                    'password' => $password,
                    'role' => 'membre_famille',
                    'email_verified_at' => $now,
                    'must_change_password' => true,
                    'status' => 'active',
                    'profession' => 'Enseignante',
                    'employment_status' => 'TRAVAILLEUR',
                    'fonction_id' => $fonctions[array_search('Membre', Fonction::pluck('nom', 'id')->toArray())] ?? null,
                    'classe_id' => $family->classe_id,
                    'ville_id' => $family->ville_id,
                    'family_id' => $familyId,
                    'relation' => 'conjointe',
                    'is_family_responsible' => false,
                    'family_id_locked' => true,
                    'is_modified' => false,
                    'is_deleted' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );

            // 2-3 enfants par famille
            for ($j = 0; $j < rand(2, 3); $j++) {
                $isMale = rand(0, 1);
                User::firstOrCreate(
                    ['email' => "enfant{$j}.famille{$i}@test.local"],
                    [
                        'identifier' => 'ENF' . str_pad($i+1, 2, '0', STR_PAD_LEFT) . str_pad($j+1, 2, '0', STR_PAD_LEFT),
                        'code_membre' => 'E' . str_pad($i+1, 2, '0', STR_PAD_LEFT) . str_pad($j+1, 2, '0', STR_PAD_LEFT),
                        'nom' => $noms[$i],
                        'prenom' => $isMale ? $prenomsM[$j] : $prenomsF[$j],
                        'genre' => $isMale ? 'M' : 'F',
                        'date_naissance' => '2005-' . str_pad(rand(1, 12), 2, '0', STR_PAD_LEFT) . '-' . str_pad(rand(1, 28), 2, '0', STR_PAD_LEFT),
                        'lieu_naissance' => 'Abidjan',
                        'password' => $password,
                        'role' => 'membre_famille',
                        'email_verified_at' => $now,
                        'must_change_password' => true,
                        'status' => 'active',
                        'profession' => null,
                        'employment_status' => 'ETUDIANT',
                        'niveau_etude' => 'Lycée',
                        'fonction_id' => $fonctions[array_search('Membre', Fonction::pluck('nom', 'id')->toArray())] ?? null,
                        'classe_id' => $family->classe_id,
                        'ville_id' => $family->ville_id,
                        'family_id' => $familyId,
                        'relation' => 'enfant',
                        'is_family_responsible' => false,
                        'family_id_locked' => true,
                        'is_nouveau' => rand(0, 1) === 1,
                        'nouveau_depuis' => rand(0, 1) === 1 ? now()->subDays(rand(1, 30)) : null,
                        'is_modified' => false,
                        'is_deleted' => false,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }
        }

        $this->command->info('Utilisateurs : ' . User::count() . ' créés.');
    }

    private function createTribus(): void
    {
        $classes = Classe::where('has_tribus', true)->get();
        if ($classes->isEmpty()) {
            // Activer tribus sur quelques classes pour la démo
            Classe::whereIn('nom', ['BETHANIE', 'ISRAEL', 'NOUVELLE JERUSALEM'])->update(['has_tribus' => true]);
            $classes = Classe::where('has_tribus', true)->get();
        }

        $tribuNames = ['Tribu A', 'Tribu B', 'Tribu C', 'Tribu D'];
        $now = now();

        foreach ($classes as $classe) {
            foreach ($tribuNames as $idx => $name) {
                DB::table('tribus')->insertOrIgnore([
                    'classe_id' => $classe->id,
                    'nom' => "{$name} - {$classe->nom}",
                    'description' => "Tribu {$name} de la classe {$classe->nom}",
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Assigner quelques utilisateurs à des tribus
        $tribus = DB::table('tribus')->pluck('id')->toArray();
        $users = User::where('role', 'membre_famille')->whereNotNull('classe_id')->get();

        foreach ($users as $user) {
            $userTribus = DB::table('tribus')->where('classe_id', $user->classe_id)->pluck('id')->toArray();
            if (!empty($userTribus)) {
                $user->update(['tribu_id' => $userTribus[array_rand($userTribus)]]);
            }
        }

        $this->command->info('Tribus : ' . DB::table('tribus')->count() . ' créées.');
    }

    private function createSpecialEvents(): void
    {
        $classes = Classe::all()->pluck('id')->toArray();
        $users   = User::whereIn('role', ['admin', 'pasteur', 'conducteur'])->pluck('id')->toArray();

        if (empty($classes) || empty($users)) return;

        $now = now();
        $events = [
            ['title' => 'Culte du Dimanche', 'start_date' => $now->addDays(2)->toDateString(), 'start_time' => '09:00:00', 'end_time' => '12:00:00', 'lieu' => 'Temple principal', 'class_id' => $classes[0], 'created_by' => $users[0], 'is_parish' => true, 'statut_realisation' => 'planifiee', 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Réunion de prière', 'start_date' => $now->addDays(4)->toDateString(), 'start_time' => '18:30:00', 'end_time' => '20:00:00', 'lieu' => 'Salle de prière', 'class_id' => $classes[1], 'created_by' => $users[1], 'is_parish' => true, 'statut_realisation' => 'planifiee', 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Formation conducteurs', 'start_date' => $now->addDays(7)->toDateString(), 'start_time' => '14:00:00', 'end_time' => '17:00:00', 'lieu' => 'Salle de formation', 'class_id' => $classes[2], 'created_by' => $users[0], 'is_parish' => false, 'statut_realisation' => 'planifiee', 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Fête de la jeunesse', 'start_date' => $now->addDays(14)->toDateString(), 'start_time' => '10:00:00', 'end_time' => '18:00:00', 'lieu' => 'Esplanade', 'class_id' => $classes[3], 'created_by' => $users[1], 'is_parish' => true, 'statut_realisation' => 'planifiee', 'created_at' => $now, 'updated_at' => $now],
        ];

        DB::table('special_events')->insertOrIgnore($events);
        $this->command->info('Événements : ' . DB::table('special_events')->count() . ' créés.');
    }

    private function createSondages(): void
    {
        $classes = Classe::all()->pluck('id')->toArray();
        $users   = User::whereIn('role', ['admin', 'pasteur', 'conducteur', 'secretariat'])->pluck('id')->toArray();

        if (empty($classes) || empty($users)) return;

        $now = now();
        $sondages = [
            ['code' => 'SND001', 'public_token' => Str::random(32), 'titre' => 'Satisfaction culte', 'description' => 'Évaluation du culte dominical', 'objectif' => 'Améliorer l\'expérience du culte', 'audience' => 'Tous les membres', 'date_echeance' => $now->addDays(7), 'anonymat' => true, 'diffusion' => 'Lien partage', 'statut' => 'publie', 'classe_id' => $classes[0], 'created_by' => $users[0], 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'SND002', 'public_token' => Str::random(32), 'titre' => 'Besoin formation', 'description' => 'Identifier les besoins de formation', 'objectif' => 'Planifier les formations 2025', 'audience' => 'Conducteurs et moniteurs', 'date_echeance' => $now->addDays(14), 'anonymat' => false, 'diffusion' => 'Lien partage', 'statut' => 'publie', 'classe_id' => $classes[1], 'created_by' => $users[1], 'created_at' => $now, 'updated_at' => $now],
        ];

        DB::table('sondages')->insertOrIgnore($sondages);
        $this->command->info('Sondages : ' . DB::table('sondages')->count() . ' créés.');
    }

    private function createPrieres(): void
    {
        $users = User::all()->pluck('id')->toArray();
        $classes = Classe::all()->pluck('id')->toArray();

        if (empty($users) || empty($classes)) return;

        $now = now();
        $prieres = [
            ['sujet' => 'Pour la santé', 'demande' => 'Seigneur, nous te prions pour la guérison des malades de notre communauté...', 'role_soumission' => 'membre', 'est_anonyme' => false, 'statut' => 'publiee', 'user_id' => $users[0], 'classe_id' => $classes[0], 'created_at' => $now, 'updated_at' => $now],
            ['sujet' => 'Pour la famille', 'demande' => 'Père, bénis nos foyers et garde-les unis dans l\'amour et la paix...', 'role_soumission' => 'membre', 'est_anonyme' => false, 'statut' => 'publiee', 'user_id' => $users[1], 'classe_id' => $classes[1], 'created_at' => $now, 'updated_at' => $now],
            ['sujet' => 'Pour le travail', 'demande' => 'Donne-nous la force et la sagesse dans notre travail quotidien...', 'role_soumission' => 'membre', 'est_anonyme' => true, 'statut' => 'nouvelle', 'user_id' => $users[2], 'classe_id' => $classes[2], 'created_at' => $now, 'updated_at' => $now],
        ];

        DB::table('prieres')->insertOrIgnore($prieres);
        $this->command->info('Prières : ' . DB::table('prieres')->count() . ' créées.');
    }

    private function createCampagnesSacraments(): void
    {
        $users = User::whereIn('role', ['admin', 'pasteur'])->pluck('id')->toArray();

        if (empty($users)) return;

        $now = now();
        $year = (int) $now->format('Y');
        DB::table('campagnes_sacrements')->insertOrIgnore([
            ['annee' => $year, 'titre' => 'Campagne Baptême ' . $year, 'date_ouverture' => $now->subDays(30), 'date_fermeture' => $now->addDays(60), 'statut' => 'ouverte', 'created_by' => $users[0], 'created_at' => $now, 'updated_at' => $now],
            ['annee' => $year, 'titre' => 'Campagne Mariage ' . $year, 'date_ouverture' => $now->subDays(15), 'date_fermeture' => $now->addDays(90), 'statut' => 'ouverte', 'created_by' => $users[0], 'created_at' => $now, 'updated_at' => $now],
        ]);

        $this->command->info('Campagnes sacrements : ' . DB::table('campagnes_sacrements')->count() . ' créées.');
    }
}