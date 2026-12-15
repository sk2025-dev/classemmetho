<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Models\User;
use App\Models\Family;
use App\Models\Classe;
use App\Models\Fonction;
use App\Models\Ville;

class ParoisseAccountsSeeder extends Seeder
{
    public function run(): void
    {
        // SÉCURITÉ : Ne pas créer de comptes de test avec mot de passe fixe hors environnement local
        if (!app()->environment('local')) {
            $this->command->error('🚫 ERREUR : La création de comptes de test avec mot de passe fixe est interdite hors environnement local.');
            return;
        }

        $password = Hash::make('11111');
        $classes = Classe::pluck('id')->toArray();
        $villes = Ville::pluck('id')->toArray();
        $fonctions = Fonction::pluck('id')->toArray();

        // 1. Créer les familles et leurs membres
        $this->createFamiliesAndMembers($password, $classes, $villes);

        // 2. Créer les comptes administratifs
        $this->createAdminAccounts($password, $classes, $villes, $fonctions);
    }

    private function createAdminAccounts(string $password, array $classes, array $villes, array $fonctions): void
    {
        // Familles regroupées par classe (ordre de création) : un compte staff est
        // rattaché à une famille de SA classe, sinon family.classe_id ≠ user.classe_id.
        $famillesParClasse = Family::orderBy('id')
            ->get(['id', 'classe_id'])
            ->groupBy('classe_id')
            ->map(fn ($groupe) => $groupe->pluck('id')->all());

        $familleDeClasse = function ($classeId, int $rang) use ($famillesParClasse) {
            $ids = $famillesParClasse->get($classeId, []);

            return $ids[$rang] ?? ($ids[0] ?? null);
        };

        $accounts = [
            ['email' => 'admin@paroisse.ci', 'role' => 'admin', 'nom' => 'Admin', 'prenom' => 'Paroisse', 'classe_id' => null, 'family_id' => null],
            ['email' => 'pasteur@paroisse.ci', 'role' => 'pasteur', 'nom' => 'Pasteur', 'prenom' => 'Principal', 'classe_id' => $classes[0], 'family_id' => $familleDeClasse($classes[0], 0), 'is_family_responsible' => true],
            ['email' => 'pasteur.adjoint@paroisse.ci', 'role' => 'pasteur', 'nom' => 'Pasteur', 'prenom' => 'Adjoint', 'classe_id' => $classes[1], 'family_id' => $familleDeClasse($classes[1], 0), 'is_family_responsible' => true],
            ['email' => 'bureau.conducteur@paroisse.ci', 'role' => 'bureau_conducteur', 'nom' => 'Bureau', 'prenom' => 'Conducteur', 'classe_id' => $classes[0], 'family_id' => $familleDeClasse($classes[0], 1), 'fonction_id' => $fonctions[0], 'is_president_conducteurs' => false],
            ['email' => 'bureau.conducteur2@paroisse.ci', 'role' => 'bureau_conducteur', 'nom' => 'Bureau', 'prenom' => 'Conducteur2', 'classe_id' => $classes[1], 'family_id' => $familleDeClasse($classes[1], 1), 'fonction_id' => $fonctions[0], 'is_president_conducteurs' => false],
            ['email' => 'conducteur1@paroisse.ci', 'role' => 'conducteur', 'nom' => 'Conducteur', 'prenom' => 'Un', 'classe_id' => $classes[0], 'family_id' => $familleDeClasse($classes[0], 2), 'fonction_id' => $fonctions[1]],
            ['email' => 'conducteur2@paroisse.ci', 'role' => 'conducteur', 'nom' => 'Conducteur', 'prenom' => 'Deux', 'classe_id' => $classes[1], 'family_id' => $familleDeClasse($classes[1], 2), 'fonction_id' => $fonctions[1]],
            ['email' => 'conducteur3@paroisse.ci', 'role' => 'conducteur', 'nom' => 'Conducteur', 'prenom' => 'Trois', 'classe_id' => $classes[2], 'family_id' => $familleDeClasse($classes[2], 0), 'fonction_id' => $fonctions[1]],
            ['email' => 'tresorier@paroisse.ci', 'role' => 'tresorier', 'nom' => 'Tresorier', 'prenom' => 'Paroisse', 'classe_id' => $classes[0], 'family_id' => $familleDeClasse($classes[0], 3), 'fonction_id' => $fonctions[2]],
        ];

        // Chaque classe doit avoir au moins un conducteur (colonne + KPI de l'onglet Classe)
        $conducteursSupplementaires = [3 => 'Quatre', 4 => 'Cinq'];
        foreach ($conducteursSupplementaires as $rangClasse => $prenom) {
            if (!isset($classes[$rangClasse])) {
                continue;
            }

            $accounts[] = [
                'email' => 'conducteur' . ($rangClasse + 1) . '@paroisse.ci',
                'role' => 'conducteur',
                'nom' => 'Conducteur',
                'prenom' => $prenom,
                'classe_id' => $classes[$rangClasse],
                'family_id' => $familleDeClasse($classes[$rangClasse], 0),
                'fonction_id' => $fonctions[1],
            ];
        }

        foreach ($accounts as $a) {
            $familyId = $a['family_id'] ?? null;
            $classeId = $a['classe_id'] ?? null;

            // Si pas de famille, trouver une famille de la classe
            if (!$familyId && $classeId) {
                $familyId = Family::where('classe_id', $classeId)->first()?->id;
            }

            // Générer code_membre déterministe basé sur l'email
            $codeMembre = 'A' . str_pad(substr(crc32($a['email']), 0, 4), 4, '0', STR_PAD_LEFT);

            User::firstOrCreate(
                ['email' => $a['email']],
                array_merge($a, [
                    'identifier' => 'USER' . strtoupper(substr(md5($a['email']), 0, 8)),
                    'code_membre' => $codeMembre,
                    'password' => $password,
                    'email_verified_at' => now(),
                    'status' => 'active',
                    'ville_id' => $villes[0] ?? null,
                    'is_nouveau' => false,
                    'is_deceased' => false,
                    'is_modified' => false,
                    'is_deleted' => false,
                    'family_id_locked' => false,
                    'family_id' => $familyId,
                    'classe_id' => $classeId,
                    'genre' => $a['role'] === 'admin' ? null : ($a['role'] === 'pasteur' || $a['role'] === 'bureau_conducteur' || $a['role'] === 'conducteur' || $a['role'] === 'tresorier' ? 'M' : 'F'),
                    'date_naissance' => $a['role'] === 'admin' ? null : '1975-01-15',
                    'telephone' => $a['role'] === 'admin' ? null : '+225 0700000000',
                    'profession' => $a['role'] === 'admin' ? null : 'Fonctionnaire',
                    'employment_status' => $a['role'] === 'admin' ? null : 'TRAVAILLEUR',
                ])
            );
        }
    }

    private function createFamiliesAndMembers(string $password, array $classes, array $villes): void
    {
        $noms = ['Kouassi', 'Koné', 'Traoré', 'Ouattara', 'Diallo', 'Bamba', 'Coulibaly', 'Diabaté', 'Soro', 'Koffi', 'Yao', 'N\'Guessan', 'Amani', 'Kacou', 'Dosso', 'Sangaré', 'Touré', 'Bakayoko', 'Camara', 'Fofana'];
        $prenomsM = ['Jean', 'Pierre', 'Paul', 'Jacques', 'André', 'Michel', 'François', 'Thomas', 'David', 'Samuel'];
        $prenomsF = ['Marie', 'Anne', 'Catherine', 'Thérèse', 'Élisabeth', 'Marguerite', 'Jeanne', 'Lucie', 'Sophie', 'Claire'];

        for ($i = 0; $i < count($noms); $i++) {
            $family = Family::firstOrCreate(
                ['code_famille' => 'FAM' . str_pad($i + 1, 3, '0', STR_PAD_LEFT)],
                [
                    'nom' => 'Famille ' . $noms[$i],
                    'classe_id' => $classes[$i % count($classes)],
                    'ville_id' => $villes[0],
                    'telephone' => '+225 07' . str_pad($i + 1, 2, '0', STR_PAD_LEFT) . '00' . str_pad(rand(1000, 9999), 4, '0', STR_PAD_LEFT),
                    'contact_urgence' => 'Contact Urgence',
                    'contact_urgence_tel' => '0700000000',
                ]
            );

            // Responsable
            $resp = User::firstOrCreate(
                ['email' => "responsable.famille{$i}@paroisse.ci"],
                [
                    'identifier' => 'RESP' . str_pad($i + 1, 3, '0', STR_PAD_LEFT),
                    'code_membre' => 'R' . str_pad($i + 1, 3, '0', STR_PAD_LEFT),
                    'nom' => $noms[$i],
                    'prenom' => $prenomsM[$i % count($prenomsM)],
                    'genre' => 'M',
                    'date_naissance' => '1970-05-15',
                    'password' => $password,
                    'role' => 'responsable_famille',
                    'is_family_responsible' => true,
                    'family_id' => $family->id,
                    'classe_id' => $family->classe_id,
                    'ville_id' => $villes[0],
                    'email_verified_at' => now(),
                    'status' => 'active',
                    'is_modified' => false,
                    'is_deleted' => false,
                    'family_id_locked' => true,
                    'profession' => 'Commerçant',
                    'employment_status' => 'TRAVAILLEUR',
                ]
            );
            $family->update(['responsable_id' => $resp->id]);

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
                    'password' => $password,
                    'role' => 'membre_famille',
                    'family_id' => $family->id,
                    'classe_id' => $family->classe_id,
                    'ville_id' => $villes[0],
                    'relation' => 'conjointe',
                    'email_verified_at' => now(),
                    'status' => 'active',
                    'family_id_locked' => true,
                    'profession' => 'Enseignante',
                    'employment_status' => 'TRAVAILLEUR',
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
                        'password' => $password,
                        'role' => 'membre_famille',
                        'family_id' => $family->id,
                        'classe_id' => $family->classe_id,
                        'ville_id' => $villes[0],
                        'relation' => 'enfant',
                        'email_verified_at' => now(),
                        'status' => 'active',
                        'family_id_locked' => true,
                        'employment_status' => 'ETUDIANT',
                        'niveau_etude' => 'Lycée',
                    ]
                );
            }
        }

        $this->command->info('Familles et membres : créés avec mot de passe 11111.');
    }
}