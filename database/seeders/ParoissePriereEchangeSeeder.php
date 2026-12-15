<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Priere;
use App\Models\User;
use App\Models\Classe;

class ParoissePriereEchangeSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::pluck('id')->toArray();
        $classes = Classe::pluck('id')->toArray();

        if (empty($users) || empty($classes)) {
            $this->command->warn('Données de référence manquantes pour ParoissePriereEchangeSeeder.');
            return;
        }

        $sujets = [
            ['sujet' => 'Pour la santé', 'demande' => 'Seigneur, nous te prions pour la guérison des malades de notre communauté...'],
            ['sujet' => 'Pour la famille', 'demande' => 'Père, bénis nos foyers et garde-les unis dans l\'amour et la paix...'],
            ['sujet' => 'Pour le travail', 'demande' => 'Donne-nous la force et la sagesse dans notre travail quotidien...'],
            ['sujet' => 'Pour la jeunesse', 'demande' => 'Guide les jeunes dans leurs choix de vie et protège-les des dangers...'],
            ['sujet' => 'Pour l\'Église', 'demande' => 'Renforce notre unité et notre témoignage dans le monde...'],
        ];

        foreach ($sujets as $index => $s) {
            $priere = Priere::firstOrCreate(
                ['sujet' => $s['sujet'], 'user_id' => $users[array_rand($users)]],
                array_merge($s, [
                    'role_soumission' => 'membre',
                    'est_anonyme' => rand(0, 1) === 1,
                    'statut' => 'publiee',
                    'classe_id' => $classes[array_rand($classes)],
                ])
            );

            // Créer des commentaires/échanges via le modèle
            $commentaires = [
                'Merci Seigneur pour ta grâce.',
                'Amen ! Prions ensemble pour cette intention.',
                'Que ta volonté soit faite.',
                'Je m\'associe à cette prière.',
                'Gloire à Dieu !',
            ];

            foreach ($commentaires as $i => $commentaire) {
                if (rand(0, 1) === 1) {
                    // Ajouter via le modèle JSON
                    $currentComments = $priere->commentaires_data ?? [];
                    $currentComments[] = [
                        'user_id' => $users[array_rand($users)],
                        'contenu' => $commentaire,
                        'statut' => 'publiee',
                    ];
                    $priere->update(['commentaires_data' => $currentComments]);
                }
            }
        }

        $this->command->info('Prières : ' . Priere::count() . ' sujets créés avec échanges.');
    }
}