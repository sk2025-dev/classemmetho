<?php

namespace App\Http\Controllers\Conducteur;

use App\Http\Controllers\Controller;
use App\Http\Requests\ActesLiturgiques\StoreActeLiturgiqueRequest;
use App\Http\Requests\ActesLiturgiques\TransitionActeLiturgiqueRequest;
use App\Models\ActeLiturgique;
use App\Models\User;
use App\Services\ActeLiturgiqueService;
use App\Services\CampagneSacrementService;
use App\Services\ProgrammeObsequesService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Barryvdh\DomPDF\Facade\Pdf;
use Inertia\Inertia;

class LiturgieController extends Controller
{
    public function __construct(
        private ActeLiturgiqueService $service,
        private ProgrammeObsequesService $programme,
        private CampagneSacrementService $campagneSacrement,
    ) {}

    public function index(Request $request)
    {
        $user = Auth::user();
        $classIds = $user->getManagedClasses()->pluck('id')->toArray();

        $query = ActeLiturgique::with(['membre', 'classe', 'historiques.acteur', 'createur', 'conducteur'])
            ->whereIn('classe_id', $classIds)
            // ne pas mélanger les annonces dans les actes liturgiques
            ->whereNotIn('type_acte', ActeLiturgique::ANNOUNCE_TYPES)
            ->latest();

        if ($request->filled('statut')) {
            $query->where('statut', $request->string('statut')->toString());
        }

        $conducteurId = $user->id;
        $actes = $query->get()->map(function (ActeLiturgique $acte) use ($conducteurId, $user) {
            $acte->demandeur_is_conducteur = $acte->created_by === $conducteurId;
            $acte->programme_est_clos = strtoupper((string) (($acte->details['programme_statut'] ?? 'OUVERT'))) === 'CLOS';
            return $this->enrichActeWithPermissions($acte, $user);
        });

        // Récupérer les annonces paroissiales (flash info) et demandes de prière séparément
        $annoncesParoissiales = ActeLiturgique::with(['createur', 'family', 'membre'])
            ->annoncesParoissiales()
            ->where(function ($q) use ($classIds) {
                $q->whereIn('classe_id', $classIds)
                    ->orWhereNull('classe_id');
            })
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function (ActeLiturgique $acte) use ($user) {
                return $this->enrichActeWithPermissions($acte, $user);
            });

        $demandesPriere = ActeLiturgique::with(['createur', 'family', 'membre'])
            ->prieresFamiliales()
            ->where(function ($q) use ($classIds) {
                $q->whereIn('classe_id', $classIds)
                    ->orWhereNull('classe_id');
            })
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function (ActeLiturgique $acte) use ($user) {
                return $this->enrichActeWithPermissions($acte, $user);
            });

        // Pour compatibilité : annonces = union des deux
        $annonces = $annoncesParoissiales->merge($demandesPriere);

        $columns = ['id', 'nom', 'prenom', 'classe_id', 'genre'];
        $optionalColumns = ['date_naissance', 'lieu_naissance', 'pere', 'mere'];
        foreach ($optionalColumns as $col) {
            if (Schema::hasColumn('users', $col)) {
                $columns[] = $col;
            }
        }

        $familyMembers = User::query()
            ->whereIn('classe_id', $classIds)
            ->with('classe', 'sacrements')
            ->select($columns)
            ->orderBy('prenom')
            ->orderBy('nom')
            ->get()
            ->map(function ($member) {
                if (!empty($member->date_naissance)) {
                    $member->date_naissance = $member->date_naissance->format('Y-m-d');
                }
                return $member;
            });

        $calendarStatuses = [
            ActeLiturgique::STATUT_VALIDEE,
            ActeLiturgique::STATUT_PUBLIEE,
            ActeLiturgique::STATUT_ARCHIVEE,
            ActeLiturgique::STATUT_CELEBRE,
            ActeLiturgique::STATUT_TERMINE,
        ];

        $calendarEvents = ActeLiturgique::with(['membre', 'classe'])
            ->whereIn('classe_id', $classIds)
            ->where('type_acte', ActeLiturgique::TYPE_MARIAGE)
            ->whereIn('statut', $calendarStatuses)
            ->whereNotNull('date_souhaitee')
            ->orderBy('date_souhaitee', 'asc')
            ->get()
            ->map(function (ActeLiturgique $acte) {
                $date = $acte->date_souhaitee;
                if (!$date) {
                    return null;
                }
                $details = (array) ($acte->details ?? []);
                return [
                    'id' => $acte->id,
                    'date' => $date->format('Y-m-d'),
                    'reference' => $acte->reference,
                    'statut' => $acte->statut,
                    'ceremonie_statut' => $details['ceremonie_statut'] ?? null,
                    'details' => [
                        'conjoint_prenom'  => $details['conjoint_prenom']  ?? null,
                        'conjoint_nom'     => $details['conjoint_nom']     ?? null,
                        'epoux_prenom'     => $details['epoux_prenom']     ?? null,
                        'epoux_nom'        => $details['epoux_nom']        ?? null,
                        'conjoint_1'       => $details['conjoint_1']       ?? null,
                        'conjoint_2'       => $details['conjoint_2']       ?? null,
                        'lieu_ceremonie'   => $details['lieu_ceremonie']   ?? null,
                        'lieu'             => $details['lieu']             ?? null,
                    ],
                    'membre' => [
                        'id' => $acte->membre?->id,
                        'prenom' => $acte->membre?->prenom,
                        'nom' => $acte->membre?->nom,
                    ],
                    'classe' => [
                        'id' => $acte->classe?->id,
                        'nom' => $acte->classe?->nom,
                    ],
                ];
            })
            ->filter()
            ->values();

        $flashInfoPropres = ActeLiturgique::annonces()
            ->whereNull('family_id')
            ->where('created_by', $user->id)
            // 'annonce' : type créé par AnnonceController@storeFlashInfo.
            ->whereIn('type_acte', ['annonce', 'generale', 'flash_info'])
            ->whereNotNull('details->titre')
            ->latest()
            ->get(['id', 'reference', 'statut', 'details', 'date_publication', 'date_expiration', 'created_at', 'classe_id'])
            ->map(function (ActeLiturgique $acte) use ($user) {
                return $this->enrichActeWithPermissions($acte, $user);
            });

        return Inertia::render('Conducteur/Liturgie/Index', [
            'actes' => $actes,
            'annonces' => $annonces,
            'familyMembers' => $familyMembers,
            'classes' => $user->getManagedClasses()->values(),
            'calendarEvents' => $calendarEvents,
            'flashInfoPropres' => $flashInfoPropres,
            'authUserId' => $conducteurId,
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

        return $acte;
    }

    public function store(StoreActeLiturgiqueRequest $request)
    {
        $user = Auth::user();
        $payload = $request->validated();
        $payload['created_by'] = $user->id;
        $payload['conducteur_id'] = $user->id;
        $payload['statut'] = 'TRANSMISE_AU_BUREAU_CONDUCTEUR';

        if (empty($payload['classe_id']) && $user->classe_id) {
            $payload['classe_id'] = $user->classe_id;
        }

        try {
            $this->campagneSacrement->assertAcceptsInscription($payload['type_acte'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $acte = $this->service->create($payload, $user)->load(['membre', 'classe', 'historiques.acteur']);

        return response()->json([
            'success' => true,
            'message' => 'Acte créé et transmis au Bureau des Conducteurs.',
            'acte' => $acte,
        ]);
    }

    public function transition(TransitionActeLiturgiqueRequest $request, int $id)
    {
        $user = Auth::user();
        $classIds = $user->getManagedClasses()->pluck('id')->toArray();

        $acte = ActeLiturgique::whereIn('classe_id', $classIds)->findOrFail($id);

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

    /**
     * Le conducteur (ou le président des conducteurs via son propre contrôleur)
     * corrige / complète le programme d'obsèques d'une annonce de décès.
     */
    public function updateProgramme(Request $request, int $id)
    {
        $user = Auth::user();
        $acte = $this->findDecesActeForConducteur($user, $id);

        if ($acte->programmeEstClos()) {
            return response()->json([
                'success' => false,
                'message' => 'Le programme est clôturé. Ré-ouvrez-le pour le modifier.',
            ], 422);
        }

        if (in_array($acte->statut, ProgrammeObsequesService::STATUTS_ACTE_BLOQUANTS, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Cette demande ne peut plus être modifiée.',
            ], 422);
        }

        $validated = $request->validate(
            array_merge(
                ['programme_evenements' => ['present', 'array']],
                $this->programme->rules('programme_evenements'),
            ),
            $this->programme->messages('programme_evenements'),
        );

        $acte = $this->programme->apply($acte, $validated['programme_evenements'] ?? []);
        $acte->programme_est_clos = $acte->programmeEstClos();

        return response()->json([
            'success' => true,
            'message' => "Programme d'obsèques enregistré.",
            'acte' => $acte,
        ]);
    }

    /**
     * Clôture ou ré-ouvre le programme d'obsèques d'une annonce de décès.
     */
    public function clotureProgramme(Request $request, int $id)
    {
        $user = Auth::user();

        $payload = Validator::make($request->all(), [
            'action' => ['required', 'in:CLOTURER,REOUVRIR'],
            'commentaire' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        $acte = $this->findDecesActeForConducteur($user, $id);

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
            'message' => $payload['action'] === 'CLOTURER'
                ? "Programme d'obsèques clôturé."
                : "Programme d'obsèques ré-ouvert.",
            'acte' => $acte,
        ]);
    }

    private function findDecesActeForConducteur(User $user, int $id): ActeLiturgique
    {
        $classIds = $user->getManagedClasses()->pluck('id')->toArray();

        $acte = ActeLiturgique::with(['membre', 'classe', 'historiques.acteur'])
            ->where(function ($q) use ($classIds) {
                $q->whereIn('classe_id', $classIds)->orWhereNull('classe_id');
            })
            ->findOrFail($id);

        if (strtolower((string) $acte->type_acte) !== 'deces') {
            abort(response()->json([
                'success' => false,
                'message' => "Le programme d'obsèques concerne uniquement les déclarations de décès.",
            ], 422));
        }

        return $acte;
    }

    public function decisionCeremonie(Request $request, int $id)
    {
        $user = Auth::user();
        $classIds = $user->getManagedClasses()->pluck('id')->toArray();

        $payload = Validator::make($request->all(), [
            'statut' => ['required', 'in:CEREMONIE_TRANSMISE_AU_PASTEUR,CEREMONIE_REFUSEE_PAR_CONDUCTEUR'],
            'commentaire' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        if (
            $payload['statut'] === 'CEREMONIE_REFUSEE_PAR_CONDUCTEUR'
            && empty(trim((string) ($payload['commentaire'] ?? '')))
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Le motif du refus est obligatoire.',
            ], 422);
        }

        $acte = ActeLiturgique::with(['membre', 'classe', 'historiques.acteur'])
            ->whereIn('classe_id', $classIds)
            ->findOrFail($id);

        if (strtolower((string) $acte->type_acte) !== 'mariage') {
            return response()->json([
                'success' => false,
                'message' => 'Cette validation de cérémonie concerne uniquement les mariages.',
            ], 422);
        }

        $details = (array) ($acte->details ?? []);
        if (($details['ceremonie_statut'] ?? null) !== 'CEREMONIE_SOUMISE_AU_CONDUCTEUR') {
            return response()->json([
                'success' => false,
                'message' => 'Aucune demande de date en attente du conducteur pour ce dossier.',
            ], 422);
        }

        $details['ceremonie_statut'] = $payload['statut'];
        $details['ceremonie_commentaire_conducteur'] = $payload['commentaire'] ?? null;
        $details['ceremonie_decision_conducteur_at'] = now()->toISOString();

        if ($payload['statut'] === 'CEREMONIE_TRANSMISE_AU_PASTEUR') {
            $details['ceremonie_transmise_pasteur_at'] = now()->toISOString();
        }

        $acte->update([
            'details' => $details,
            'conducteur_id' => $user->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => $payload['statut'] === 'CEREMONIE_TRANSMISE_AU_PASTEUR'
                ? 'La date choisie a ete transmise au pasteur.'
                : 'La demande de date a ete refusee.',
            'acte' => $acte->fresh(['membre', 'classe', 'historiques.acteur']),
        ]);
    }

    public function certificat(int $id)
    {
        $user = Auth::user();
        $classIds = $user->getManagedClasses()->pluck('id')->toArray();

        $acte = ActeLiturgique::with(['membre', 'classe', 'conducteur', 'pasteur'])
            ->whereIn('classe_id', $classIds)
            ->findOrFail($id);

        $typeActe = strtolower((string) $acte->type_acte);
        $typesFiche = ['naissance', 'deces'];
        $typesCertificat = ['bapteme', 'mariage'];

        // Utiliser le service centralisé pour l'autorisation
        if (in_array($typeActe, $typesFiche, true)) {
            $this->service->authorizeFicheDownload($user, $acte);
        } else {
            $this->service->authorizeCertificateDownload($user, $acte);
        }

        if (in_array($typeActe, $typesFiche, true)) {
            $logoDataUri = $this->buildImageDataUri(public_path('images/logo.png'));
            $methoDataUri = $this->buildImageDataUri(public_path('images/metho.jpg'));
            $view = $typeActe === 'naissance' ? 'pdf.fiche-naissance' : 'pdf.fiche-demande';

            try {
                $pdf = Pdf::loadView($view, [
                    'acte' => $acte,
                    'logoDataUri' => $logoDataUri,
                    'methoDataUri' => $methoDataUri,
                ])->setPaper('a4', 'portrait');

                $filename = 'fiche-' . ($acte->reference ?: ('acte-' . $acte->id)) . '.pdf';

                return $pdf->download($filename);
            } catch (\Throwable $e) {
                Log::error('Echec generation fiche conducteur (certificat method)', [
                    'acte_id' => $acte->id,
                    'type_acte' => $typeActe,
                    'view' => $view,
                    'error' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ]);

                return response()->json([
                    'error' => 'Erreur generation fiche',
                    'message' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'view' => $view,
                    'acte_id' => $acte->id,
                ], 500);
            }
        }

        if (!in_array($typeActe, $typesCertificat, true)) {
            abort(422, 'Un certificat PDF est disponible uniquement pour les actes de baptême et mariage.');
        }

        $pasteurSignature = $acte->pasteur?->signature_path && Storage::disk('public')->exists($acte->pasteur->signature_path)
            ? Storage::disk('public')->path($acte->pasteur->signature_path)
            : null;
        $conducteurSignature = $acte->conducteur?->signature_path && Storage::disk('public')->exists($acte->conducteur->signature_path)
            ? Storage::disk('public')->path($acte->conducteur->signature_path)
            : null;

        $signaturePath = $pasteurSignature ?: $conducteurSignature;
        $signatureName = $pasteurSignature
            ? (trim(($acte->pasteur->prenom ?? '') . ' ' . ($acte->pasteur->nom ?? '')) ?: null)
            : (trim(($acte->conducteur->prenom ?? '') . ' ' . ($acte->conducteur->nom ?? '')) ?: null);
        $signatureRole = $pasteurSignature ? 'Pasteur Principal' : 'Conducteur';

        $qrUrl = $acte->reference
            ? url('/certificat/verification/' . $acte->reference)
            : url('/certificat/verification/' . $acte->id);
        $qrDataUri = $this->buildQrDataUri($qrUrl);
        if (empty($qrDataUri)) {
            $remote = 'https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=' . urlencode($qrUrl);
            $img = @file_get_contents($remote);
            if ($img !== false) {
                $qrDataUri = 'data:image/png;base64,' . base64_encode($img);
            } else {
                $qrDataUri = null;
            }
        }
        $logoDataUri = $this->buildImageDataUri(public_path('images/logo.png'));
        $scanDataUri = $this->buildImageDataUri(public_path('images/scan.png'))
            ?? $this->buildImageDataUri(public_path('images/image.png'));

        try {
            $pdf = Pdf::loadView('pdf.acte-liturgique-certificat', [
                'acte' => $acte,
                'signaturePath' => $signaturePath,
                'signatureName' => $signatureName,
                'signatureRole' => $signatureRole,
                'qrDataUri' => $qrDataUri,
                'logoDataUri' => $logoDataUri,
                'scanDataUri' => $scanDataUri,
            ])->setPaper('a4', 'landscape');

            $filename = 'certificat-' . ($acte->reference ?: ('acte-' . $acte->id)) . '.pdf';

            return $pdf->download($filename);
        } catch (\Throwable $e) {
            Log::error('Echec generation certificat conducteur', [
                'acte_id' => $acte->id,
                'type_acte' => $typeActe,
                'view' => 'pdf.acte-liturgique-certificat',
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'error' => 'Erreur generation certificat',
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'view' => 'pdf.acte-liturgique-certificat',
                'acte_id' => $acte->id,
            ], 500);
        }
    }

    public function ficheConducteur(Request $request, int $id)
    {
        $user = Auth::user();
        $classIds = $user->getManagedClasses()->pluck('id')->toArray();

        $requestedIds = array_filter(array_unique(array_map('intval', explode(',', $request->query('ids', '')))));
        if (!in_array($id, $requestedIds, true)) {
            $requestedIds[] = $id;
        }

        $logoDataUri = $this->buildImageDataUri(public_path('images/logo.png'));
        $methoDataUri = $this->buildImageDataUri(public_path('images/metho.jpg'));

        if (count($requestedIds) > 1) {
            $actes = ActeLiturgique::with([
                'createur.classe',
                'createur.family',
                'family.ville',
                'classe.conducteur',
                'conducteur',
                'pasteur',
                'membre.family',
                'membre.classe',
            ])
                ->whereNotIn('type_acte', ActeLiturgique::ANNOUNCE_TYPES)
                ->whereIn('classe_id', $classIds)
                ->whereIn('id', $requestedIds)
                ->get();

            if ($actes->count() !== count($requestedIds)) {
                abort(404, 'Certaines demandes de fiche sont introuvables.');
            }

            try {
                $pdf = Pdf::loadView('pdf.fiche-acte-conducteur', [
                    'actes' => $actes,
                    'logoDataUri' => $logoDataUri,
                    'generatedBy' => $user,
                    'generatedAt' => now(),
                    'documentLabel' => 'Fiche du conducteur',
                ])->setPaper('a4', 'portrait');

                $filename = 'fiche-conducteur-' . ($actes->first()->reference ?: ('acte-' . $actes->first()->id)) . '.pdf';

                if ($request->query('preview')) {
                    return $pdf->stream($filename);
                }

                return $pdf->download($filename);
            } catch (\Throwable $e) {
                Log::error('Echec generation fiche-acte-conducteur (multi-actes)', [
                    'requested_ids' => $requestedIds,
                    'error' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ]);

                return response()->json([
                    'error' => 'Erreur generation fiche conducteur',
                    'message' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'view' => 'pdf.fiche-acte-conducteur',
                ], 500);
            }
        }

        $acte = ActeLiturgique::with([
            'createur.classe',
            'createur.family',
            'family.ville',
            'classe.conducteur',
            'conducteur',
            'pasteur',
            'membre.family',
            'membre.classe',
        ])
            ->whereNotIn('type_acte', ActeLiturgique::ANNOUNCE_TYPES)
            ->whereIn('classe_id', $classIds)
            ->findOrFail($id);

        $view = $acte->type_acte === 'naissance'
            ? 'pdf.fiche-naissance'
            : ($acte->type_acte === 'deces' ? 'pdf.fiche-deces' : 'pdf.fiche-acte-conducteur');

        $conducteurSignatureDataUri = null;
        if ($acte->conducteur?->signature_path && Storage::disk('public')->exists($acte->conducteur->signature_path)) {
            $conducteurSignatureDataUri = $this->buildImageDataUri(Storage::disk('public')->path($acte->conducteur->signature_path));
        }
        $pasteurSignatureDataUri = null;
        if ($acte->pasteur?->signature_path && Storage::disk('public')->exists($acte->pasteur->signature_path)) {
            $pasteurSignatureDataUri = $this->buildImageDataUri(Storage::disk('public')->path($acte->pasteur->signature_path));
        }

        $pdfData = [
            'acte' => $acte,
            'logoDataUri' => $logoDataUri,
            'conducteurSignatureDataUri' => $conducteurSignatureDataUri,
            'pasteurSignatureDataUri' => $pasteurSignatureDataUri,
            'generatedBy' => $user,
            'generatedAt' => now(),
            'documentLabel' => 'Fiche du conducteur',
        ];

        if ($acte->type_acte === 'naissance') {
            $pdfData['methoDataUri'] = $methoDataUri;
        }

        try {
            $pdf = Pdf::loadView($view, $pdfData)
                ->setPaper('a4', 'portrait');

            $filename = 'fiche-conducteur-' . ($acte->reference ?: ('acte-' . $acte->id)) . '.pdf';

            if ($request->query('preview')) {
                return $pdf->stream($filename);
            }

            return $pdf->download($filename);
        } catch (\Throwable $e) {
            Log::error('Echec generation fiche-conducteur (simple-acte)', [
                'acte_id' => $acte->id,
                'type_acte' => $acte->type_acte,
                'view' => $view,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'error' => 'Erreur generation fiche conducteur',
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'view' => $view,
                'acte_id' => $acte->id,
            ], 500);
        }
    }

    public function envoyerFiche(Request $request)
    {
        $payload = $request->validate([
            'destinataire' => ['required', 'email'],
            'subject' => ['nullable', 'string', 'max:255'],
            'message' => ['nullable', 'string', 'max:2000'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $user = Auth::user();
        $classIds = $user->getManagedClasses()->pluck('id')->toArray();
        $acteIds = array_filter(
            array_unique(array_map('intval', $payload['ids'] ?? [])),
        );

        if (empty($acteIds)) {
            return response()->json([
                'success' => false,
                'message' => 'Aucune demande valide sélectionnée.',
            ], 422);
        }

        $actes = ActeLiturgique::with([
            'createur.classe',
            'createur.family',
            'family.ville',
            'classe.conducteur',
            'conducteur',
            'pasteur',
            'membre.family',
            'membre.classe',
            'historiques.acteur',
        ])
            ->where('type_acte', ActeLiturgique::TYPE_MARIAGE)
            ->whereIn('classe_id', $classIds)
            ->whereIn('id', $acteIds)
            ->get();

        if ($actes->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Aucune fiche de mariage trouvée pour votre classe.',
            ], 404);
        }

        $logoDataUri = $this->buildImageDataUri(public_path('images/logo.png'));
        $pdf = Pdf::loadView('pdf.fiche-acte-conducteur', [
            'actes' => $actes,
            'logoDataUri' => $logoDataUri,
            'generatedBy' => $user,
            'generatedAt' => now(),
            'documentLabel' => 'Fiche finale des mariages',
        ])->setPaper('a4', 'portrait');

        $filename = 'fiche-finale-mariages-' . now()->format('Ymd-His') . '.pdf';
        $mailSubject = trim((string) ($payload['subject'] ?? '')) ?: 'Fiche finale des mariages';
        $mailMessage = trim((string) ($payload['message'] ?? ''))
            ?: "Bonjour,\n\nVeuillez trouver en pièce jointe la fiche finale des mariages.\n\nBien cordialement.";

        try {
            Mail::raw($mailMessage, function ($message) use ($payload, $mailSubject, $pdf, $filename) {
                $message
                    ->to($payload['destinataire'])
                    ->subject($mailSubject)
                    ->attachData($pdf->output(), $filename, [
                        'mime' => 'application/pdf',
                    ]);
            });
        } catch (\Throwable $e) {
            Log::error('Echec envoi fiche finale mariage (conducteur)', [
                'acte_ids' => $acteIds,
                'destinataire' => $payload['destinataire'] ?? null,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Impossible d’envoyer l’email pour le moment.',
            ], 500);
        }

        $actes->each(function (ActeLiturgique $acte) use ($payload, $user) {
            $details = (array) ($acte->details ?? []);
            $details['fiche_conducteur_envoyee'] = true;
            $details['fiche_conducteur_envoyee_at'] = now()->toISOString();
            $details['fiche_conducteur_destinataire'] = $payload['destinataire'] ?? null;
            $details['fiche_conducteur_envoyee_par'] = $user->id;
            $acte->update(['details' => $details]);
        });

        $updatedActes = ActeLiturgique::with(['membre', 'classe', 'family', 'historiques.acteur'])
            ->whereIn('id', $actes->pluck('id')->toArray())
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Fiche envoyée avec succès depuis l’application.',
            'actes' => $updatedActes,
        ]);
    }

    /**
     * Download a PDF sheet for the acte/prayer after pastor validation.
     */
    public function fiche(Request $request, int $id)
    {
        $user = Auth::user();
        $classIds = $user->getManagedClasses()->pluck('id')->toArray();

        $acte = ActeLiturgique::with(['createur', 'family', 'conducteur', 'pasteur', 'membre', 'classe'])
            ->whereNotIn('type_acte', ActeLiturgique::ANNOUNCE_TYPES)
            ->where(function ($q) use ($classIds) {
                $q->whereIn('classe_id', $classIds)
                    ->orWhereNull('classe_id');
            })
            ->findOrFail($id);

        // PDF disponible après transmission au pasteur ou validation
        if (!in_array($acte->statut, ['SOUMISE', 'EN_ATTENTE_CONDUCTEUR', 'TRANSMISE_AU_BUREAU_CONDUCTEUR', 'TRANSMISE_AU_PASTEUR', 'VALIDEE', 'PUBLIEE', 'ARCHIVEE', 'CELEBRE', 'TERMINE'], true)) {
            abort(403, 'La fiche PDF est disponible après transmission au pasteur.');
        }

        $logoDataUri = $this->buildImageDataUri(public_path('images/logo.png'));
        $typeActe = strtolower((string) $acte->type_acte);
        $view = $typeActe === 'naissance'
            ? 'pdf.fiche-naissance'
            : ($typeActe === 'deces' ? 'pdf.fiche-deces' : 'pdf.fiche-demande');

        try {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView($view, [
                'acte' => $acte,
                'logoDataUri' => $logoDataUri,
            ])
                ->setPaper('a4', 'portrait');
        } catch (\Throwable $e) {
            Log::error('Echec generation fiche conducteur (vue principale)', [
                'acte_id' => $acte->id,
                'type_acte' => $typeActe,
                'view' => $view,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            // TEMPORAIRE: retourner l'erreur directement pour debug en prod
            return response()->json([
                'error' => 'Erreur generation PDF',
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'view' => $view,
                'acte_id' => $acte->id,
            ], 500);
        }

        $prefix = $acte->type_acte === 'priere' ? 'Priere' : 'Acte';
        $filename = "{$prefix}_{$acte->reference}.pdf";

        if ($request->query('preview')) {
            return $pdf->stream($filename);
        }

        return $pdf->download($filename);
    }

    private function generateQrCode(string $payload): ?string
    {
        if (!class_exists(\Endroid\QrCode\QrCode::class) || !class_exists(\Endroid\QrCode\Writer\PngWriter::class)) {
            return null;
        }

        try {
            $qr = new \Endroid\QrCode\QrCode(data: $payload);
            $writer = new \Endroid\QrCode\Writer\PngWriter();
            $result = $writer->write($qr);
            return $result->getDataUri();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function buildQrDataUri(string $payload): ?string
    {
        return $this->generateQrCode($payload);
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
