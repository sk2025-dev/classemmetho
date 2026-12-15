<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // SÉCURITÉ : Ne pas créer d'admin avec mot de passe fixe en production
        if (!app()->environment('local')) {
            $this->command->error('🚫 ERREUR : La création d\'un compte admin avec mot de passe fixe est interdite hors environnement local.');
            $this->command->error('Créez l\'admin via une commande artisan dédiée avec mot de passe aléatoire.');
            return;
        }

        // Créer l'admin par défaut - le cast 'hashed' sur User::$casts hache automatiquement
        $admin = User::updateOrCreate(
            ['email' => 'admin@classemetho.local'],
            [
                'identifier' => 'ADMIN001',
                'code_membre' => 'A001',
                'nom' => 'Administrateur',
                'prenom' => 'Admin',
                'password' => 'admin123',
                'role' => 'admin',
                'email_verified_at' => now(),
                'must_change_password' => true,
                'is_president_conducteurs' => false,
            ]
        );

        $this->command->info("Admin créé/mis à jour:");
        $this->command->info("  Identifiant: ADMIN001");
        $this->command->info("  Email: admin@classemetho.local");
        $this->command->info("  Mot de passe initial: admin123");
        $this->command->info("  ⚠️  Changez le mot de passe lors de la première connexion!");
    }
}
