<?php

namespace App\Http\Controllers\MembreFamille;

use App\Helpers\PhotoHelper;
use App\Http\Controllers\Controller;
use App\Models\User;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class InscriptionsController extends Controller
{
    /**
     * Statut matrimonial dérivé de user_sacrements (les colonnes dédiées ont
     * été retirées de users) — même logique que ResponsableFamille\MemberController.
     */
    private function deriveStatutMatrimonial(User $member): string
    {
        $sacrements = $member->sacrements;
        if (! $sacrements) {
            return 'Célibataire';
        }
        if ($sacrements->est_marie) {
            return 'Marié(e)';
        }
        if ($sacrements->est_divorce) {
            return 'Divorcé(e)';
        }
        if ($sacrements->est_veuf) {
            return 'Veuf(ve)';
        }
        if ($sacrements->dot_effectue) {
            return 'Dote';
        }
        return 'Célibataire';
    }
    public function index()
    {
        try {
            $user = Auth::user();
            Log::debug('MembreFamille/Inscriptions - User ID: ' . $user->id . ', Role: ' . $user->role);

            // Récupérer la famille du membre
            $family = $user->family()
                ->with('classe', 'ville')
                ->first();

            Log::debug('Family retrieved: ' . ($family ? 'Found (ID: ' . $family->id . ')' : 'NOT FOUND'));

            // Statistiques de la famille
            $familyStats = [];
            $familyData = null;
            $members = [];

            if ($family) {
                $allMembers = $family->users()
                    ->with('classe', 'fonction', 'ville', 'sacrements')
                    ->get();

                $familyStats = [
                    'totalMembers' => $allMembers->count(),
                    'maleMembers' => $allMembers->filter(function ($m) {
                        return $m->genre === 'M';
                    })->count(),
                    'femaleMembers' => $allMembers->filter(function ($m) {
                        return $m->genre === 'F';
                    })->count(),
                    'familyName' => $family->nom,
                    'className' => $family->classe?->nom ?? 'N/A',
                    'familyId' => $family->id,
                ];

                // Préparer les données de la famille
                $familyData = [
                    'id' => $family->id,
                    'nom' => $family->nom,
                    'code_famille' => $family->code_famille,
                    'email' => $family->email,
                    'telephone' => $family->telephone,
                    'adresse' => $family->adresse,
                    'ville_name' => $family->ville?->nom ?? 'N/A',
                    'classe' => $family->classe?->nom ?? 'N/A',
                ];

                // Mapper les membres avec leurs relations.
                // Tous les champs affichés par la fiche détaillée sont inclus :
                // aucun champ de la base ne doit rester absent du payload.
                $members = $allMembers->map(function ($member) use ($family) {
                    return [
                        'id' => $member->id,
                        'nom' => $member->nom,
                        'prenom' => $member->prenom,
                        'email' => $member->email,
                        // Repli conservé : la colonne « Téléphone » du tableau
                        // affiche le secours si le principal manque.
                        'telephone' => $member->telephone ?? $member->telephone2,
                        'telephone2' => $member->telephone2,
                        'code_famille' => $family->code_famille,
                        'code_membre' => $member->code_membre,
                        'genre' => $member->genre,
                        'date_naissance' => $member->date_naissance,
                        'lieu_naissance' => $member->lieu_naissance,
                        'numero_cni' => $member->numero_cni,
                        'niveau_etude' => $member->niveau_etude,
                        'fonction_name' => $member->fonction?->nom ?? '—',
                        'profession' => $member->profession ?? '—',
                        'ville_name' => $member->ville?->nom ?? '—',
                        'classe_name' => $member->classe?->nom ?? 'N/A',
                        'relation' => $member->relation,
                        'statut_marital' => $this->deriveStatutMatrimonial($member),
                        'sacrements' => $member->sacrements,
                        'role' => $member->role,
                        'role_label' => User::roleLabel($member->role),
                        'is_responsable' => $member->role === 'responsable_famille',
                        'is_deceased' => (bool) $member->is_deceased,
                        'deceased_at' => $member->deceased_at?->format('Y-m-d'),
                        'profile_photo_url' => $member->profile_photo_url ?: PhotoHelper::getPhotoUrl($member->photo_path, $member->prenom, $member->nom),
                    ];
                })->toArray();

                Log::debug('Members count: ' . count($members));
            } else {
                Log::warning('No family found for user: ' . $user->id);
            }

            return Inertia::render('MembreFamille/Inscriptions', [
                'family' => $familyData,
                'members' => $members,
                'familyStats' => $familyStats,
                'currentUserClasse' => $user->classe?->nom ?? null,
            ]);
        } catch (\Exception $e) {
            Log::error('Error in MembreFamille/Inscriptions: ' . $e->getMessage() . '\n' . $e->getTraceAsString());
            throw $e;
        }
    }

    /**
     * Fiche détaillée d'un membre de la famille — LECTURE SEULE.
     *
     * Un membre_famille ne peut consulter que les fiches des membres de SA
     * famille (y compris la sienne) : même niveau de détail que la fiche du
     * Responsable Famille, sans aucune action d'écriture.
     */
    public function show($id)
    {
        $user = Auth::user();

        $member = User::with(['classe', 'tribu', 'fonctions', 'ville', 'sacrements'])
            ->findOrFail($id);

        $family = $user->family()->with('classe', 'ville')->first();

        abort_unless(
            $family && (int) $member->family_id === (int) $family->id,
            403,
            'Accès non autorisé'
        );

        $member->setAttribute('is_responsable', $member->role === 'responsable_famille');
        $member->setAttribute('role_label', User::roleLabel($member->role));
        $member->setAttribute(
            'status_label',
            $member->status === 'inactive' ? 'Inactif' : 'Actif'
        );
        // Statut matrimonial + mariage civil dérivés de user_sacrements.
        $sacrements = $member->sacrements;
        $statutMarital = 'Célibataire';
        if ($sacrements) {
            if ($sacrements->est_marie) {
                $statutMarital = 'Marié(e)';
            } elseif ($sacrements->est_divorce) {
                $statutMarital = 'Divorcé(e)';
            } elseif ($sacrements->est_veuf) {
                $statutMarital = 'Veuf(ve)';
            } elseif ($sacrements->dot_effectue) {
                $statutMarital = 'Dote';
            }
        }
        $member->setAttribute('statut_marital', $statutMarital);
        $member->setAttribute('date_mariage', $sacrements?->mariage_civil_date?->toDateString());
        $member->setAttribute('lieu_mariage', $sacrements?->mariage_civil_lieu);
        $member->setAttribute(
            'profile_photo_url',
            $member->profile_photo_url ?: PhotoHelper::getPhotoUrl($member->photo_path, $member->prenom, $member->nom)
        );

        return Inertia::render('MembreFamille/Members/ShowMember', [
            'member' => $member,
            'family' => $family,
        ]);
    }
}
