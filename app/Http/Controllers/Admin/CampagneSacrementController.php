<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CampagneSacrement;
use App\Services\CampagneSacrementService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CampagneSacrementController extends Controller
{
    public function __construct(private CampagneSacrementService $service)
    {
    }

    public function index()
    {
        return redirect()->route('admin.administration', ['tab' => 'inscription_bapteme']);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'annee' => ['required', 'integer', 'min:2000', 'max:2100'],
            'titre' => ['required', 'string', 'max:255', 'regex:/^(?=.*\p{L}).+$/u'],
            'date_ouverture' => ['required', 'date'],
            'date_fermeture' => ['required', 'date', 'after_or_equal:date_ouverture'],
        ], [
            'titre.regex' => 'Le titre doit contenir au moins une lettre.',
            'annee.required' => 'L\'année est obligatoire.',
            'titre.required' => 'Le titre est obligatoire.',
        ]);

        // Vérifier que l'année correspond à l'année de la date d'ouverture
        $anneeOuverture = (int) Carbon::parse($validated['date_ouverture'])->format('Y');
        if ((int) $validated['annee'] !== $anneeOuverture) {
            throw ValidationException::withMessages([
                'annee' => "L'année doit correspondre à l'année de la date d'ouverture ({$anneeOuverture}).",
            ]);
        }

        try {
            $campagne = $this->service->ouvrir($validated, Auth::id());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['campagne' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.administration', ['tab' => 'inscription_bapteme'])
            ->with('success', 'Inscriptions baptême / 1ère communion ouvertes.');
    }

    public function fermer(CampagneSacrement $campagne)
    {
        if ($campagne->statut !== CampagneSacrement::STATUT_OUVERTE) {
            return redirect()
                ->route('admin.administration', ['tab' => 'inscription_bapteme'])
                ->withErrors(['campagne' => 'Les inscriptions ne sont pas ouvertes.']);
        }

        $this->service->fermer($campagne, Auth::id());

        return redirect()
            ->route('admin.administration', ['tab' => 'inscription_bapteme'])
            ->with('success', 'Inscriptions fermées. Plus aucune nouvelle inscription baptême / 1ère communion.');
    }

    public function reouvrir(Request $request, CampagneSacrement $campagne)
    {
        $validated = $request->validate([
            'annee' => ['required', 'integer', 'min:2000', 'max:2100'],
            'titre' => ['required', 'string', 'max:255', 'regex:/^(?=.*\p{L}).+$/u'],
            'date_ouverture' => ['required', 'date'],
            'date_fermeture' => ['required', 'date', 'after_or_equal:date_ouverture'],
            'motif_reouverture' => ['required', 'string', 'max:500', 'regex:/^(?=.*\p{L}).+$/u'],
        ], [
            'titre.regex' => 'Le titre doit contenir au moins une lettre.',
            'motif_reouverture.required' => 'Le motif de réouverture est obligatoire.',
            'motif_reouverture.regex' => 'Le motif doit contenir au moins une lettre.',
            'annee.required' => 'L\'année est obligatoire.',
            'titre.required' => 'Le titre est obligatoire.',
        ]);

        // Vérifier que l'année correspond à l'année de la date d'ouverture
        $anneeOuverture = (int) Carbon::parse($validated['date_ouverture'])->format('Y');
        if ((int) $validated['annee'] !== $anneeOuverture) {
            throw ValidationException::withMessages([
                'annee' => "L'année doit correspondre à l'année de la date d'ouverture ({$anneeOuverture}).",
            ]);
        }

        // Vérifier que l'année ne change pas par rapport à la campagne existante
        if ((int) $validated['annee'] !== (int) $campagne->annee) {
            throw ValidationException::withMessages([
                'annee' => "L'année d'une campagne existante ne peut pas être modifiée.",
            ]);
        }

        try {
            $this->service->reouvrir($campagne, $validated, Auth::id());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['campagne' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.administration', ['tab' => 'inscription_bapteme'])
            ->with('success', 'Inscriptions réouvertes.');
    }

    public function archiver(CampagneSacrement $campagne)
    {
        if ($campagne->archivee_at || $campagne->isCurrentlyOpen()) {
            return redirect()
                ->route('admin.administration', ['tab' => 'inscription_bapteme'])
                ->withErrors(['campagne' => 'Impossible d\'archiver : fermez la campagne avant son archivage.']);
        }

        $this->service->archiver($campagne, Auth::id());

        return redirect()
            ->route('admin.administration', ['tab' => 'inscription_bapteme'])
            ->with('success', 'Campagne archivée avec succès.');
    }
}
