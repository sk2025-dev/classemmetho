<?php

namespace App\Http\Controllers\PresidentConducteurs;

use App\Http\Controllers\Controller;
use App\Http\Requests\ActesLiturgiques\TransitionActeLiturgiqueRequest;
use App\Models\ActeLiturgique;
use App\Models\User;
use App\Services\ActeLiturgiqueService;
use App\Services\DocumentAuditService;
use App\Services\ProgrammeObsequesService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class LiturgieController extends Controller
{
    public function __construct(
        private ActeLiturgiqueService $service,
        private ProgrammeObsequesService $programme,
    ) {}

    /** Le président des conducteurs corrige / complète le programme d'obsèques. */
    public function updateProgramme(Request $request, int $id)
    {
        $acte = $this->decesActe($id);

        if ($acte->programmeEstClos()) {
            return response()->json(['success' => false, 'message' => 'Le programme est clôturé. Ré-ouvrez-le pour le modifier.'], 422);
        }
        if (in_array($acte->statut, ProgrammeObsequesService::STATUTS_ACTE_BLOQUANTS, true)) {
            return response()->json(['success' => false, 'message' => 'Cette demande ne peut plus être modifiée.'], 422);
        }

        $validated = $request->validate(
            array_merge(['programme_evenements' => ['present', 'array']], $this->programme->rules('programme_evenements')),
            $this->programme->messages('programme_evenements'),
        );

        $acte = $this->programme->apply($acte, $validated['programme_evenements'] ?? []);
        $acte->programme_est_clos = $acte->programmeEstClos();

        return response()->json(['success' => true, 'message' => "Programme d'obsèques enregistré.", 'acte' => $acte]);
    }

    /** Clôture / ré-ouvre le programme d'obsèques. */
    public function clotureProgramme(Request $request, int $id)
    {
        $user = Auth::user();
        $payload = Validator::make($request->all(), [
            'action' => ['required', 'in:CLOTURER,REOUVRIR'],
            'commentaire' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        $acte = $this->decesActe($id);
        $dejaClos = $acte->programmeEstClos();

        if ($payload['action'] === 'CLOTURER' && $dejaClos) {
            return response()->json(['success' => false, 'message' => 'Le programme est déjà clôturé.'], 422);
        }
        if ($payload['action'] === 'REOUVRIR' && !$dejaClos) {
            return response()->json(['success' => false, 'message' => "Le programme n'est pas clôturé."], 422);
        }

        $acte = $this->programme->cloture($acte, $user, $payload['action'], $payload['commentaire'] ?? null);
        $acte->programme_est_clos = $acte->programmeEstClos();

        return response()->json([
            'success' => true,
            'message' => $payload['action'] === 'CLOTURER' ? "Programme d'obsèques clôturé." : "Programme d'obsèques ré-ouvert.",
            'acte' => $acte,
        ]);
    }

    private function decesActe(int $id): ActeLiturgique
    {
        $acte = ActeLiturgique::with(['membre', 'classe', 'historiques.acteur'])->findOrFail($id);
        if (strtolower((string) $acte->type_acte) !== 'deces') {
            abort(response()->json([
                'success' => false,
                'message' => "Le programme d'obsèques concerne uniquement les déclarations de décès.",
            ], 422));
        }

        return $acte;
    }

    /**
     * Suivi des actes (naissance, décès, prière d'intercession, action de
     * grâce, baptême, mariage, première communion) : chronologie des
     * validations (conducteur, président des conducteurs, pasteur) et accès
     * aux fiches PDF.
     */
    public function historique(Request $request)
    {
        $user = Auth::user();
        $types = [
            'bapteme_premiere_communion',
            ActeLiturgique::TYPE_NAISSANCE,
            ActeLiturgique::TYPE_DECES,
            ActeLiturgique::TYPE_PRIERE,
            ActeLiturgique::TYPE_GRACE,
            ActeLiturgique::TYPE_BAPTEME,
            ActeLiturgique::TYPE_MARIAGE,
            ActeLiturgique::TYPE_PREMIERE_COMMUNION,
        ];

        $query = ActeLiturgique::with([
            'membre.family',
            'classe',
            'conducteur' => fn ($q) => $q->withTrashed(),
            'bureauConducteur' => fn ($q) => $q->withTrashed(),
            'pasteur' => fn ($q) => $q->withTrashed(),
            'historiques.acteur' => fn ($q) => $q->withTrashed(),
        ])
            ->whereIn('type_acte', $types)
            ->whereIn('statut', [
                ActeLiturgique::STATUT_TRANSMISE_AU_BUREAU_CONDUCTEUR,
                ActeLiturgique::STATUT_TRANSMISE_AU_PASTEUR,
                ActeLiturgique::STATUT_VALIDEE,
                ActeLiturgique::STATUT_PUBLIEE,
                ActeLiturgique::STATUT_CELEBRE,
                ActeLiturgique::STATUT_TERMINE,
                ActeLiturgique::STATUT_ARCHIVEE,
                ActeLiturgique::STATUT_REFUSEE_PAR_CONDUCTEUR,
                ActeLiturgique::STATUT_REFUSEE_PAR_BUREAU_CONDUCTEUR,
                ActeLiturgique::STATUT_REFUSEE_PAR_PASTEUR,
                ActeLiturgique::STATUT_ANNULEE,
                ActeLiturgique::STATUT_EN_ATTENTE_CONDUCTEUR,
            ]);

        if ($request->filled('filtre_type') || $request->filled('type')) {
            $query->where('type_acte', $request->input('filtre_type', $request->input('type')));
        }

        if ($request->filled('statut')) {
            $query->where('statut', $request->string('statut')->toString());
        }

        if ($request->filled('classe_id')) {
            $query->where('classe_id', (int) $request->integer('classe_id'));
        }

        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());
            $query->where(function ($q) use ($search) {
                $q->where('reference', 'like', "%{$search}%")
                    ->orWhereHas('membre', function ($mq) use ($search) {
                        $mq->where('nom', 'like', "%{$search}%")
                            ->orWhere('prenom', 'like', "%{$search}%")
                            ->orWhereRaw("CONCAT(prenom, ' ', nom) LIKE ?", ["%{$search}%"])
                            ->orWhereRaw("CONCAT(nom, ' ', prenom) LIKE ?", ["%{$search}%"]);
                    });
            });
        }

        $actes = $query->latest()->paginate(10, ['*'], 'page')
            ->through(function (ActeLiturgique $acte) use ($user) {
                return $this->enrichActeWithPermissions($acte, $user);
            });

        // Ensure classe.conducteur is loaded for fallback conducteur display
        $actes->getCollection()->each(function (ActeLiturgique $acte) {
            if (!$acte->relationLoaded('classe')) {
                $acte->load('classe.conducteur');
            } elseif (!$acte->classe?->relationLoaded('conducteur')) {
                $acte->classe->load('conducteur');
            }
        });

        $stepRoles = [
            ActeLiturgique::STATUT_EN_ATTENTE_CONDUCTEUR => 'Conducteur de classe',
            ActeLiturgique::STATUT_TRANSMISE_AU_BUREAU_CONDUCTEUR => 'Conducteur de classe',
            ActeLiturgique::STATUT_REFUSEE_PAR_CONDUCTEUR => 'Conducteur de classe',
            ActeLiturgique::STATUT_TRANSMISE_AU_PASTEUR => 'Bureau des conducteurs',
            ActeLiturgique::STATUT_REFUSEE_PAR_BUREAU_CONDUCTEUR => 'Bureau des conducteurs',
            ActeLiturgique::STATUT_VALIDEE => 'Pasteur',
            ActeLiturgique::STATUT_REFUSEE_PAR_PASTEUR => 'Pasteur',
            ActeLiturgique::STATUT_PUBLIEE => 'Pasteur',
            ActeLiturgique::STATUT_CELEBRE => 'Pasteur',
            ActeLiturgique::STATUT_TERMINE => 'Pasteur',
            ActeLiturgique::STATUT_ARCHIVEE => 'Pasteur',
            ActeLiturgique::STATUT_ANNULEE => 'Pasteur',
        ];

        $ficheAccessibleStatuts = [
            ActeLiturgique::STATUT_TRANSMISE_AU_BUREAU_CONDUCTEUR,
            ActeLiturgique::STATUT_TRANSMISE_AU_PASTEUR,
            ActeLiturgique::STATUT_VALIDEE,
            ActeLiturgique::STATUT_PUBLIEE,
            ActeLiturgique::STATUT_ARCHIVEE,
            ActeLiturgique::STATUT_CELEBRE,
            ActeLiturgique::STATUT_TERMINE,
        ];

        $actes->getCollection()->transform(function (ActeLiturgique $acte) use ($stepRoles, $ficheAccessibleStatuts) {
            $chronologie = $acte->historiques
                ->sortBy('created_at')
                ->map(fn ($h) => [
                    'role'        => $stepRoles[$h->statut_nouveau] ?? 'Acte',
                    'statut'      => $h->statut_nouveau,
                    'statut_label' => ActeLiturgique::getStatutOptions()[$h->statut_nouveau] ?? $h->statut_nouveau,
                    'acteur'      => $h->acteur?->name,
                    'commentaire' => $h->commentaire,
                    'date'        => optional($h->created_at)->toISOString(),
                ])
                ->values();

            $ficheUrl = null;
            if (in_array($acte->type_acte, [
                ActeLiturgique::TYPE_NAISSANCE,
                ActeLiturgique::TYPE_DECES,
                ActeLiturgique::TYPE_BAPTEME,
                ActeLiturgique::TYPE_MARIAGE,
                ActeLiturgique::TYPE_PREMIERE_COMMUNION,
                ActeLiturgique::TYPE_BAPTEME_PREMIERE_COMMUNION,
            ], true)
                && in_array($acte->statut, $ficheAccessibleStatuts, true)
            ) {
                $ficheUrl = route('president_conducteurs.liturgie.fiche_conducteur', $acte->id) . '?preview=1';
            } elseif (in_array($acte->type_acte, [ActeLiturgique::TYPE_PRIERE, ActeLiturgique::TYPE_GRACE], true)
                && in_array($acte->statut, $ficheAccessibleStatuts, true)
            ) {
                // Mêmes règles que pour les autres types : la fiche n'est
                // proposée que lorsque le dossier a atteint ou dépassé le
                // bureau des conducteurs (masqué si encore au niveau initial).
                $ficheUrl = route('president_conducteurs.liturgie.fiche_priere', $acte->id) . '?preview=1';
            }

            // Récupérer le motif de refus
            $motifRefus = $acte->motif_refus;
            $refusePar = $acte->refuse_par;

            // Conducteur affiché : acte.conducteur ?? classe.conducteur
            $conducteurAfficheur = $acte->conducteur ?? $acte->classe?->conducteur;

            // URL vers les sacrements si c'est un dossier de campagne
            $sacrementsUrl = $acte->campagne_id ? route('sacrements.index', ['campagne_id' => $acte->campagne_id, 'edit' => $acte->id]) : null;

            return [
                'id'             => $acte->id,
                'reference'      => $acte->reference,
                'type_acte'      => $acte->type_acte,
                'type_label'     => $acte->type_acte === 'bapteme_premiere_communion' ? 'Baptême + Première communion' : (ActeLiturgique::getTypeOptions()[$acte->type_acte] ?? $acte->type_acte),
                'statut'         => $acte->statut,
                'statut_label'   => ActeLiturgique::getStatutOptions()[$acte->statut] ?? $acte->statut,
                'membre'         => $acte->membre?->name,
                'famille'        => $acte->membre?->family ? ['nom' => $acte->membre->family->nom] : ($acte->family ? ['nom' => $acte->family->nom] : null),
                'classe'         => $acte->classe?->nom,
                'classe_id'      => $acte->classe_id,
                'conducteur'     => $conducteurAfficheur ? ['name' => $conducteurAfficheur->name] : null,
                'date_souhaitee' => $acte->date_souhaitee,
                'created_at'     => optional($acte->created_at)->toISOString(),
                'chronologie'    => $chronologie,
                'fiche_url'      => $ficheUrl,
                'conducteur_nom' => $conducteurAfficheur?->name,
                'bureau_conducteur_nom' => $acte->bureauConducteur?->name,
                'pasteur_nom'    => $acte->pasteur?->name,
                'motif_refus'    => $motifRefus,
                'refuse_par'     => $refusePar,
                'campagne_id'    => $acte->campagne_id,
                'sacrements_url' => $sacrementsUrl,
                'suivi_sacrement'=> $acte->suivi_sacrement,
                'details'        => $acte->details,
            ];
        });

        return response()->json($actes->toArray() + ['classes' => \App\Models\Classe::orderBy('nom')->get(['id', 'nom'])]);
    }

    public function transition(TransitionActeLiturgiqueRequest $request, int $id)
    {
        $user = Auth::user();
        $acte = ActeLiturgique::findOrFail($id);
        $statut = $request->string('statut')->toString();

        // Le Bureau peut uniquement valider (→ pasteur) ou refuser
        $allowed = [
            ActeLiturgique::STATUT_TRANSMISE_AU_PASTEUR,
            ActeLiturgique::STATUT_REFUSEE_PAR_BUREAU_CONDUCTEUR,
        ];

        if (!in_array($statut, $allowed, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Transition non autorisée pour le Bureau des Conducteurs.',
            ], 422);
        }

        if ($acte->statut !== ActeLiturgique::STATUT_TRANSMISE_AU_BUREAU_CONDUCTEUR) {
            return response()->json([
                'success' => false,
                'message' => 'Cet acte n\'est pas en attente de validation du Bureau.',
            ], 422);
        }

        if ($statut === ActeLiturgique::STATUT_REFUSEE_PAR_BUREAU_CONDUCTEUR
            && empty(trim((string) $request->input('commentaire', '')))
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Le motif du refus est obligatoire.',
            ], 422);
        }

        try {
            $updated = $this->service->transitionStatut(
                $acte,
                $statut,
                $user,
                $request->input('commentaire'),
                null
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $message = $statut === ActeLiturgique::STATUT_TRANSMISE_AU_PASTEUR
            ? 'Acte validé et transmis au Pasteur.'
            : 'Acte refusé par le Bureau des Conducteurs.';

        return response()->json([
            'success' => true,
            'message' => $message,
            'acte'    => $updated,
        ]);
    }

    public function fichesRegroupees(Request $request)
    {
        $query = ActeLiturgique::with(['membre', 'family', 'classe', 'conducteur'])
            ->where(fn ($q) => $q->where('est_annonce', false)->orWhereNull('est_annonce'))
            ->whereIn('type_acte', ['bapteme', 'premiere_communion', 'bapteme_premiere_communion'])
            ->whereIn('statut', ['TRANSMISE_AU_BUREAU_CONDUCTEUR', 'TRANSMISE_AU_PASTEUR', 'VALIDEE', 'PUBLIEE', 'ARCHIVEE', 'CELEBRE', 'TERMINE'])
            ->where(function ($q) {
                $q->whereNull('campagne_id')->orWhere(function ($managed) {
                    $managed->whereNotNull('liste_sacrement_id')->where('suivi_sacrement->etape', '!=', 'brouillon');
                });
            });

        // Filtres côté serveur
        if ($request->filled('classe')) {
            $query->whereHas('classe', fn ($q) => $q->where('nom', $request->string('classe')->toString()));
        }
        if ($request->filled('sacrement')) {
            $query->where('type_acte', $request->string('sacrement')->toString());
        }
        if ($request->filled('statut')) {
            $query->where('statut', $request->string('statut')->toString());
        }

        $actes = $query->orderBy('classe_id')->orderBy('id')->paginate(10, ['*'], 'page');

        $campaignYears = \App\Models\CampagneSacrement::whereIn('id', $actes->pluck('campagne_id')->filter())->pluck('annee', 'id');
        $years = $actes->getCollection()->map(fn ($acte) => $campaignYears[$acte->campagne_id] ?? $acte->created_at?->year ?? now()->year)->unique()->sort()->values();
        $title = 'Inscription cours de baptême et première communion — '.($years->isEmpty() ? now()->year : $years->implode(' / '));
        $rows = $actes->getCollection()->map(fn ($acte) => [
            'id' => $acte->id, 'reference' => $acte->reference,
            'candidat' => trim(($acte->membre?->prenom ?? '').' '.($acte->membre?->nom ?? '')),
            'contact' => collect([$acte->details['telephone'] ?? null, $acte->details['telephone2'] ?? null])->filter(fn ($value) => trim((string) $value) !== '')->unique()->implode(' / ') ?: ($acte->membre?->telephone ?: ($acte->family?->telephone ?: '—')),
            'classe' => $acte->classe?->nom ?? 'Non renseignée',
            'conducteur' => $acte->conducteur?->name ?? 'Non renseigné',
            'type' => $acte->type_acte === 'bapteme_premiere_communion' ? 'Baptême + Première communion' : (ActeLiturgique::getTypeOptions()[$acte->type_acte] ?? $acte->type_acte),
            'statut' => ActeLiturgique::getStatutOptions()[$acte->statut] ?? $acte->statut,
            'date' => $acte->date_souhaitee?->format('d/m/Y') ?? '—',
        ]);

        if ($request->boolean('pdf')) {
            // Pour le PDF, charger toutes les données sans pagination
            $allActes = ActeLiturgique::with(['membre', 'family', 'classe', 'conducteur'])
                ->where(fn ($q) => $q->where('est_annonce', false)->orWhereNull('est_annonce'))
                ->whereIn('type_acte', ['bapteme', 'premiere_communion', 'bapteme_premiere_communion'])
                ->whereIn('statut', ['TRANSMISE_AU_BUREAU_CONDUCTEUR', 'TRANSMISE_AU_PASTEUR', 'VALIDEE', 'PUBLIEE', 'ARCHIVEE', 'CELEBRE', 'TERMINE'])
                ->where(function ($q) {
                    $q->whereNull('campagne_id')->orWhere(function ($managed) {
                        $managed->whereNotNull('liste_sacrement_id')->where('suivi_sacrement->etape', '!=', 'brouillon');
                    });
                })->orderBy('classe_id')->orderBy('id')->get();
            $allCampaignYears = \App\Models\CampagneSacrement::whereIn('id', $allActes->pluck('campagne_id')->filter())->pluck('annee', 'id');
            $allYears = $allActes->map(fn ($acte) => $allCampaignYears[$acte->campagne_id] ?? $acte->created_at?->year ?? now()->year)->unique()->sort()->values();
            $allTitle = 'Inscription cours de baptême et première communion — '.($allYears->isEmpty() ? now()->year : $allYears->implode(' / '));
            $allRows = $allActes->map(fn ($acte) => [
                'id' => $acte->id, 'reference' => $acte->reference,
                'candidat' => trim(($acte->membre?->prenom ?? '').' '.($acte->membre?->nom ?? '')),
                'contact' => collect([$acte->details['telephone'] ?? null, $acte->details['telephone2'] ?? null])->filter(fn ($value) => trim((string) $value) !== '')->unique()->implode(' / ') ?: ($acte->membre?->telephone ?: ($acte->family?->telephone ?: '—')),
                'classe' => $acte->classe?->nom ?? 'Non renseignée',
                'conducteur' => $acte->conducteur?->name ?? 'Non renseigné',
                'type' => $acte->type_acte === 'bapteme_premiere_communion' ? 'Baptême + Première communion' : (ActeLiturgique::getTypeOptions()[$acte->type_acte] ?? $acte->type_acte),
                'statut' => ActeLiturgique::getStatutOptions()[$acte->statut] ?? $acte->statut,
                'date' => $acte->date_souhaitee?->format('d/m/Y') ?? '—',
            ]);
            DocumentAuditService::recordForMany($allActes->pluck('id'), 'Fiches regroupées baptême / première communion', null, 'export', Auth::user());

            return Pdf::loadView('pdf.fiches-conducteurs-regroupees', ['rows' => $allRows, 'title' => $allTitle, 'logoDataUri' => $this->buildImageDataUri(public_path('images/logo.png')), 'methoDataUri' => $this->buildImageDataUri(public_path('images/metho.jpg'))])->setPaper('a4', 'landscape')->download('fiche-bapteme-premiere-communion-toutes-classes.pdf');
        }

        return response()->json([
            'fiches' => $rows,
            'title' => $title,
            'pagination' => [
                'current_page' => $actes->currentPage(),
                'last_page' => $actes->lastPage(),
                'per_page' => $actes->perPage(),
                'total' => $actes->total(),
            ],
        ]);
    }

    public function ficheConducteur(Request $request, int $id)
    {
        $user = Auth::user();
        $acte = ActeLiturgique::with([
            'createur.classe', 'createur.family', 'family.ville',
            'classe.conducteur', 'conducteur', 'bureauConducteur', 'pasteur',
            'membre.family', 'membre.classe',
        ])
            ->where(fn ($q) => $q->where('est_annonce', false)->orWhereNull('est_annonce'))
            ->whereNotIn('type_acte', ActeLiturgique::ANNOUNCE_TYPES)
            ->findOrFail($id);

        // Utiliser le service centralisé pour l'autorisation : TOUS les types utilisent authorizeFicheDownload
        // car cet endpoint retourne la "fiche conducteur" (fiche reçue du conducteur), pas le certificat final.
        // Le certificat final (après célébration) utilise authorizeCertificateDownload via un autre endpoint.
        $this->service->authorizeFicheDownload($user, $acte);

        $logoDataUri  = $this->buildImageDataUri(public_path('images/logo.png'));
        $methoDataUri = $this->buildImageDataUri(public_path('images/metho.jpg'));

        $view = match ($acte->type_acte) {
            ActeLiturgique::TYPE_NAISSANCE => 'pdf.fiche-naissance',
            ActeLiturgique::TYPE_DECES     => 'pdf.fiche-deces',
            ActeLiturgique::TYPE_MARIAGE   => 'pdf.fiche-pasteur_mariage',
            ActeLiturgique::TYPE_BAPTEME   => 'pdf.fiche-pasteur-bapteme',
            default                        => 'pdf.fiche-acte-conducteur',
        };

        $pdfData = match ($view) {
            'pdf.fiche-naissance', 'pdf.fiche-deces' => [
                'acte'        => $acte,
                'logoDataUri' => $logoDataUri,
                'methoDataUri' => $methoDataUri,
            ],
            'pdf.fiche-pasteur_mariage', 'pdf.fiche-pasteur-bapteme' => [
                'actes'         => collect([$acte]),
                'logoDataUri'   => $logoDataUri,
                'methoDataUri'  => $methoDataUri,
                'documentLabel' => $view === 'pdf.fiche-pasteur_mariage' ? 'Fiche finale du mariage' : 'Fiche finale du baptême',
                'generatedAt'   => $acte->updated_at ?? now(),
            ],
            default => [
                'acte'          => $acte,
                'actes'         => [$acte],
                'logoDataUri'   => $logoDataUri,
                'generatedBy'   => $acte->conducteur ?? $acte->classe?->conducteur,
                'generatedAt'   => $acte->updated_at ?? now(),
                'documentLabel' => 'Fiche reçue du conducteur',
            ],
        };

        try {
            $pdf = Pdf::loadView($view, $pdfData)->setPaper('a4', 'portrait');
        } catch (\Throwable $e) {
            Log::error('PDF fiche-conducteur (president_conducteurs)', [
                'acte_id'   => $acte->id,
                'type_acte' => $acte->type_acte,
                'view'      => $view,
                'error'     => $e->getMessage(),
            ]);
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }

        $filename = 'fiche-conducteur-' . ($acte->reference ?: ('acte-' . $acte->id)) . '.pdf';

        if ($request->query('preview')) {
            // Aperçu en ligne : tracé dans l'historique comme les téléchargements
            DocumentAuditService::record($acte->id, 'Fiche reçue du conducteur', null, 'apercu', $user);
        } else {
            DocumentAuditService::record($acte->id, 'Fiche reçue du conducteur', null, 'telechargement', $user);
        }

        return $request->query('preview') ? $pdf->stream($filename) : $pdf->download($filename);
    }

    public function fichePriere(Request $request, int $id)
    {
        $user = Auth::user();
        $acte = ActeLiturgique::with([
            'createur', 'family', 'conducteur', 'bureauConducteur', 'pasteur', 'membre.classe', 'classe', 'historiques.acteur',
        ])
            ->where('est_annonce', true)
            ->findOrFail($id);

        // Utiliser le service centralisé pour l'autorisation (fiche pour les annonces/prières)
        $this->service->authorizeFicheDownload($user, $acte);

        $logoDataUri  = $this->buildImageDataUri(public_path('images/logo.png'));
        $methoDataUri = $this->buildImageDataUri(public_path('images/metho.jpg'));
        $conducteurSig = $this->resolveSignatureDataUri($acte->conducteur);
        $bureauSig     = $this->resolveSignatureDataUri($acte->bureauConducteur);
        $pasteurSig    = $this->resolveSignatureDataUri($acte->pasteur);

        $pdf = Pdf::loadView('pdf.fiche-demande', [
            'acte'                              => $acte,
            'logoDataUri'                       => $logoDataUri,
            'methoDataUri'                      => $methoDataUri,
            'signatureConducteurDataUri'        => $conducteurSig,
            'signatureBureauConducteurDataUri'  => $bureauSig,
            'signaturePasteurDataUri'           => $pasteurSig,
        ])->setPaper('a4', 'portrait');

        $ref = $acte->reference ?? $acte->id;
        $filename = "Fiche-Priere_{$ref}.pdf";

        if ($request->query('preview')) {
            // Aperçu en ligne : tracé dans l'historique comme les téléchargements
            DocumentAuditService::record($acte->id, 'Fiche de prière', null, 'apercu', $user);
        } else {
            DocumentAuditService::record($acte->id, 'Fiche de prière', null, 'telechargement', $user);
        }

        return $request->query('preview') ? $pdf->stream($filename) : $pdf->download($filename);
    }

    private function resolveSignatureDataUri(?User $user): ?string
    {
        if (!$user || !$user->signature_path) return null;
        if (!Storage::disk('public')->exists($user->signature_path)) return null;
        return $this->buildImageDataUri(Storage::disk('public')->path($user->signature_path));
    }

    private function buildImageDataUri(string $path): ?string
    {
        if (!file_exists($path)) return null;
        $type = pathinfo($path, PATHINFO_EXTENSION);
        $data = file_get_contents($path);
        if ($data === false) return null;
        return 'data:image/' . $type . ';base64,' . base64_encode($data);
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

        return $acte;
    }
}
