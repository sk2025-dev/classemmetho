<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use App\Models\Sondage;
use App\Models\SondageReponse;
use App\Models\User;
use App\Models\Classe;

class ParoisseSondageSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::pluck('id')->toArray();
        $classes = Classe::pluck('id')->toArray();

        if (empty($users) || empty($classes)) {
            $this->command->warn('Données de référence manquantes pour ParoisseSondageSeeder.');
            return;
        }

        $sondages = [
            [
                'titre' => 'Bilan de la retraite spirituelle paroissiale',
                'description' => 'Évaluation de la retraite spirituelle de l\'année',
                'statut' => 'cloture',
                'questions' => [
                    ['type' => 'radio', 'label' => 'Comment évaluez-vous la retraite ?', 'options' => ['Excellent', 'Bon', 'Moyen', 'Passable'], 'required' => true],
                    ['type' => 'checkbox', 'label' => 'Quels aspects avez-vous appréciés ?', 'options' => ['Enseignements', 'Louange', 'Fraternité', 'Organisation'], 'required' => true],
                    ['type' => 'echelle', 'label' => 'Note globale (1-10)', 'min' => 1, 'max' => 10, 'required' => true],
                    ['type' => 'text', 'label' => 'Suggestions d\'amélioration', 'required' => false],
                    ['type' => 'radio', 'label' => 'Recommanderiez-vous cette retraite ?', 'options' => ['Oui', 'Non'], 'required' => true],
                ],
            ],
            [
                'titre' => 'Évaluation de l\'école du dimanche et de la jeunesse',
                'description' => 'Évaluation des activités jeunesse',
                'statut' => 'cloture',
                'questions' => [
                    ['type' => 'radio', 'label' => 'Votre enfant participe-t-il à l\'école du dimanche ?', 'options' => ['Oui', 'Non'], 'required' => true],
                    ['type' => 'echelle', 'label' => 'Qualité de l\'encadrement (1-10)', 'min' => 1, 'max' => 10, 'required' => true],
                    ['type' => 'checkbox', 'label' => 'Quelles activités appréciez-vous ?', 'options' => ['Chants', 'Histoires bibliques', 'Jeux', 'Sorties'], 'required' => true],
                    ['type' => 'text', 'label' => 'Commentaires', 'required' => false],
                ],
            ],
            [
                'titre' => 'Horaires des cultes et organisation de la fête des moissons',
                'description' => 'Préparation de la fête des moissons',
                'statut' => 'publie',
                'questions' => [
                    ['type' => 'radio', 'label' => 'Quel horaire préférez-vous pour le culte ?', 'options' => ['8h00', '9h00', '10h00', '11h00'], 'required' => true],
                    ['type' => 'checkbox', 'label' => 'Quelles contributions pouvez-vous apporter ?', 'options' => ['Nourriture', 'Boissons', 'Décoration', 'Logistique'], 'required' => true],
                    ['type' => 'echelle', 'label' => 'Importance de cette fête (1-10)', 'min' => 1, 'max' => 10, 'required' => true],
                    ['type' => 'text', 'label' => 'Suggestions pour la fête', 'required' => false],
                    ['type' => 'radio', 'label' => 'Participerez-vous à la fête ?', 'options' => ['Oui', 'Non', 'Peut-être'], 'required' => true],
                ],
            ],
            [
                'titre' => 'Préparation du camp annuel des jeunes',
                'description' => 'Préparation du camp annuel',
                'statut' => 'brouillon',
                'questions' => [
                    ['type' => 'radio', 'label' => 'Souhaitez-vous participer au camp ?', 'options' => ['Oui', 'Non'], 'required' => true],
                    ['type' => 'checkbox', 'label' => 'Quelles activités souhaitez-vous ?', 'options' => ['Sport', 'Musique', 'Théâtre', 'Étude biblique'], 'required' => true],
                    ['type' => 'echelle', 'label' => 'Budget disponible (1-10)', 'min' => 1, 'max' => 10, 'required' => true],
                    ['type' => 'text', 'label' => 'Autres suggestions', 'required' => false],
                ],
            ],
        ];

        foreach ($sondages as $s) {
            $sondage = Sondage::firstOrCreate(
                ['code' => 'SND' . strtoupper(substr(md5($s['titre']), 0, 6))],
                array_merge($s, [
                    'public_token' => Str::random(32),
                    'classe_id' => $classes[array_rand($classes)],
                    'created_by' => $users[array_rand($users)],
                    'description' => $s['description'],
                    'objectif' => 'Évaluation paroissiale',
                    'audience' => 'Tous les membres',
                    'date_echeance' => now()->addDays(30),
                    'anonymat' => true,
                    'diffusion' => 'Lien partage',
                ])
            );

            // Créer des réponses pour les sondages clôturés et publiés
            if (in_array($s['statut'], ['cloture', 'publie'])) {
                for ($i = 0; $i < rand(15, 25); $i++) {
                    SondageReponse::firstOrCreate(
                        ['sondage_id' => $sondage->id, 'respondent_key' => 'RESP-' . strtoupper(uniqid())],
                        [
                            'respondent_profile' => ['nom' => 'Membre ' . $i, 'classe' => 'Classe ' . rand(1, 5)],
                            'reponses' => array_map(function ($q) {
                                if ($q['type'] === 'radio') return $q['options'][array_rand($q['options'])];
                                if ($q['type'] === 'checkbox') return array_slice($q['options'], 0, rand(1, count($q['options'])));
                                if ($q['type'] === 'echelle') return rand($q['min'], $q['max']);
                                return 'Réponse texte libre';
                            }, $s['questions']),
                            'submitted_at' => now()->subDays(rand(1, 60)),
                        ]
                    );
                }
            }
        }

        $this->command->info('Sondages : ' . Sondage::count() . ' créés (4 avec questions et réponses).');
    }
}