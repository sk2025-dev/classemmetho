<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Family;
use App\Models\Classe;
use App\Models\ActeLiturgique;
use App\Models\ListeSacrement;
use App\Models\Paiement;
use App\Models\Sondage;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Variables d'environnement (.env) :
     * - SEED_REFERENCE_DATA=true  : villes, classes, fonctions (défaut: true en local)
     * - SEED_DEMO_DATA=true       : utilisateurs, familles, données de test (défaut: false)
     * - SEED_ADMIN=true           : créer l'admin par défaut (défaut: true)
     */
    public function run(): void
    {
        $isLocal = app()->environment('local');

        $seedReference = filter_var(env('SEED_REFERENCE_DATA', $isLocal), FILTER_VALIDATE_BOOL);
        $seedDemo      = filter_var(env('SEED_DEMO_DATA', false), FILTER_VALIDATE_BOOL);
        $seedAdmin     = filter_var(env('SEED_ADMIN', $isLocal), FILTER_VALIDATE_BOOL);

        if ($seedReference) {
            $this->call(ParoisseReferenceSeeder::class);
            $this->command->info('✅ Données de référence seedées (villes, classes, fonctions).');
        }

        if ($seedAdmin) {
            $this->call(AdminSeeder::class);
            $this->command->info('✅ Admin créé.');
        }

        if ($seedDemo) {
            // SÉCURITÉ : Les seeders de démo ne doivent JAMAIS tourner en production
            if (!$isLocal) {
                $this->command->error('🚫 ERREUR : Les seeders de démonstration sont interdits en environnement non-local (production/staging).');
                $this->command->error('Pour des raisons de sécurité, SEED_DEMO_DATA doit rester à false hors environnement local.');
                $this->command->warn('Si vous souhaitez vraiment exécuter les seeders de démo, utilisez un environnement local.');
                return;
            }

            $this->call(ParoisseAccountsSeeder::class);
            $this->call(ParoisseLiturgieSeeder::class);
            $this->call(ParoisseSacrementSeeder::class);
            $this->call(ParoisseFinanceSeeder::class);
            $this->call(ParoisseSondageSeeder::class);
            $this->call(ParoissePresenceSeeder::class);
            $this->call(ParoisseProgrammeSeeder::class);
            $this->call(ParoissePriereEchangeSeeder::class);
            $this->call(ParoisseTransfertSeeder::class);
            $this->command->info('✅ Données de démo seedées.');
        }

        if (! $seedReference && ! $seedDemo && ! $seedAdmin) {
            $this->command->warn('Aucun seeder exécuté. Activez SEED_REFERENCE_DATA, SEED_DEMO_DATA ou SEED_ADMIN dans .env');
        }

        // Afficher le tableau récapitulatif
        $this->afficherRecapitulatif();
    }

    private function afficherRecapitulatif(): void
    {
        $this->command->info('');
        $this->command->info('═══════════════════════════════════════════════════════════════════════════════');
        $this->command->info('                    📊 RÉCAPITULATIF DES DONNÉES DE DÉMONSTRATION                    ');
        $this->command->info('═══════════════════════════════════════════════════════════════════════════════');
        $this->command->info('');

        // Volumes
        $this->command->info('📈 VOLUMES DE DONNÉES :');
        $this->command->info('   • Familles : ' . Family::count());
        $this->command->info('   • Utilisateurs : ' . User::count());
        $this->command->info('   • Classes : ' . Classe::count());
        $this->command->info('   • Actes liturgiques : ' . ActeLiturgique::count());
        $this->command->info('   • Listes sacrements : ' . ListeSacrement::count());
        $this->command->info('   • Paiements : ' . Paiement::count());
        $this->command->info('   • Sondages : ' . Sondage::count());
        $this->command->info('');

        // Comptes de test par rôle
        $comptes = [
            ['email' => 'admin@paroisse.ci', 'role' => 'Administrateur'],
            ['email' => 'pasteur@paroisse.ci', 'role' => 'Pasteur Principal'],
            ['email' => 'pasteur.adjoint@paroisse.ci', 'role' => 'Pasteur Adjoint'],
            ['email' => 'bureau.conducteur@paroisse.ci', 'role' => 'Bureau Conducteur'],
            ['email' => 'bureau.conducteur2@paroisse.ci', 'role' => 'Bureau Conducteur 2'],
            ['email' => 'conducteur1@paroisse.ci', 'role' => 'Conducteur Classe 1'],
            ['email' => 'conducteur2@paroisse.ci', 'role' => 'Conducteur Classe 2'],
            ['email' => 'conducteur3@paroisse.ci', 'role' => 'Conducteur Classe 3'],
            ['email' => 'conducteur4@paroisse.ci', 'role' => 'Conducteur Classe 4'],
            ['email' => 'conducteur5@paroisse.ci', 'role' => 'Conducteur Classe 5'],
            ['email' => 'tresorier@paroisse.ci', 'role' => 'Trésorier'],
        ];

        $this->command->info('👤 COMPTES DE TEST (mot de passe : 11111) :');
        $this->command->info('');

        $headers = ['Email', 'Rôle', 'Mot de passe'];
        $rows = [];

        foreach ($comptes as $c) {
            $rows[] = [$c['email'], $c['role'], '11111'];
        }

        // Ajouter quelques comptes membres
        $membres = User::where('role', 'responsable_famille')->limit(5)->get();
        foreach ($membres as $m) {
            $rows[] = [$m->email, 'Responsable Famille', '11111'];
        }

        $this->command->table($headers, $rows);

        $this->command->info('');
        $this->command->info('═══════════════════════════════════════════════════════════════════════════════');
        $this->command->info('                         ✅ SEED TERMINÉ AVEC SUCCÈS ✅                          ');
        $this->command->info('═══════════════════════════════════════════════════════════════════════════════');
    }
}