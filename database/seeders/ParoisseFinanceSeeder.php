<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Campagne;
use App\Models\Cotisation;
use App\Models\Paiement;
use App\Models\User;
use App\Models\Family;
use App\Models\Classe;
use App\Models\FimecoSouscription;

class ParoisseFinanceSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::pluck('id')->toArray();
        $families = Family::pluck('id')->toArray();
        $classes = Classe::pluck('id')->toArray();

        if (empty($users) || empty($families) || empty($classes)) {
            $this->command->warn('Données de référence manquantes pour ParoisseFinanceSeeder.');
            return;
        }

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
        $paymentStatuses = ['PAYE', 'ECHEC', 'ANNULE', 'EXPIRE', 'EN_ATTENTE'];
        $modes = ['MOBILE_MONEY', 'ESPECES', 'VIREMENT'];
        $providers = ['wave', 'orange', 'mtn'];

        $cotisation = Cotisation::first();

        for ($i = 0; $i < 60; $i++) {
            Paiement::firstOrCreate(
                ['reference_recu' => 'REC-' . strtoupper(uniqid())],
                [
                    'family_id' => $families[array_rand($families)],
                    'user_id' => $users[array_rand($users)],
                    'cotisation_id' => $cotisation->id,
                    'montant' => round($montants[array_rand($montants)] / rand(1, 4), 0),
                    'year' => now()->year,
                    'mode_paiement' => $modes[array_rand($modes)],
                    'provider' => $providers[array_rand($providers)],
                    'date_paiement' => now()->subDays(rand(1, 180)),
                    'statut' => $statuts[array_rand($statuts)],
                    'payment_status' => $paymentStatuses[array_rand($paymentStatuses)],
                ]
            );
        }

        $this->command->info('Finances : ' . Campagne::count() . ' campagnes, ' . Cotisation::count() . ' cotisations, ' . Paiement::count() . ' paiements, ' . FimecoSouscription::count() . ' souscriptions.');
    }
}