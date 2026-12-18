<?php

namespace App\Http\Controllers\MembreFamille;

use Barryvdh\DomPDF\Facade\Pdf;
use App\Http\Controllers\Controller;
use App\Models\ActeLiturgique;
use App\Services\DocumentAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class AnnonceController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();

        // Annonces publiées visibles par tous les membres de la famille
        $annonces = ActeLiturgique::with(['createur', 'family'])
            ->annonces()
            ->publiees()
            ->when($user->family_id, function ($query) use ($user) {
                // Les membres peuvent voir les annonces de leur famille ou publiques
                $query->where(function ($q) use ($user) {
                    $q->where('family_id', $user->family_id)
                        ->orWhereNull('family_id');
                });
            })
            ->orderBy('est_principale', 'desc')
            ->orderBy('date_publication', 'desc')
            ->get();

        // Annonce principale (celle qui est mise en avant)
        $annoncePrincipale = ActeLiturgique::with(['createur', 'family'])
            ->annonces()
            ->publiees()
            ->principale()
            ->when($user->family_id, function ($query) use ($user) {
                $query->where(function ($q) use ($user) {
                    $q->where('family_id', $user->family_id)
                        ->orWhereNull('family_id');
                });
            })
            ->first();

        return Inertia::render('MembreFamille/Annonce/Index', [
            'annonces' => $annonces,
            'annoncePrincipale' => $annoncePrincipale,
        ]);
    }

    public function show(int $id)
    {
        $acte = ActeLiturgique::with(['createur', 'family', 'conducteur', 'pasteur', 'publieePar'])
            ->annonces()
            ->publiees()
            ->findOrFail($id);

        return Inertia::render('MembreFamille/Annonce/Show', [
            'annonce' => $acte,
        ]);
    }

    public function fiche(int $id)
    {
        $user = Auth::user();
        $acte = ActeLiturgique::with(['createur', 'family', 'conducteur', 'pasteur', 'membre'])
            ->annonces()
            ->findOrFail($id);

        if ((int) $acte->created_by !== (int) $user->id && (int) $acte->family_id !== (int) $user->family_id) {
            abort(403, 'Vous n\'avez pas accès à cette annonce.');
        }

        if (!in_array($acte->statut, ['VALIDEE', 'PUBLIEE', 'ARCHIVEE'], true) || !$acte->pasteur_id) {
            abort(403, 'La fiche PDF est disponible uniquement après validation du pasteur.');
        }

        $logoPath = public_path('images/logo.png');
        $logoDataUri = null;
        if (file_exists($logoPath) && ($raw = @file_get_contents($logoPath)) !== false) {
            $ext = strtolower(pathinfo($logoPath, PATHINFO_EXTENSION) ?: 'png');
            $logoDataUri = 'data:image/' . $ext . ';base64,' . base64_encode($raw);
        }
        $view = $acte->type_acte === 'deces' ? 'pdf.fiche-deces' : 'pdf.fiche-demande';
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView($view, [
            'acte' => $acte,
            'logoDataUri' => $logoDataUri,
        ])->setPaper('a4', 'portrait');

        // Tracé dans l'historique de l'annonce, comme les autres espaces
        DocumentAuditService::record(
            $acte->id,
            $acte->type_acte === 'priere' ? 'Fiche de prière' : "Fiche d'annonce",
            null,
            'telechargement',
            $user,
        );

        $prefix = $acte->type_acte === 'priere' ? 'Priere' : 'Annonce';

        return $pdf->download("{$prefix}_{$acte->reference}.pdf");
    }
}
