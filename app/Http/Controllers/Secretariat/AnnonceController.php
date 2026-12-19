<?php

namespace App\Http\Controllers\Secretariat;

use App\Http\Controllers\Controller;
use App\Models\ActeLiturgique;
use App\Models\ActeLiturgiqueHistorique;
use App\Models\ActeLiturgiquePieceJointe;
use App\Services\DocumentAuditService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class AnnonceController extends Controller
{
    /**
     * Le secrétariat archive une demande de prière déjà validée/publiée par
     * le pasteur.
     */
    public function archiver(int $id)
    {
        $acte = ActeLiturgique::annonces()->findOrFail($id);

        if (!in_array($acte->statut, [ActeLiturgique::STATUT_VALIDEE, ActeLiturgique::STATUT_PUBLIEE], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Seule une demande validée par le pasteur peut être archivée.',
            ], 403);
        }

        $statutPrecedent = $acte->statut;

        $acte->update([
            'statut' => ActeLiturgique::STATUT_ARCHIVEE,
            'updated_by' => Auth::id(),
        ]);

        // Trace d'archivage dans l'historique du dossier, comme dans les
        // autres contrôleurs d'annonces.
        ActeLiturgiqueHistorique::create([
            'acte_id'          => $acte->id,
            'statut_precedent' => $statutPrecedent,
            'statut_nouveau'   => ActeLiturgique::STATUT_ARCHIVEE,
            'acteur_id'        => Auth::id(),
            'commentaire'      => 'Dossier archivé par le secrétariat.',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Demande archivée avec succès.',
        ]);
    }

    /**
     * Ajout de pièces jointes d'archivage par le secrétariat : jusqu'à 5
     * fichiers par envoi (indépendamment du nombre déjà présents sur le
     * dossier), formats jpg/jpeg/png/pdf, 5 Mo maximum par fichier.
     */
    public function ajouterPieces(Request $request, int $id)
    {
        $acte = ActeLiturgique::annonces()->findOrFail($id);

        if (!in_array($acte->statut, [
            ActeLiturgique::STATUT_VALIDEE,
            ActeLiturgique::STATUT_PUBLIEE,
            ActeLiturgique::STATUT_ARCHIVEE,
        ], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Les pièces jointes ne peuvent être ajoutées qu\'à un dossier validé, publié ou archivé.',
            ], 403);
        }

        $donnees = $request->validate([
            'pieces_jointes'   => ['required', 'array', 'max:5'],
            'pieces_jointes.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], [
            'pieces_jointes.required' => 'Sélectionnez au moins un fichier.',
            'pieces_jointes.array'    => 'Les fichiers doivent être transmis comme un tableau.',
            'pieces_jointes.max'      => 'Vous pouvez ajouter au maximum 5 fichiers par envoi.',
            'pieces_jointes.*.file'   => 'Chaque pièce jointe doit être un fichier valide.',
            'pieces_jointes.*.mimes'  => 'Formats acceptés : jpg, jpeg, png et pdf uniquement.',
            'pieces_jointes.*.max'    => 'Chaque fichier ne doit pas dépasser 5 Mo.',
        ]);

        $stockes = [];
        $chemins = [];

        try {
            foreach ($request->file('pieces_jointes') as $fichier) {
                // Même disque et même dossier que les uploads Responsable
                // Famille / Pasteur ; la route /sacrements/pieces/{id} résout
                // le disque public pour tout path hors préfixe sacrements/.
                $chemin = $fichier->store('actes_liturgiques/' . $acte->id, 'public');
                $chemins[] = $chemin;

                $piece = ActeLiturgiquePieceJointe::create([
                    'acte_id'       => $acte->id,
                    'path'          => $chemin,
                    'original_name' => $fichier->getClientOriginalName(),
                    'mime_type'     => $fichier->getMimeType(),
                    'size'          => $fichier->getSize(),
                    'uploaded_by'   => Auth::id(),
                ]);

                $stockes[] = [
                    'id' => $piece->id,
                    'nom' => $piece->original_name,
                    'original_name' => $piece->original_name,
                    'url' => route('sacrements.piece', $piece->id),
                    'previewUrl' => route('sacrements.piece', ['piece' => $piece->id, 'inline' => 1]),
                    'size' => $piece->size,
                    'created_at' => optional($piece->created_at)->toISOString(),
                ];
            }
        } catch (\Throwable $e) {
            // Rollback : aucun fichier orphelin en cas d'échec en cours de route.
            foreach ($chemins as $chemin) {
                Storage::disk('public')->delete($chemin);
            }
            throw $e;
        }

        // Chaque ajout est tracé dans l'historique d'audit du dossier.
        ActeLiturgiqueHistorique::create([
            'acte_id'          => $acte->id,
            'statut_precedent' => $acte->statut,
            'statut_nouveau'   => 'DOCUMENT_AJOUTE',
            'acteur_id'        => Auth::id(),
            'commentaire'      => 'Ajout de ' . count($stockes)
                . ' pièce(s) jointe(s) pour archivage : '
                . implode(', ', array_column($stockes, 'nom')),
        ]);

        return response()->json([
            'success' => true,
            'message' => count($stockes) . ' pièce(s) jointe(s) ajoutée(s) au dossier.',
            'pieces_jointes' => $stockes,
        ]);
    }

    /**
     * Impression de la fiche PDF de la demande de prière, disponible dès
     * validation par le pasteur.
     */
    public function fiche(int $id)
    {
        $acte = ActeLiturgique::with(['createur', 'family', 'conducteur', 'bureauConducteur', 'pasteur', 'membre'])
            ->annonces()
            ->findOrFail($id);

        if (!in_array($acte->statut, [ActeLiturgique::STATUT_VALIDEE, ActeLiturgique::STATUT_PUBLIEE, ActeLiturgique::STATUT_ARCHIVEE], true)) {
            abort(403, 'La fiche PDF est disponible uniquement après validation du pasteur.');
        }

        $logoDataUri = $this->buildImageDataUri(public_path('images/logo.png'));
        $view = $acte->type_acte === 'deces' ? 'pdf.fiche-deces' : 'pdf.fiche-demande';
        $pdf = Pdf::loadView($view, [
            'acte' => $acte,
            'logoDataUri' => $logoDataUri,
        ])->setPaper('a4', 'portrait');

        // Consultation en ligne : tracée dans l'historique de l'annonce
        DocumentAuditService::record(
            $acte->id,
            $acte->type_acte === 'priere' ? 'Fiche de prière' : "Fiche d'annonce",
            null,
            'apercu',
            Auth::user(),
        );

        $prefix = $acte->type_acte === 'priere' ? 'Priere' : 'Annonce';

        return $pdf->stream("{$prefix}_{$acte->reference}.pdf");
    }

    private function buildImageDataUri(string $path): ?string
    {
        if (!file_exists($path)) {
            return null;
        }

        $type = pathinfo($path, PATHINFO_EXTENSION);
        $data = file_get_contents($path);
        if ($data === false) {
            return null;
        }

        return 'data:image/' . $type . ';base64,' . base64_encode($data);
    }
}
