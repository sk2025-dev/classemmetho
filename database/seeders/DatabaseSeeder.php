<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Variables d'environnement (.env) :
     * - SEED_REFERENCE_DATA=true  : villes, classes, fonctions (défaut: true en local)
     * - SEED_DEMO_DATA=true       : utilisateurs, familles, données de test (défaut: false)
     * - SEED_ADMIN=true           : créér l'admin par défaut (défaut: true)
     */
    public function run(): void
    {
        $isLocal = app()->environment('local');

        $seedReference = filter_var(env('SEED_REFERENCE_DATA', $isLocal), FILTER_VALIDATE_BOOL);
        $seedDemo      = filter_var(env('SEED_DEMO_DATA', false), FILTER_VALIDATE_BOOL);
        $seedAdmin     = filter_var(env('SEED_ADMIN', $isLocal), FILTER_VALIDATE_BOOL);

        if ($seedReference) {
            $this->call(ReferenceDataSeeder::class);
            $this->command->info('✅ Données de référence seedées (villes, classes, fonctions).');
        }

        if ($seedAdmin) {
            $this->call(AdminSeeder::class);
            $this->command->info('✅ Admin créé.');
        }

        if ($seedDemo) {
            $this->call(DemoDataSeeder::class);
            $this->command->info('✅ Données de démo seedées.');
        }

        if (! $seedReference && ! $seedDemo && ! $seedAdmin) {
            $this->command->warn('Aucun seeder exécuté. Activez SEED_REFERENCE_DATA, SEED_DEMO_DATA ou SEED_ADMIN dans .env');
        }
    }
}