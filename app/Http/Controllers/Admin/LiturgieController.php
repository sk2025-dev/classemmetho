<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ActesLiturgiques\StoreActeLiturgiqueRequest;
use App\Http\Requests\ActesLiturgiques\TransitionActeLiturgiqueRequest;
use App\Http\Requests\ActesLiturgiques\UpdateActeLiturgiqueAdminRequest;
use App\Models\ActeLiturgique;
use App\Models\User;
use App\Services\ActeLiturgiqueService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class LiturgieController extends Controller
{
    public function __construct(private ActeLiturgiqueService $service)
    {
    }

    public function index(Request $request)
    {
        $user = Auth::user();

        // 1. Actes liturgiques classiques (baptême, mariage, décès, naissance, communion, confirmation)
        $actesClassiques = ActeLiturgique::with(['membre.family', 'classe', 'conducteur', 'pasteur', 'historiques.acteur', 'createur.family', 'piecesJointes'])
            ->whereNotIn('type_acte', ActeLiturgique::ANNOUNCE_TYPES)
            ->where(function ($query) {
                $query->where('est_annonce', false)
                    ->orWhereNull('est_annonce');
            })
            ->latest()
            ->get()
            ->map(function (ActeLiturgique $acte) use ($user) {
                return $this->enrichActeWithPermissions($acte, $user);
            });

        // 2. Annonces flash info paroissiales (family_id = null) - annonces paroissiales uniquement
        $annoncesFlash = ActeLiturgique::with(['membre.family', 'classe', 'createur.family', 'historiques.acteur', 'conducteur', 'family', 'piecesJointes'])
            ->annoncesParoissiales()
            ->whereNull('family_id')
            ->latest()
            ->get()
            ->map(function (ActeLiturgique $acte) use ($user) {
                return $this->enrichActeWithPermissions($acte, $user);
            });

        // 3. Demandes de prière familiales (family_id != null, types prière/grâce/félicitations)
        $demandesPriereFamille = ActeLiturgique::with(['membre.family', 'classe', 'createur.family', 'historiques.acteur', 'conducteur', 'family', 'piecesJointes'])
            ->prieresFamiliales()
            ->whereNotNull('family_id')
            ->latest()
            ->get()
            ->map(function (ActeLiturgique $acte) use ($user) {
                return $this->enrichActeWithPermissions($acte, $user);
            });

        return Inertia::render('Admin/Liturgie/Index', [
            'actesClassiques' => $actesClassiques,
            'annoncesFlash' => $annoncesFlash,
            'demandesPriereFamille' => $demandesPriereFamille,
        ]);
    }

    /**
     * Enrichit un acte avec les permissions de téléchargement pour l'utilisateur courant.
     */
    private function enrichActeWithPermissions(ActeLiturgique $acte, User $user): ActeLiturgique
    {
        $certPerm = $this->service->canDownloadCertificate($user, $acte);
        $fichePerm = $this->service->canDownloadFiche($user, $acte);

        $acte->can_download_certificate = $certPerm['allowed'];
        $acte->can_download_fiche = $fichePerm['allowed'];
        $acte->download_blocked_reason = $certPerm['allowed'] || $fichePerm['allowed'] ? null : ($certPerm['reason'] ?? $fichePerm['reason']);

        // Pièces jointes : mapping snake_case attendu par la modale partagée
        // ActeDetailsModal (téléchargement + aperçu en ligne, tous deux contrôlés
        // côté serveur par SacrementController::piece via SacrementAccess::reads).
        $acte->pieces_jointes = ! $acte->piecesJointes || ! \App\Support\SacrementAccess::reads($user, $acte)
            ? collect()
            : $acte->piecesJointes->map(fn ($piece) => [
                'id' => $piece->id,
                'nom' => $piece->original_name,
                'original_name' => $piece->original_name,
                'url' => route('sacrements.piece', $piece->id),
                'previewUrl' => route('sacrements.piece', ['piece' => $piece->id, 'inline' => 1]),
                'size' => $piece->size,
                'created_at' => optional($piece->created_at)->toISOString(),
            ])->values();

        // La relation brute n'est jamais sérialisée : seul le mapping
        // snake_case (déjà filtré par SacrementAccess::reads) part au client.
        $acte->unsetRelation('piecesJointes');

        return $acte;
    }

    public function store(StoreActeLiturgiqueRequest $request)
    {
        $user = Auth::user();
        $payload = $request->validated();
        $payload['created_by'] = $user->id;
        $payload['statut'] = $payload['statut'] ?? 'SOUMISE';

        $acte = $this->service->create($payload, $user);

        return response()->json([
            'success' => true,
            'message' => 'Acte liturgique créé.',
            'acte' => $acte,
        ]);
    }

    public function update(UpdateActeLiturgiqueAdminRequest $request, int $id)
    {
        $acte = ActeLiturgique::findOrFail($id);
        $acte->fill($request->validated());
        $acte->save();

        return response()->json([
            'success' => true,
            'message' => 'Acte liturgique mis à jour.',
            'acte' => $acte->fresh(),
        ]);
    }

    public function transition(TransitionActeLiturgiqueRequest $request, int $id)
    {
        $user = Auth::user();
        $acte = ActeLiturgique::findOrFail($id);

        $updated = $this->service->transitionStatut(
            $acte,
            $request->string('statut')->toString(),
            $user,
            $request->input('commentaire')
        );

        return response()->json([
            'success' => true,
            'message' => 'Statut mis à jour.',
            'acte' => $updated,
        ]);
    }

    public function destroy(int $id)
    {
        $acte = ActeLiturgique::findOrFail($id);
        $acte->delete();

        return response()->json([
            'success' => true,
            'message' => 'Acte liturgique archivé (soft delete).',
        ]);
    }

    /**
     * Refuser un acte en tant qu'admin (transition vers REFUSEE_PAR_ADMIN).
     * Nécessite un commentaire/motif obligatoire.
     */
    public function refuse(TransitionActeLiturgiqueRequest $request, int $id)
    {
        $user = Auth::user();
        $acte = ActeLiturgique::findOrFail($id);

        try {
            $updated = $this->service->transitionStatut(
                $acte,
                'REFUSEE_PAR_ADMIN',
                $user,
                $request->input('commentaire')
            );

            return response()->json([
                'success' => true,
                'message' => 'Acte refusé par l\'administrateur.',
                'acte' => $updated,
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
