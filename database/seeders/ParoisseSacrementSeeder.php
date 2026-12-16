<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\CampagneSacrement;
use App\Models\ListeSacrement;
use App\Models\ActeLiturgique;
use App\Models\ActeLiturgiqueHistorique;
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
            // Règle métier : une campagne dont le statut est « ouverte » n'est pas
            // encore clôturée — ni ses listes, ni ses dossiers ne doivent apparaître
            // comme transmis (aucune liste au pasteur, aucun dossier TRANSMISE_*).
            $campagneOuverte = $campagne->statut === 'ouverte';

            foreach ($classes as $classeId) {
                $conducteurId = User::where('role', 'conducteur')->where('classe_id', $classeId)->first()?->id;

                $liste = ListeSacrement::firstOrCreate(
                    ['classe_id' => $classeId, 'campagne_id' => $campagne->id],
                    [
                        'version' => 1,
                        // Campagne ouverte : la liste reste au conducteur (jamais
                        // « pasteur », qui signifierait une transmission effectuée).
                        'statut' => $campagneOuverte ? 'conducteur' : 'pasteur',
                        'candidats' => [],
                        'journal' => [
                            [
                                'acteur_id' => $conducteurId,
                                'action' => $campagneOuverte ? 'creation_liste' : 'transmission_pasteur',
                                'commentaire' => $campagneOuverte
                                    ? 'Liste en cours de constitution (campagne ouverte, non transmise)'
                                    : 'Liste transmise au pasteur',
                                'date' => now()->subDays(30)->toISOString(),
                            ],
                        ],
                    ]
                );

                // Créer des dossiers dans différents états.
                // Chaque dossier reçoit en plus la chaîne d'historique correspondant
                // à l'étape atteinte : la stepline « sacrement » (etapesSacrement)
                // n'affiche « Contrôle conducteur », « Liste transmise », « Bureau »,
                // « Pasteur » et « Célébration » complétées (avec exécuteur et date)
                // que si les événements (statut_precedent → statut_nouveau) existent.
                // Campagne ouverte : les dossiers des conducteurs restent aux étapes
                // amont (« soumis » / « controle ») — jamais « transmis » ni au-delà,
                // en attendant la clôture de la campagne. La campagne archivée, elle,
                // joue la gamma complète des étapes.
                $etapesCampagne = $campagneOuverte ? ['soumis', 'controle'] : $etapes;

                for ($i = 0; $i < 3; $i++) {
                    $type = $types[$i % count($types)];
                    $etape = $etapesCampagne[$i % count($etapesCampagne)];
                    $membreId = $users[array_rand($users)];

                    // Le statut du dossier suit l'étape du suivi, sinon la position
                    // dans le circuit (RANG_SACREMENT) et la chaîne d'événements
                    // se contrediraient.
                    $statut = match ($etape) {
                        'soumis'                     => 'SOUMISE',
                        'a_corriger', 'controle'     => 'EN_ATTENTE_CONDUCTEUR',
                        'transmis'                   => 'TRANSMISE_AU_BUREAU_CONDUCTEUR',
                        'bureau', 'pasteur'          => 'TRANSMISE_AU_PASTEUR',
                        'admis', 'partiel', 'reporte' => 'VALIDEE',
                        'celebre', 'archive'         => 'CELEBRE',
                        'refuse'                     => 'REFUSEE_PAR_PASTEUR',
                        'annule'                     => 'ANNULEE',
                        default                      => 'TRANSMISE_AU_PASTEUR',
                    };

                    $acte = ActeLiturgique::firstOrCreate(
                        ['reference' => 'SAC-' . strtoupper(uniqid())],
                        [
                            'type_acte' => $type,
                            'statut' => $statut,
                            'membre_id' => $membreId,
                            'created_by' => $membreId,
                            'classe_id' => $classeId,
                            'campagne_id' => $campagne->id,
                            'liste_sacrement_id' => $liste->id,
                            'suivi_sacrement' => [
                                'etape' => $etape,
                                // « archive » rejoue l'issue réelle du dossier ;
                                // sans elle la stepline retombe sur « célébré ».
                                'issue' => $etape === 'archive' ? 'celebre' : null,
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

                    // Événements intermédiaires du circuit sacrement :
                    //   E1 prise en charge, E2 transmission liste, E3 passage au
                    //   pasteur, E4 validation pastorale, E5 célébration.
                    $E1 = ['SOUMISE', 'EN_ATTENTE_CONDUCTEUR', $conducteurId, 'Dossier pris en charge par le conducteur'];
                    $E2 = ['EN_ATTENTE_CONDUCTEUR', 'TRANSMISE_AU_BUREAU_CONDUCTEUR', $conducteurId, 'Liste transmise au bureau des conducteurs'];
                    $E3 = ['TRANSMISE_AU_BUREAU_CONDUCTEUR', 'TRANSMISE_AU_PASTEUR', $conducteurId, 'Liste transmise au pasteur'];
                    $E4 = ['TRANSMISE_AU_PASTEUR', 'VALIDEE', $pasteurId, 'Dossier admis par le pasteur'];
                    $E5 = ['VALIDEE', 'CELEBRE', $pasteurId, 'Sacrement célébré'];

                    $chainesParEtape = [
                        'soumis'      => [],
                        'a_corriger'  => [['SOUMISE', 'EN_ATTENTE_CONDUCTEUR', $conducteurId, 'Dossier à corriger par la famille']],
                        'controle'    => [$E1],
                        'transmis'    => [$E1, $E2],
                        'bureau'      => [$E1, $E2, $E3],
                        'pasteur'     => [$E1, $E2, $E3],
                        'admis'       => [$E1, $E2, $E3, $E4],
                        'partiel'     => [$E1, $E2, $E3, $E4],
                        'reporte'     => [$E1, $E2, $E3, $E4],
                        'celebre'     => [$E1, $E2, $E3, $E4, $E5],
                        'archive'     => [$E1, $E2, $E3, $E4, $E5],
                        'refuse'      => [$E1, $E2, $E3, ['TRANSMISE_AU_PASTEUR', 'REFUSEE_PAR_PASTEUR', $pasteurId, 'Dossier refusé par le pasteur']],
                        'annule'      => [$E1, $E2, ['TRANSMISE_AU_BUREAU_CONDUCTEUR', 'ANNULEE', $conducteurId, 'Dossier annulé']],
                    ];

                    // Dates étalées : chaque événement est posé quelques jours après
                    // le précédent (created_at n'est pas fillable → assignment direct
                    // avec les timestamps désactivés).
                    $date = ($acte->created_at?->copy() ?? now()->subDays(rand(30, 90)))
                        ->subDays(rand(3, 10));
                    foreach ($chainesParEtape[$etape] ?? [] as [$precedent, $nouveau, $acteur, $commentaire]) {
                        $date = $date->copy()->addDays(rand(2, 6))->addHours(rand(0, 9));

                        $h = ActeLiturgiqueHistorique::firstWhere(['acte_id' => $acte->id, 'statut_nouveau' => $nouveau]);
                        if (! $h) {
                            $h = new ActeLiturgiqueHistorique();
                            $h->acte_id = $acte->id;
                            $h->statut_precedent = $precedent;
                            $h->statut_nouveau = $nouveau;
                        }
                        $h->acteur_id = $acteur;
                        $h->commentaire = $commentaire;
                        $h->timestamps = false;
                        $h->created_at = $date;
                        $h->updated_at = $date;
                        $h->save();
                    }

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