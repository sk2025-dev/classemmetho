<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class GenerateRoleTestReport extends Command
{
    protected $signature = 'test:roles {--report : Générer le rapport Markdown} {--run : Exécuter les tests avant le rapport} {--role= : Rôle spécifique à tester}';

    protected $description = 'Exécute les tests de rôles et génère un rapport de sécurité structuré';

    protected array $manualOptions = [];

    public function setOptions(array $options): void
    {
        $this->manualOptions = $options;
    }

    public function handle(): int
    {
        $runTests = $this->manualOptions['run'] ?? $this->option('run');
        $generateReport = $this->manualOptions['report'] ?? $this->option('report');
        $specificRole = $this->manualOptions['role'] ?? $this->option('role');

        if ($runTests) {
            $this->info('Exécution des tests de rôles...');
            $this->runRoleTests($specificRole);
        }

        if ($generateReport) {
            $this->info('Génération du rapport...');
            $this->generateReport($specificRole);
        }

        if (!$runTests && !$generateReport) {
            $this->error('Utilisez --run pour exécuter les tests et --report pour générer le rapport');
            $this->info('Exemple: php artisan test:roles --run --report');
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    protected function runRoleTests(?string $specificRole = null): void
    {
        $roles = $specificRole ? [$specificRole] : [
            'admin',
            'pasteur',
            'responsable_famille',
            'conducteur',
            'membre_famille',
            'president_conducteurs',
            'secretariat',
            'fimeco_responsable',
            'fimeco_point_focal',
            'tresorier',
        ];

        foreach ($roles as $role) {
            $this->info("Test du rôle: {$role}");

            $testClass = $this->getTestClassName($role);
            $testPath = "tests/Feature/Roles/{$testClass}.php";

            if (!file_exists(base_path($testPath))) {
                $this->warn("Test non trouvé pour {$role}: {$testPath}");
                continue;
            }

            $process = new Process([
                'php', 'vendor/bin/pest',
                $testPath,
                '--no-coverage',
            ]);
            $process->setWorkingDirectory(base_path());
            $process->setTimeout(300);
            $process->run();

            if ($process->isSuccessful()) {
                $this->line("  <fg=green>✓</> {$role} - Tests réussis");
            } else {
                $this->line("  <fg=red>✗</> {$role} - Échecs détectés");
                $this->line("  " . $process->getErrorOutput());
            }
        }
    }

    protected function generateReport(?string $specificRole = null): void
    {
        $roles = $specificRole ? [$specificRole] : [
            'admin',
            'pasteur',
            'responsable_famille',
            'conducteur',
            'membre_famille',
            'president_conducteurs',
            'secretariat',
            'fimeco_responsable',
            'fimeco_point_focal',
            'tresorier',
        ];

        $report = "# Rapport de Tests de Sécurité par Rôle\n\n";
        $report .= "**Généré le** : " . now()->format('Y-m-d H:i:s') . "\n";
        $report .= "**Projet** : classemmetho\n";
        $report .= "**Version Laravel** : " . app()->version() . "\n\n";

        $report .= "## Résumé Exécutif\n\n";
        $report .= "Ce rapport présente les résultats des tests d'autorisation pour les 10 rôles identifiés dans l'application.\n";
        $report .= "Chaque rôle a été testé pour :\n";
        $report .= "- ✅ Accès aux fonctionnalités assignées (tests positifs)\n";
        $report .= "- ❌ Tentatives d'accès non autorisé aux autres rôles (tests négatifs)\n";
        $report .= "- 🔒 Tests de sécurité (manipulation ID, fuites API, URLs directes)\n\n";

        $report .= "---\n\n";

        foreach ($roles as $role) {
            $testClass = $this->getTestClassName($role);
            $testPath = "tests/Feature/Roles/{$testClass}.php";

            if (!file_exists(base_path($testPath))) {
                $report .= "## {$role}\n\n";
                $report .= "*Test non implémenté*\n\n";
                $report .= "---\n\n";
                continue;
            }

            // Exécuter les tests et capturer la sortie pour le rapport
            $process = new Process([
                'php', 'vendor/bin/pest',
                $testPath,
                '--no-coverage',
            ]);
            $process->setWorkingDirectory(base_path());
            $process->setTimeout(300);
            $process->run();

            $output = $process->getOutput();
            $passed = substr_count($output, '✓');
            $failed = substr_count($output, '✗');
            $skipped = substr_count($output, '○');

            $report .= "## " . ucfirst(str_replace('_', ' ', $role)) . "\n\n";
            $report .= "| Métrique | Valeur |\n";
            $report .= "|----------|--------|\n";
            $report .= "| Tests réussis | {$passed} |\n";
            $report .= "| Tests échoués | {$failed} |\n";
            $report .= "| Tests ignorés | {$skipped} |\n";
            $report .= "| Statut global | " . ($failed === 0 ? '✅ PASS' : '❌ FAIL') . " |\n\n";

            // Extraire les détails des tests depuis la sortie
            if (preg_match_all('/✓\s+(.+)/', $output, $matches)) {
                $report .= "### Tests réussis\n\n";
                foreach ($matches[1] as $test) {
                    $report .= "- ✅ {$test}\n";
                }
                $report .= "\n";
            }

            if (preg_match_all('/✗\s+(.+)/', $output, $matches)) {
                $report .= "### Tests échoués\n\n";
                foreach ($matches[1] as $test) {
                    $report .= "- ❌ {$test}\n";
                }
                $report .= "\n";
            }

            $report .= "---\n\n";
        }

        // Recommandations globales
        $report .= "## Recommandations Globales\n\n";
        $report .= "### Corrections Prioritaires (Critical)\n";
        $report .= "1. **Vérifier les middlewares sur toutes les routes POST/PUT/DELETE** financières\n";
        $report .= "2. **Implémenter des policies/gates** sur les modèles sensibles (User, Family, ActeLiturgique)\n";
        $report .= "3. **Tester les routes avec paramètres** via fixtures dédiées\n\n";

        $report .= "### Améliorations de Sécurité\n";
        $report .= "1. Auditer tous les endpoints API `/api/*` pour fuites de données\n";
        $report .= "2. Renforcer la validation des IDs dans les contrôleurs (existence, autorisation)\n";
        $report .= "3. Ajouter rate-limiting sur endpoints d'authentification et paiements\n";
        $report .= "4. Implémenter des logs d'audit pour les actions sensibles\n\n";

        $report .= "### Optimisations\n";
        $report .= "1. Cacher les réponses des routes lecture-seule (programmes, annuaire)\n";
        $report .= "2. Utiliser Eager Loading pour éviter les requêtes N+1 dans les contrôleurs\n";
        $report .= "3. Standardiser les réponses d'erreur (format JSON uniforme)\n\n";

        // Sauvegarder le rapport
        $timestamp = now()->format('Y-m-d_H-i-s');
        $filename = "role-security-report-{$timestamp}.md";
        $path = storage_path("app/reports/{$filename}");

        File::ensureDirectoryExists(dirname($path));
        File::put($path, $report);

        $this->info("Rapport généré : {$path}");
        $this->line("Taille : " . number_format(strlen($report) / 1024, 1) . " KB");
    }

    protected function getTestClassName(string $role): string
    {
        $map = [
            'admin' => 'AdminTest',
            'pasteur' => 'PasteurTest',
            'responsable_famille' => 'ResponsableFamilleTest',
            'conducteur' => 'ConducteurTest',
            'membre_famille' => 'MembreFamilleTest',
            'president_conducteurs' => 'PresidentConducteursTest',
            'secretariat' => 'SecretariatTest',
            'fimeco_responsable' => 'FimecoResponsableTest',
            'fimeco_point_focal' => 'FimecoPointFocalTest',
            'tresorier' => 'TresorierTest',
        ];

        return $map[$role] ?? ucfirst($role) . 'Test';
    }
}