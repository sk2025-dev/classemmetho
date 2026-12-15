<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use App\Models\PermanentActivity;
use App\Models\Presence;
use App\Models\SpecialEvent;
use App\Models\User;
use App\Models\Family;
use App\Models\Classe;

class ParoissePresenceSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::pluck('id')->toArray();
        $classes = Classe::pluck('id')->toArray();

        if (empty($users) || empty($classes)) {
            $this->command->warn('Données de référence manquantes pour ParoissePresenceSeeder.');
            return;
        }

        // Créer des événements spéciaux
        $events = [];
        for ($i = 0; $i < 10; $i++) {
            $event = SpecialEvent::firstOrCreate(
                ['title' => 'Événement ' . ($i + 1)],
                [
                    'start_date' => now()->addDays(rand(1, 30))->toDateString(),
                    'start_time' => '09:00:00',
                    'end_time' => '12:00:00',
                    'lieu' => 'Temple principal',
                    'class_id' => $classes[array_rand($classes)],
                    'created_by' => $users[array_rand($users)],
                    'is_parish' => true,
                    'statut_realisation' => 'planifiee',
                ]
            );
            $events[] = $event;
        }

        // Créer des présences pour chaque événement
        $statuts = ['present', 'absent', 'excuse'];
        foreach ($events as $event) {
            $usersDeLaClasse = User::where('classe_id', $event->class_id)->pluck('id')->toArray();

            foreach ($usersDeLaClasse as $userId) {
                Presence::firstOrCreate(
                    [
                        'special_event_id' => $event->id,
                        'membre_famille_id' => $userId,
                    ],
                    [
                        'statut' => $statuts[array_rand($statuts)],
                        'marquee_par' => $users[array_rand($users)],
                        'marquee_le' => now(),
                        'methode' => 'qr_code',
                        'justifiee' => rand(0, 1),
                        'motif_justification' => rand(0, 1) ? 'maladie' : 'autre',
                    ]
                );
            }
        }

        $this->seedActivitesPermanentes($users, $statuts);

        $this->command->info('Présences : ' . Presence::count() . ' pointages générés.');
    }

    /**
     * Activités permanentes (table permanent_activities) + pointages associés.
     *
     * L'onglet Admin > Présences « Par activité » lit uniquement les activités
     * de classe (is_parish = false) et les présences liées via activite_id.
     * Sans ces données, l'onglet affiche « Aucune donnée d'activité ».
     */
    private function seedActivitesPermanentes(array $users, array $statuts): void
    {
        $activites = [
            // Activités de classe (is_parish = false) : alimentent l'onglet « Par activité »
            ['type' => 'reunion',   'tag' => 'Classe', 'day' => 'Mercredi', 'time' => '18h30', 'title' => 'Réunion de classe hebdomadaire', 'is_parish' => false],
            ['type' => 'catechese', 'tag' => 'Bible',  'day' => 'Jeudi',    'time' => '19h00', 'title' => 'Étude biblique de classe',       'is_parish' => false],
            ['type' => 'priere',    'tag' => 'Prière', 'day' => 'Vendredi', 'time' => '18h00', 'title' => 'Veillée de prière de classe',    'is_parish' => false],
            ['type' => 'charity',   'tag' => 'Social', 'day' => 'Samedi',   'time' => '09h00', 'title' => 'Action sociale de classe',       'is_parish' => false],
            ['type' => 'youth',     'tag' => 'Jeunes', 'day' => 'Samedi',   'time' => '16h00', 'title' => 'Rencontre des jeunes de classe', 'is_parish' => false],
            // Activités paroissiales (is_parish = true)
            ['type' => 'mass',      'tag' => 'Culte',  'day' => 'Dimanche', 'time' => '07h30', 'title' => 'Culte dominical 07h30',          'is_parish' => true],
            ['type' => 'mass',      'tag' => 'Culte',  'day' => 'Dimanche', 'time' => '09h30', 'title' => 'Culte dominical 09h30',          'is_parish' => true],
        ];

        // Membres pointables : responsables et membres de famille rattachés à une classe
        $membres = User::query()
            ->whereNotNull('classe_id')
            ->whereIn('role', ['responsable_famille', 'membre_famille'])
            ->pluck('id')
            ->toArray();

        if (empty($membres)) {
            $this->command->warn('Aucun membre de classe : activités créées sans pointage.');
        }

        // Tirage pondéré : majorité de présents pour des taux réalistes
        $tirage = ['present', 'present', 'present', 'present', 'present', 'present', 'present', 'absent', 'absent', 'excuse'];

        foreach ($activites as $index => $data) {
            $activite = PermanentActivity::firstOrCreate(
                ['title' => $data['title']],
                $data
            );

            foreach ($membres as $membreId) {
                $statut = $tirage[array_rand($tirage)];

                // Contrainte unique (activite_id, membre_famille_id) : firstOrCreate évite les doublons
                Presence::firstOrCreate(
                    [
                        'activite_id' => $activite->id,
                        'membre_famille_id' => $membreId,
                    ],
                    [
                        'statut' => $statut,
                        'marquee_par' => $users[array_rand($users)],
                        'marquee_le' => now()->subDays(($index * 3) + rand(1, 3))->setTime(rand(7, 19), [0, 30][rand(0, 1)]),
                        'methode' => rand(0, 1) ? 'qr_carte_membre' : 'marquage_manuel',
                        'justifiee' => $statut === 'excuse',
                        'motif_justification' => $statut === 'excuse' ? 'maladie' : null,
                    ]
                );
            }
        }

        $this->command->info('Activités permanentes : ' . PermanentActivity::count() . ' (dont ' . PermanentActivity::where('is_parish', false)->count() . ' de classe).');
    }
}