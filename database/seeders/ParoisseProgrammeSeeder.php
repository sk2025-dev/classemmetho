<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\SpecialEvent;
use App\Models\User;
use App\Models\Classe;
use App\Models\Media;

class ParoisseProgrammeSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::pluck('id')->toArray();
        $classes = Classe::pluck('id')->toArray();

        if (empty($users) || empty($classes)) {
            $this->command->warn('Données de référence manquantes pour ParoisseProgrammeSeeder.');
            return;
        }

        $programmes = [
            [
                'title' => 'Culte du Dimanche',
                'start_date' => now()->addDays(2)->toDateString(),
                'start_time' => '09:00:00',
                'end_time' => '12:00:00',
                'lieu' => 'Temple principal',
                'class_id' => $classes[0],
                'created_by' => $users[0],
                'is_parish' => true,
                'statut_realisation' => 'planifiee',
            ],
            [
                'title' => 'Réunion de prière',
                'start_date' => now()->addDays(4)->toDateString(),
                'start_time' => '18:30:00',
                'end_time' => '20:00:00',
                'lieu' => 'Salle de prière',
                'class_id' => $classes[1],
                'created_by' => $users[1],
                'is_parish' => true,
                'statut_realisation' => 'planifiee',
            ],
            [
                'title' => 'Formation conducteurs',
                'start_date' => now()->addDays(7)->toDateString(),
                'start_time' => '14:00:00',
                'end_time' => '17:00:00',
                'lieu' => 'Salle de formation',
                'class_id' => $classes[2],
                'created_by' => $users[0],
                'is_parish' => false,
                'statut_realisation' => 'planifiee',
            ],
            [
                'title' => 'Fête de la jeunesse',
                'start_date' => now()->addDays(14)->toDateString(),
                'start_time' => '10:00:00',
                'end_time' => '18:00:00',
                'lieu' => 'Esplanade',
                'class_id' => $classes[3],
                'created_by' => $users[1],
                'is_parish' => true,
                'statut_realisation' => 'planifiee',
            ],
            [
                'title' => 'Culte du Dimanche (passé)',
                'start_date' => now()->subDays(7)->toDateString(),
                'start_time' => '09:00:00',
                'end_time' => '12:00:00',
                'lieu' => 'Temple principal',
                'class_id' => $classes[0],
                'created_by' => $users[0],
                'is_parish' => true,
                'statut_realisation' => 'realisee',
            ],
            [
                'title' => 'Réunion de prière (passée)',
                'start_date' => now()->subDays(14)->toDateString(),
                'start_time' => '18:30:00',
                'end_time' => '20:00:00',
                'lieu' => 'Salle de prière',
                'class_id' => $classes[1],
                'created_by' => $users[1],
                'is_parish' => true,
                'statut_realisation' => 'realisee',
            ],
            [
                'title' => 'Retraite spirituelle',
                'start_date' => now()->addDays(21)->toDateString(),
                'start_time' => '08:00:00',
                'end_time' => '18:00:00',
                'lieu' => 'Centre de retraite',
                'class_id' => $classes[4],
                'created_by' => $users[0],
                'is_parish' => true,
                'statut_realisation' => 'planifiee',
            ],
        ];

        foreach ($programmes as $p) {
            SpecialEvent::firstOrCreate(
                ['title' => $p['title'], 'start_date' => $p['start_date']],
                $p
            );
        }

        $this->command->info('Programmes : ' . SpecialEvent::count() . ' événements créés.');
    }
}