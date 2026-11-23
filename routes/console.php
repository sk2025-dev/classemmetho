<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('test:roles {--run : Exécuter les tests} {--report : Générer le rapport} {--role= : Rôle spécifique}', function (bool $run = false, bool $report = false, string $role = '') {
    $roles = $role ? [$role] : [
        'admin', 'pasteur', 'responsable_famille', 'conducteur',
        'membre_famille', 'president_conducteurs', 'secretariat',
        'fimeco_responsable', 'fimeco_point_focal', 'tresorier',
    ];

    $generateReportContent = function (array $roles): string {
        $report = "# Rapport de Tests de Sécurité par Rôle\n\n";
        $report .= "**Généré le** : " . now()->format('Y-m-d H:i:s') . "\n";
        $report .= "**Projet** : classemmetho\n\n";
        $report .= "## Résumé Exécutif\n\n";
        $report .= "Ce rapport présente les résultats des tests d'autorisation pour les " . count($roles) . " rôles identifiés.\n\n---\n\n";

        foreach ($roles as $r) {
            $testClass = ucfirst(str_replace('_', '', $r)) . 'Test';
            $testPath = "tests/Feature/Roles/{$testClass}.php";

            $report .= "## " . ucfirst(str_replace('_', ' ', $r)) . "\n\n";

            if (!file_exists(base_path($testPath))) {
                $report .= "*Test non implémenté*\n\n---\n\n";
                continue;
            }

            $process = new Process([
                'php', 'vendor/bin/pest', $testPath, '--no-coverage',
            ]);
            $process->setWorkingDirectory(base_path());
            $process->setTimeout(300);
            $process->run();

            $output = $process->getOutput();
            $passed = substr_count($output, '✓');
            $failed = substr_count($output, '✗');
            $skipped = substr_count($output, '○');

            $report .= "| Métrique | Valeur |\n|----------|--------|\n";
            $report .= "| Tests réussis | {$passed} |\n| Tests échoués | {$failed} |\n| Tests ignorés | {$skipped} |\n";
            $report .= "| Statut global | " . ($failed === 0 ? '✅ PASS' : '❌ FAIL') . " |\n\n---\n\n";
        }

        $report .= "## Recommandations Globales\n\n### Corrections Prioritaires (Critical)\n";
        $report .= "1. Vérifier les middlewares sur toutes les routes POST/PUT/DELETE financières\n";
        $report .= "2. Implémenter des policies/gates sur les modèles sensibles (User, Family, ActeLiturgique)\n";
        $report .= "3. Tester les routes avec paramètres via fixtures dédiées\n\n";

        $report .= "### Améliorations de Sécurité\n";
        $report .= "1. Auditer tous les endpoints API `/api/*` pour fuites de données\n";
        $report .= "2. Renforcer la validation des IDs dans les contrôleurs\n";
        $report .= "3. Ajouter rate-limiting sur endpoints d'authentification et paiements\n";
        $report .= "4. Implémenter des logs d'audit pour les actions sensibles\n\n";

        return $report;
    };

    if ($run) {
        $this->info('Exécution des tests de rôles...');
        foreach ($roles as $r) {
            $this->info("Test du rôle: {$r}");
            $testClass = ucfirst(str_replace('_', '', $r)) . 'Test';
            $testPath = "tests/Feature/Roles/{$testClass}.php";

            if (!file_exists(base_path($testPath))) {
                $this->warn("Test non trouvé pour {$r}: {$testPath}");
                continue;
            }

            $process = new Process([
                'php', 'vendor/bin/pest', $testPath, '--no-coverage',
            ]);
            $process->setWorkingDirectory(base_path());
            $process->setTimeout(300);
            $process->run();

            if ($process->isSuccessful()) {
                $this->line("  <fg=green>✓</> {$r} - Tests réussis");
            } else {
                $this->line("  <fg=red>✗</> {$r} - Échecs détectés");
            }
        }
    }

    if ($report) {
        $this->info('Génération du rapport...');
        $reportContent = $generateReportContent($roles);
        $timestamp = now()->format('Y-m-d_H-i-s');
        $filename = "role-security-report-{$timestamp}.md";
        $path = storage_path("app/reports/{$filename}");
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $reportContent);
        $this->info("Rapport généré : {$path}");
    }

    if (!$run && !$report) {
        $this->error('Utilisez --run pour exécuter les tests et --report pour générer le rapport');
        $this->info('Exemple: php artisan test:roles --run --report');
        return 1;
    }

    return 0;
})->purpose('Exécuter les tests de rôles et générer un rapport de sécurité');
