<?php

namespace App\Http\Controllers\Secretariat;

use App\Http\Controllers\Controller;
use App\Models\ActeLiturgique;
use App\Models\ActeLiturgiquePieceJointe;
use App\Support\SacrementAccess;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class DashboardController extends Controller
{
    /**
     * Liste les demandes de prière validées par le pasteur (en attente
     * d'archivage/impression par le secrétariat) et l'historique de celles
     * déjà archivées.
     */
    public function index()
    {
        $user = Auth::user();

        $relations = ['createur', 'membre', 'classe', 'conducteur', 'bureauConducteur', 'piecesJointes', 'historiques.acteur'];

        $enAttente = ActeLiturgique::with($relations)
            ->annonces()
            ->whereIn('statut', [
                ActeLiturgique::STATUT_VALIDEE,
                ActeLiturgique::STATUT_PUBLIEE,
            ])
            ->orderByDesc('date_publication')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ActeLiturgique $acte) => $this->exposerPiecesJointes($acte, $user));

        $archivees = ActeLiturgique::with($relations)
            ->annonces()
            ->where('statut', ActeLiturgique::STATUT_ARCHIVEE)
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get()
            ->map(fn (ActeLiturgique $acte) => $this->exposerPiecesJointes($acte, $user));

        return Inertia::render('Secretariat/Dashboard', [
            'enAttente' => $enAttente,
            'archivees' => $archivees,
        ]);
    }

    /**
     * Mapping explicite des pièces jointes en snake_case pour la modale
     * partagée ActeDetailsModal, filtré par SacrementAccess::reads (le
     * secrétariat y est autorisé hors brouillons). La relation brute n'est
     * jamais sérialisée.
     */
    private function exposerPiecesJointes(ActeLiturgique $acte, $user): ActeLiturgique
    {
        $acte->pieces_jointes = ! $acte->piecesJointes || ! SacrementAccess::reads($user, $acte)
            ? collect()
            : $acte->piecesJointes->map(fn (ActeLiturgiquePieceJointe $piece) => [
                'id' => $piece->id,
                'nom' => $piece->original_name,
                'original_name' => $piece->original_name,
                'url' => route('sacrements.piece', $piece->id),
                'previewUrl' => route('sacrements.piece', ['piece' => $piece->id, 'inline' => 1]),
                'size' => $piece->size,
                'created_at' => optional($piece->created_at)->toISOString(),
            ])->values();

        $acte->unsetRelation('piecesJointes');

        return $acte;
    }
}
