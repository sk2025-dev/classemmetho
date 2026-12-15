<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use App\Models\Family;
use App\Models\Classe;
use App\Models\Tribu;
use App\Models\TribuTransfertDemande;

class ParoisseTransfertSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::pluck('id')->toArray();
        $families = Family::pluck('id')->toArray();
        $classes = Classe::pluck('id')->toArray();

        if (empty($users) || empty($classes)) {
            $this->command->warn('Données de référence manquantes pour ParoisseTransfertSeeder.');
            return;
        }

        // Créer des tribus pour les classes qui ont has_tribus = true
        $classesAvecTribus = Classe::where('has_tribus', true)->pluck('id')->toArray();

        if (empty($classesAvecTribus)) {
            // Activer les tribus sur quelques classes
            Classe::whereIn('nom', ['Classe Wesley', 'Classe Béthanie', 'Classe Ebenezer'])
                ->update(['has_tribus' => true]);
            $classesAvecTribus = Classe::where('has_tribus', true)->pluck('id')->toArray();
        }

        $tribus = [];
        foreach ($classesAvecTribus as $classeId) {
            $tribuNoms = ['Tribu A', 'Tribu B', 'Tribu C', 'Tribu D'];
            foreach ($tribuNoms as $idx => $nom) {
                $tribu = Tribu::firstOrCreate(
                    ['classe_id' => $classeId, 'nom' => "{$nom} - {$classeId}"],
                    [
                        'classe_id' => $classeId,
                        'nom' => "{$nom} - {$classeId}",
                        'description' => "Tribu {$nom} de la classe",
                        'status' => 'active',
                    ]
                );
                $tribus[] = $tribu->id;
            }
        }

        if (empty($tribus)) {
            $this->command->warn('Aucune tribu créée pour ParoisseTransfertSeeder.');
            return;
        }

        $statuts = ['en_attente_origine', 'en_attente_destination', 'validee', 'refusee'];
        $motifs = ['Changement de lieu de résidence', 'Rapprochement familial', 'Raison de santé', 'Mutation professionnelle', 'Autre motif'];

        // Créer des demandes de transfert
        for ($i = 0; $i < 20; $i++) {
            $tribuOrigine = $tribus[array_rand($tribus)];
            $tribuDestination = $tribus[array_rand(array_diff($tribus, [$tribuOrigine]))];

            \App\Models\TribuTransfertDemande::firstOrCreate(
                [
                    'membre_id' => $users[array_rand($users)],
                    'demandeur_id' => $users[array_rand($users)],
                    'tribu_origine_id' => $tribuOrigine,
                    'tribu_destination_id' => $tribuDestination,
                ],
                [
                    'statut' => ['en_attente', 'validee', 'refusee'][array_rand(['en_attente', 'validee', 'refusee'])],
                    'motif' => ['Changement de lieu de résidence', 'Rapprochement familial', 'Raison de santé', 'Mutation professionnelle', 'Autre motif'][array_rand([0,1,2,3,4])],
                    'origine_valide_par' => null,
                    'origine_valide_le' => null,
                    'traite_par' => null,
                    'traite_le' => null,
                    'commentaire' => null,
                ]
            );
        }

        $this->command->info('Transferts : ' . \App\Models\TribuTransfertDemande::count() . ' demandes créées (tous statuts).');
    }
}