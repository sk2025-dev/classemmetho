<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\CampagneSacrement;
use App\Models\ListeSacrement;
use App\Models\ActeLiturgique;
use App\Models\User;
use App\Models\Classe;

class ParoisseSacrementSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::pluck('id')->toArray();
        $classes = Classe::pluck('id')->toArray();

        if (empty($users) || empty($classes)) {
            $this->command->warn('Données de référence manquantes pour ParoisseSacrementSeeder.');
            return;
        }

        $adminId = User::where('email', 'admin@paroisse.ci')->first()?->id;
        $pasteurId = User::where('email', 'pasteur@paroisse.ci')->first()?->id;

        // Campagne archivée (année précédente)
        $campagneArchivee = CampagneSacrement::firstOrCreate(
            ['annee' => now()->year - 1],
            [
                'titre' => 'Campagne Baptême ' . (now()->year - 1),
                'date_ouverture' => now()->subYear()->startOfYear(),
                'date_fermeture' => now()->subYear()->endOfYear(),
                'statut' => 'fermee',
                'archivee_at' => now()->subMonths(2),
                'created_by' => $adminId,
                'journal' => [
                    ['acteur_id' => $adminId, 'action' => 'fermeture', 'motif' => 'Campagne clôturée', 'date' => now()->subMonths(2)->toISOString()],
                ],
            ]
        );

        // Campagne active (année courante)
        $campagneActive = CampagneSacrement::firstOrCreate(
            ['annee' => now()->year],
            [
                'titre' => 'Campagne Baptême ' . now()->year,
                'date_ouverture' => now()->startOfYear(),
                'date_fermeture' => now()->endOfYear(),
                'statut' => 'ouverte',
                'created_by' => $adminId,
                'journal' => [
                    ['acteur_id' => $adminId, 'action' => 'ouverture', 'motif' => 'Ouverture campagne annuelle', 'date' => now()->startOfYear()->toISOString()],
                ],
            ]
        );

        // Créer des listes de sacrements avec différents états
        $etapes = ['soumis', 'a_corriger', 'controle', 'transmis', 'admis', 'partiel', 'celebre', 'reporte', 'refuse', 'annule', 'archive'];
        $types = ['bapteme', 'premiere_communion', 'bapteme_premiere_communion'];

        foreach ([$campagneArchivee, $campagneActive] as $campagne) {
            foreach ($classes as $classeId) {
                $conducteurId = User::where('role', 'conducteur')->where('classe_id', $classeId)->first()?->id;

                $liste = ListeSacrement::firstOrCreate(
                    ['classe_id' => $classeId, 'campagne_id' => $campagne->id],
                    [
                        'version' => 1,
                        'statut' => 'pasteur',
                        'candidats' => [],
                        'journal' => [
                            ['acteur_id' => $conducteurId, 'action' => 'transmission_pasteur', 'commentaire' => 'Liste transmise au pasteur', 'date' => now()->subDays(30)->toISOString()],
                        ],
                    ]
                );

                // Créer des dossiers dans différents états
                for ($i = 0; $i < 3; $i++) {
                    $type = $types[$i % count($types)];
                    $etape = $etapes[$i % count($etapes)];

                    $acte = ActeLiturgique::firstOrCreate(
                        ['reference' => 'SAC-' . strtoupper(uniqid())],
                        [
                            'type_acte' => $type,
                            'statut' => 'TRANSMISE_AU_PASTEUR',
                            'membre_id' => $users[array_rand($users)],
                            'classe_id' => $classeId,
                            'campagne_id' => $campagne->id,
                            'liste_sacrement_id' => $liste->id,
                            'suivi_sacrement' => [
                                'etape' => $etape,
                                'revision' => 1,
                                'date' => now()->subDays(rand(1, 90))->toISOString(),
                                'controle' => $etape === 'controle' ? [
                                    'annee' => now()->year,
                                    'observe_le' => now()->subDays(15)->toISOString(),
                                    'acteur_id' => $conducteurId,
                                    'observation' => 'Contrôle validé',
                                ] : null,
                            ],
                            'details' => ['type' => $type, 'etape' => $etape],
                        ]
                    );

                    $liste->candidats = array_merge($liste->candidats ?? [], [[
                        'id' => $acte->id,
                        'nom' => 'Candidat ' . $acte->id,
                        'type' => $type,
                        'reference' => $acte->reference,
                    ]]);
                }

                $liste->save();
            }
        }

        $this->command->info('Sacrements : ' . ListeSacrement::count() . ' listes, ' . ActeLiturgique::whereNotNull('campagne_id')->count() . ' dossiers (tous états avec historiques).');
    }
}