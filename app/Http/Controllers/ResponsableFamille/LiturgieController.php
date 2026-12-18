<?php

namespace App\Http\Controllers\ResponsableFamille;

use Barryvdh\DomPDF\Facade\Pdf;
use App\Http\Controllers\Controller;
use App\Http\Requests\ActesLiturgiques\StoreActeLiturgiqueRequest;
use App\Http\Requests\ActesLiturgiques\UpdateCeremonieMariageRequest;
use App\Models\ActeLiturgique;
use App\Models\ActeLiturgiquePieceJointe;
use App\Models\Classe;
use App\Models\User;
use App\Services\ActeLiturgiqueService;
use App\Services\CampagneSacrementService;
use App\Services\DocumentAuditService;
use App\Services\ProgrammeObsequesService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class LiturgieController extends Controller
{
    public function __construct(
        private ActeLiturgiqueService $service,
        private ProgrammeObsequesService $programme,
        private CampagneSacrementService $campagneSacrement,
    ) {}

    /** Nombre d'actes affichés par page dans le flux unifié « Mes actes ». */
    private const ACTES_PER_PAGE = 5;

    /** Nombre d'annonces affichées par page dans l'onglet « Mes annonces ». */
    private const ANNONCES_PER_PAGE = 5;

    /** Groupes de statut du filtre « Mes annonces » (regroupement 4 états réels). */
    private const ANN_STATUT_GROUPES = ['attente', 'publiee', 'refusee', 'archivee'];

    /** Types proposés dans le filtre « Type » du flux unifié (actes + demandes de prière). */
    private const TYPES_FILTRABLES = [
        ActeLiturgique::TYPE_BAPTEME,
        ActeLiturgique::TYPE_PREMIERE_COMMUNION,
        ActeLiturgique::TYPE_BAPTEME_PREMIERE_COMMUNION,
        'confirmation',
        ActeLiturgique::TYPE_MARIAGE,
        ActeLiturgique::TYPE_NAISSANCE,
        ActeLiturgique::TYPE_DECES,
        ActeLiturgique::TYPE_PRIERE,
        ActeLiturgique::TYPE_GRACE,
        ActeLiturgique::TYPE_GENERALE,
        ActeLiturgique::TYPE_FELICITATIONS,
    ];

    public function index(Request $request)
    {
        $user = Auth::user();
        $familyMembers = $this->loadFamilyMembers($user);
        [$unifiedActes, $actesStats, $actesParMembre, $filters] = $this->loadUnifiedActes(
            $request,
            $user,
            $familyMembers->pluck('id')
        );
        [$flashAnnonces, $flashInfoBadgeCount, $annoncesFilters] = $this->loadFlashAnnonces($request, $user);

        $classeIds = $familyMembers->pluck('classe_id')->filter()->unique();
        $conducteurs = User::query()
            ->where('role', 'conducteur')
            ->whereIn('classe_id', $classeIds)
            ->select(['id', 'prenom', 'nom', 'telephone', 'email', 'classe_id'])
            ->get()
            ->groupBy('classe_id');

        // Récupérer les annonces paroissiales publiées (pour affichage dans l'onglet annonces si besoin)
        $annoncesParoisse = ActeLiturgique::where('statut', 'PUBLIEE')
            ->whereNotNull('details->titre')
            ->annoncesParoissiales()
            ->with(['membre', 'createur'])
            ->latest()
            ->get()
            ->map(function (ActeLiturgique $acte) use ($user) {
                return $this->enrichActeWithPermissions($acte, $user);
            });

        return Inertia::render('ResponsableFamille/Liturgie/Index', [
            'unifiedActes' => $unifiedActes,
            'actesStats' => $actesStats,
            'actesParMembre' => $actesParMembre,
            'filters' => $filters,
            'familyMembers' => $familyMembers,
            'conducteurs' => $conducteurs,
            'flashAnnonces' => $flashAnnonces,
            'annoncesFilters' => $annoncesFilters,
            'annoncesParoisse' => $annoncesParoisse,
            'flashInfoBadgeCount' => $flashInfoBadgeCount,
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

    public function create(Request $request)
    {
        $user = Auth::user();
        $familyMembers = $this->loadFamilyMembers($user);
        // Types d'actes ayant déjà une demande en cours (les demandes de prière ne bloquent rien)
        $actesEnCours = $this->familyActesQuery($user, $familyMembers->pluck('id'))
            ->whereNotIn('type_acte', ActeLiturgique::PRIERE_TYPES)
            ->whereIn('statut', ['SOUMISE', 'EN_ATTENTE_CONDUCTEUR', 'TRANSMISE_AU_PASTEUR'])
            ->distinct()
            ->pluck('type_acte')
            ->values()
            ->toArray();

        return Inertia::render('ResponsableFamille/Liturgie/Selection', [
            'peutInscrireSacrements' => \App\Support\SacrementAccess::responsable(Auth::user()),
            'familyMembers' => $familyMembers,
            'actesEnCours' => $actesEnCours,
            'campagneSacrement' => $this->campagneSacrement->publicStatus(),
        ]);
    }

    public function createForm(Request $request)
    {
        $familyMembers = $this->loadFamilyMembers(Auth::user());
        $classes = Classe::query()
            ->select('id', 'nom')
            ->orderBy('nom')
            ->get();
        $allowedTypes = ['bapteme', 'premiere_communion', 'confirmation', 'mariage', 'naissance', 'deces'];
        $initialType = $request->query('type_acte');

        if (!in_array($initialType, $allowedTypes, true)) {
            $initialType = null;
        }

        if ($initialType && $this->campagneSacrement->isGatedType($initialType) && !$this->campagneSacrement->isInscriptionOpen()) {
            return redirect()
                ->route('responsable_famille.liturgie.create')
                ->with('error', $this->campagneSacrement->publicStatus()['message_fermee']);
        }

        return Inertia::render('ResponsableFamille/Liturgie/Form', [
            'familyMembers' => $familyMembers,
            'classes' => $classes,
            'initialType' => $initialType,
            'campagneSacrement' => $this->campagneSacrement->publicStatus(),
        ]);
    }

    public function store(StoreActeLiturgiqueRequest $request)
    {
        $user = Auth::user();
        $payload = $request->validated();
        $uploadedFiles = $request->file('pieces_jointes', []);
        unset($payload['pieces_jointes']);
        $payload['created_by'] = $user->id;
        $payload['statut'] = 'SOUMISE';

        try {
            $this->campagneSacrement->assertAcceptsInscription($payload['type_acte'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $targetMemberId = (int) ($payload['membre_id'] ?? 0);
        $isMemberInFamily = User::where('id', $targetMemberId)
            ->where('family_id', $user->family_id)
            ->exists();

        if (!$isMemberInFamily) {
            return response()->json([
                'success' => false,
                'message' => 'Le membre selectionne ne fait pas partie de votre famille.',
            ], 422);
        }

        // Block only requests that are still active/finalized.
        // Refused requests may be resubmitted by the family.
        if ($targetMemberId > 0 && !empty($payload['type_acte'])) {
            $existingActe = ActeLiturgique::query()
                ->where('membre_id', $targetMemberId)
                ->where('type_acte', $payload['type_acte'])
                ->whereIn('statut', ActeLiturgique::statutsBloquantNouvelleDemande())
                ->latest('id')
                ->first();

            if ($existingActe) {
                $message = in_array($existingActe->statut, [
                    ActeLiturgique::STATUT_Soumise,
                    ActeLiturgique::STATUT_EN_ATTENTE_CONDUCTEUR,
                    ActeLiturgique::STATUT_TRANSMISE_AU_PASTEUR,
                ], true)
                    ? 'Une demande de ' . str_replace('_', ' ', $payload['type_acte']) . ' est deja en cours de traitement pour ce membre.'
                    : 'Une demande de ' . str_replace('_', ' ', $payload['type_acte']) . ' existe deja pour ce membre.';

                return response()->json([
                    'success' => false,
                    'message' => $message,
                ], 422);
            }
        }

        if (empty($payload['classe_id']) && $user->classe_id) {
            $payload['classe_id'] = $user->classe_id;
        }

        try {
            $acte = $this->service->create($payload, $user);
        } catch (\InvalidArgumentException $e) {
            // service-level duplicate or bad input
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }


        if (!empty($uploadedFiles)) {
            foreach ($uploadedFiles as $file) {
                $storedPath = $file->store('actes_liturgiques/' . $acte->id, 'public');
                ActeLiturgiquePieceJointe::create([
                    'acte_id' => $acte->id,
                    'path' => $storedPath,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getClientMimeType(),
                    'size' => $file->getSize(),
                    'uploaded_by' => $user->id,
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Demande liturgique soumise avec succes.',
            'acte' => $acte->fresh(['membre', 'classe', 'historiques.acteur']),
        ]);
    }

    public function certificat(Request $request, int $id)
    {
        $user = Auth::user();
        $acte = ActeLiturgique::with(['membre', 'classe', 'conducteur', 'bureauConducteur', 'pasteur'])->findOrFail($id);
        $preview = $request->boolean('preview');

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
            $view = $typeActe === 'naissance'
                ? 'pdf.fiche-naissance'
                : ($typeActe === 'deces' ? 'pdf.fiche-deces' : 'pdf.fiche-demande');

            $conducteurSignatureDataUri = null;
            if ($acte->conducteur?->signature_path && Storage::disk('public')->exists($acte->conducteur->signature_path)) {
                $conducteurSignatureDataUri = $this->buildImageDataUri(Storage::disk('public')->path($acte->conducteur->signature_path));
            }
            $bureauConducteurSignatureDataUri = null;
            if ($acte->bureauConducteur?->signature_path && Storage::disk('public')->exists($acte->bureauConducteur->signature_path)) {
                $bureauConducteurSignatureDataUri = $this->buildImageDataUri(Storage::disk('public')->path($acte->bureauConducteur->signature_path));
            }
            $pasteurSignatureDataUri = null;
            if ($acte->pasteur?->signature_path && Storage::disk('public')->exists($acte->pasteur->signature_path)) {
                $pasteurSignatureDataUri = $this->buildImageDataUri(Storage::disk('public')->path($acte->pasteur->signature_path));
            }

            try {
                $pdf = Pdf::loadView($view, [
                    'acte' => $acte,
                    'logoDataUri' => $logoDataUri,
                    'methoDataUri' => $methoDataUri,
                    'conducteurSignatureDataUri' => $conducteurSignatureDataUri,
                    'signatureBureauConducteurDataUri' => $bureauConducteurSignatureDataUri,
                    'bureauConducteurSignatureDataUri' => $bureauConducteurSignatureDataUri,
                    'pasteurSignatureDataUri' => $pasteurSignatureDataUri,
                ])->setPaper('a4', 'portrait');

                $filename = 'fiche-' . ($acte->reference ?: ('acte-' . $acte->id)) . '.pdf';

                if ($preview) {
                    // Aperçu en ligne : tracé dans l'historique comme les téléchargements
                    DocumentAuditService::record($acte->id, 'Fiche liturgique', null, 'apercu', $user);
                } else {
                    DocumentAuditService::record($acte->id, 'Fiche liturgique', null, 'telechargement', $user);
                }

                return $this->respondWithPdf($pdf, $filename, $preview);
            } catch (\Throwable $e) {
                Log::error('Echec generation fiche responsable-famille', [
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
        $conducteurSignatureDataUri = null;
        if ($acte->conducteur?->signature_path && Storage::disk('public')->exists($acte->conducteur->signature_path)) {
            $conducteurSignatureDataUri = $this->buildImageDataUri(Storage::disk('public')->path($acte->conducteur->signature_path));
        }
        $pasteurSignatureDataUri = $pasteurSignature
            ? $this->buildImageDataUri($pasteurSignature)
            : null;
        $signaturePath = $pasteurSignature;
        $signatureName = trim(($acte->pasteur->prenom ?? '') . ' ' . ($acte->pasteur->nom ?? '')) ?: null;
        $signatureRole = 'Pasteur';

        $qrUrl = $acte->reference
            ? url('/certificat/verification/' . $acte->reference)
            : url('/certificat/verification/' . $acte->id);
        $qrDataUri = $this->buildQrDataUri($qrUrl);
        if (empty($qrDataUri)) {
            // récupérer l'image depuis l'API et convertir en data-uri
            $remote = 'https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=' . urlencode($qrUrl);
            $img = @file_get_contents($remote);
            if ($img !== false) {
                $qrDataUri = 'data:image/png;base64,' . base64_encode($img);
            } else {
                $qrDataUri = null;
            }
        }

        // logo et scan depuis le dossier public/images
        $logoDataUri = $this->buildImageDataUri(public_path('images/logo.png'));
        // si scan.png absent, on tente image.png
        $scanDataUri = $this->buildImageDataUri(public_path('images/scan.png'))
            ?? $this->buildImageDataUri(public_path('images/image.png'));

        try {
            $pdf = Pdf::loadView('pdf.acte-liturgique-certificat', [
                'acte' => $acte,
                'signaturePath' => $signaturePath,
                'signatureName' => $signatureName,
                'signatureRole' => $signatureRole,
                'signaturePasteurDataUri' => $pasteurSignatureDataUri,
                'signatureConducteurDataUri' => $conducteurSignatureDataUri,
                'conducteurName' => trim(($acte->conducteur->prenom ?? '') . ' ' . ($acte->conducteur->nom ?? '')) ?: null,
                'qrDataUri' => $qrDataUri,
                'logoDataUri' => $logoDataUri,
                'scanDataUri' => $scanDataUri,
            ])->setPaper('a4', 'landscape');

            $filename = 'certificat-' . ($acte->reference ?: ('acte-' . $acte->id)) . '.pdf';

            if ($preview) {
                // Aperçu en ligne : tracé dans l'historique comme les téléchargements
                DocumentAuditService::record($acte->id, 'Certificat liturgique', null, 'apercu', $user);
            } else {
                DocumentAuditService::record($acte->id, 'Certificat liturgique', null, 'telechargement', $user);
            }

            return $this->respondWithPdf($pdf, $filename, $preview);
        } catch (\Throwable $e) {
            Log::error('Echec generation certificat responsable-famille', [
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

    public function updateCeremonie(UpdateCeremonieMariageRequest $request, int $id)
    {
        $user = Auth::user();
        $acte = ActeLiturgique::with([
            'membre',
            'classe',
            'historiques.acteur',
        ])->findOrFail($id);

        $isOwner = (int) $acte->created_by === (int) $user->id;
        $isFamilyMember = User::where('id', $acte->membre_id)
            ->where('family_id', $user->family_id)
            ->exists();

        if (!$isOwner && !$isFamilyMember) {
            abort(403, 'Acces non autorise a cette demande.');
        }

        if (strtolower((string) $acte->type_acte) !== 'mariage') {
            return response()->json([
                'success' => false,
                'message' => 'Le choix de date est disponible uniquement pour les demandes de mariage.',
            ], 422);
        }

        if (
            in_array($acte->statut, ['REFUSEE_PAR_CONDUCTEUR', 'REFUSEE_PAR_PASTEUR', 'ARCHIVEE'], true)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Cette demande ne peut plus etre modifiee.',
            ], 422);
        }

        if (!in_array($acte->statut, ['VALIDEE', 'PUBLIEE'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'La date de cérémonie ne peut être choisie qu\'après validation pastorale du dossier.',
            ], 422);
        }

        $details = (array) ($acte->details ?? []);

        // Utiliser le FormRequest pour la validation (inclut regex noms)
        $payload = $request->validated();

        $temoinHomme = trim((string) $payload['temoin_homme']);
        $temoinFemme = trim((string) $payload['temoin_femme']);
        $detailsTemoins = trim((string) ($payload['temoins'] ?? ''));

        // Vérification de conflit de créneau - compatible MySQL et SQLite
        $creneau = $payload['ceremonie_creneau'];
        $dateSouhaitee = $payload['date_souhaitee'];
        $excludedStatuts = ['CEREMONIE_REFUSEE_PAR_CONDUCTEUR', 'CEREMONIE_REFUSEE_PAR_PASTEUR'];

        // Récupérer les actees potentiellement en conflit (même type, même date, même créneau)
        // Utiliser whereDate pour compatibilité SQLite (date_souhaitee peut avoir un composant temps)
        $potentialConflicts = ActeLiturgique::where('type_acte', $acte->type_acte)
            ->where('id', '<>', $acte->id)
            ->whereDate('date_souhaitee', $dateSouhaitee)
            ->get();

        $conflict = false;
        foreach ($potentialConflicts as $potentialConflict) {
            $details = (array) ($potentialConflict->details ?? []);
            $detailsCreneau = $details['ceremonie_creneau'] ?? null;
            $detailsStatut = $details['ceremonie_statut'] ?? null;

            if ($detailsCreneau === $creneau && !in_array($detailsStatut, $excludedStatuts, true)) {
                $conflict = true;
                break;
            }
        }

        if ($conflict) {
            return response()->json([
                'success' => false,
                'message' => 'Ce créneau est déjà réservé pour cette date. Choisissez un autre créneau.',
            ], 422);
        }

        $details = (array) ($acte->details ?? []);
        $details['date_souhaitee'] = $payload['date_souhaitee'];
        $details['lieu_ceremonie'] = $payload['lieu_ceremonie'];
        $details['temoin_homme'] = $temoinHomme;
        $details['temoin_femme'] = $temoinFemme;
        $details['temoins'] = $detailsTemoins !== ''
            ? $detailsTemoins
            : 'Témoin femme: ' . $temoinFemme . ' | Témoin homme: ' . $temoinHomme;
        $details['ceremonie_creneau'] = $payload['ceremonie_creneau'];
        $details['ceremonie_statut'] = 'CEREMONIE_SOUMISE_AU_CONDUCTEUR';
        $details['ceremonie_soumise_at'] = now()->toISOString();
        $details['ceremonie_transmise_pasteur_at'] = null;
        $details['ceremonie_validee_pasteur_at'] = null;
        $details['ceremonie_commentaire_conducteur'] = null;
        $details['ceremonie_commentaire_pasteur'] = null;

        $acte->update([
            'date_souhaitee' => $payload['date_souhaitee'],
            'details' => $details,
        ]);

        $acte = $acte->fresh([
            'membre',
            'classe',
            'historiques.acteur',
        ]);
        $details = (array) ($acte->details ?? []);
        $ceremonyStatut = strtoupper((string) ($details['ceremonie_statut'] ?? ""));
        $blockedStatuses = [
            'CEREMONIE_SOUMISE_AU_CONDUCTEUR',
            'CEREMONIE_TRANSMISE_AU_PASTEUR',
            'CEREMONIE_VALIDEE_PAR_PASTEUR',
            'CEREMONIE_VALIDE_PAR_PASTEUR',
        ];
        $acteType = strtolower((string) $acte->type_acte);
        $acte->can_choose_date =
            $acteType === 'mariage'
            && in_array($acte->statut, ['VALIDEE', 'PUBLIEE'], true)
            && !in_array($ceremonyStatut, $blockedStatuses, true);

        return response()->json([
            'success' => true,
            'message' => 'Les informations de ceremonie ont ete enregistrees.',
            'acte' => $acte,
        ]);
    }

    /**
     * Enregistre / met à jour le programme d'obsèques structuré d'une annonce
     * de décès. Possible tant que le conducteur ne l'a pas clôturé.
     */
    public function updateProgramme(Request $request, int $id)
    {
        $user = Auth::user();
        $acte = ActeLiturgique::with(['membre', 'classe', 'createur', 'historiques.acteur'])->findOrFail($id);

        $isOwner = (int) $acte->created_by === (int) $user->id;
        $isFamilyMember = $acte->membre_id
            && User::where('id', $acte->membre_id)
                ->where('family_id', $user->family_id)
                ->exists();

        if (!$isOwner && !$isFamilyMember) {
            abort(403, 'Acces non autorise a cette demande.');
        }

        if (strtolower((string) $acte->type_acte) !== 'deces') {
            return response()->json([
                'success' => false,
                'message' => "Le programme d'obsèques concerne uniquement les déclarations de décès.",
            ], 422);
        }

        if ($acte->programmeEstClos()) {
            return response()->json([
                'success' => false,
                'message' => 'Le programme a été clôturé par le conducteur et ne peut plus être modifié.',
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

    public function fiche(int $id)
    {
        $user = Auth::user();
        $acte = ActeLiturgique::with(['createur', 'family', 'conducteur', 'bureauConducteur', 'pasteur', 'membre', 'classe'])
            ->whereNotIn('type_acte', ActeLiturgique::ANNOUNCE_TYPES)
            ->where(function ($query) use ($user) {
                $query->where('created_by', $user->id)
                    ->orWhere('family_id', $user->family_id);
            })
            ->findOrFail($id);

        // PDF disponible après validation finale du pasteur pour les fiches naissance/décès
        $typeActe = strtolower((string) $acte->type_acte);
        if ($typeActe === 'naissance') {
            if (!in_array($acte->statut, ['VALIDEE', 'PUBLIEE', 'ARCHIVEE', 'CELEBRE', 'TERMINE'], true)) {
                abort(403, 'La fiche PDF est disponible apres validation finale du pasteur.');
            }
        } elseif ($typeActe === 'deces') {
            if (!in_array($acte->statut, ['VALIDEE', 'PUBLIEE', 'ARCHIVEE', 'CELEBRE', 'TERMINE'], true)) {
                abort(403, 'La fiche PDF est disponible après validation du pasteur.');
            }
        } elseif (!in_array($acte->statut, ['VALIDEE', 'PUBLIEE', 'ARCHIVEE', 'CELEBRE', 'TERMINE'], true)) {
            abort(403, 'La fiche PDF est disponible après validation du pasteur.');
        }

        $logoDataUri = $this->buildImageDataUri(public_path('images/logo.png'));
        $typeActe = strtolower((string) $acte->type_acte);
        $view = $typeActe === 'naissance'
            ? 'pdf.fiche-naissance'
            : ($typeActe === 'deces' ? 'pdf.fiche-deces' : 'pdf.fiche-demande');

        $conducteurSignatureDataUri = null;
        if ($acte->conducteur?->signature_path && Storage::disk('public')->exists($acte->conducteur->signature_path)) {
            $conducteurSignatureDataUri = $this->buildImageDataUri(Storage::disk('public')->path($acte->conducteur->signature_path));
        }
        $bureauConducteurSignatureDataUri = null;
        if ($acte->bureauConducteur?->signature_path && Storage::disk('public')->exists($acte->bureauConducteur->signature_path)) {
            $bureauConducteurSignatureDataUri = $this->buildImageDataUri(Storage::disk('public')->path($acte->bureauConducteur->signature_path));
        }
        $pasteurSignatureDataUri = null;
        if ($acte->pasteur?->signature_path && Storage::disk('public')->exists($acte->pasteur->signature_path)) {
            $pasteurSignatureDataUri = $this->buildImageDataUri(Storage::disk('public')->path($acte->pasteur->signature_path));
        }

        try {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView($view, [
                'acte' => $acte,
                'logoDataUri' => $logoDataUri,
                'methoDataUri' => $this->buildImageDataUri(public_path('images/metho.jpg')),
                'conducteurSignatureDataUri' => $conducteurSignatureDataUri,
                'signatureBureauConducteurDataUri' => $bureauConducteurSignatureDataUri,
                'bureauConducteurSignatureDataUri' => $bureauConducteurSignatureDataUri,
                'pasteurSignatureDataUri' => $pasteurSignatureDataUri,
            ])
                ->setPaper('a4', 'portrait');

            $prefix = $acte->type_acte === 'priere' ? 'Priere' : 'Acte';

            DocumentAuditService::record($acte->id, $prefix === 'Priere' ? 'Fiche de prière' : 'Fiche de demande', null, 'telechargement', $user);

            return $pdf->download("{$prefix}_{$acte->reference}.pdf");
        } catch (\Throwable $e) {
            Log::error('Echec generation fiche responsable-famille (simple)', [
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

    private function buildQrDataUri(string $payload): ?string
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

    private function respondWithPdf($pdf, string $filename, bool $preview)
    {
        if (!$preview) {
            return $pdf->download($filename);
        }

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
        ]);
    }

    /**
     * Membres de la famille du responsable (pour les cartes, filtres et formulaires).
     */
    private function loadFamilyMembers(User $user): Collection
    {
        $columns = ['id', 'nom', 'prenom', 'classe_id', 'genre'];
        $optionalColumns = ['date_naissance', 'lieu_naissance', 'pere', 'mere'];
        foreach ($optionalColumns as $col) {
            if (Schema::hasColumn('users', $col)) {
                $columns[] = $col;
            }
        }

        return User::where('family_id', $user->family_id)
            ->with('classe', 'sacrements')
            ->select($columns)
            ->orderBy('nom')
            ->orderBy('prenom')
            ->get()
            ->map(function ($member) {
                if (!empty($member->date_naissance)) {
                    $member->date_naissance = $member->date_naissance->format('Y-m-d');
                }
                return $member;
            });
    }

    /**
     * Requête de base du flux unifié « Mes actes » : tout ce qui concerne la famille
     * (créé par le responsable OU au bénéfice d'un membre de la famille), à savoir :
     *  - les actes liturgiques classiques et les dossiers sacrements (hors annonces) ;
     *  - les demandes de prière familiales (priere, grace, generale, felicitations
     *    rattachées à une famille — elles sont stockées avec est_annonce = true).
     *
     * Les annonces paroissiales et flash info (annonce, annonce_liturgique, ou toute
     * annonce sans family_id) en sont exclues : elles restent dans l'onglet « Mes annonces ».
     */
    private function familyActesQuery(User $user, Collection $familyMemberIds): Builder
    {
        return ActeLiturgique::query()
            ->where(function (Builder $q) use ($user, $familyMemberIds) {
                $q->where('created_by', $user->id)
                    ->orWhereIn('membre_id', $familyMemberIds);
                // Dossiers sacrements et prières rattachés à la famille (cf. SacrementAccess::owns)
                if ($user->family_id) {
                    $q->orWhere('family_id', $user->family_id);
                }
            })
            ->where(function (Builder $q) {
                // Actes liturgiques et sacrements : jamais une annonce
                $q->where(function (Builder $acte) {
                    $acte->where(fn (Builder $nonAnnonce) => $nonAnnonce
                        ->where('est_annonce', false)
                        ->orWhereNull('est_annonce'))
                        ->whereNotIn('type_acte', ActeLiturgique::ANNOUNCE_TYPES);
                })
                    // Demandes de prière familiales (une prière sans famille est une flash info)
                    ->orWhere(function (Builder $priere) {
                        $priere->whereIn('type_acte', ActeLiturgique::PRIERE_TYPES)
                            ->whereNotNull('family_id');
                    });
            });
    }

    /**
     * Flux unifié paginé (10 par page, plus récents en premier) + indicateurs.
     *
     * Les filtres (type, statut, membre, recherche) sont appliqués côté serveur, sur
     * l'ensemble des actes de la famille et non sur la seule page affichée.
     * Les KPI et les compteurs par membre portent, eux, sur tous les actes (hors filtres).
     *
     * @return array{0: LengthAwarePaginator, 1: array, 2: Collection, 3: array}
     */
    private function loadUnifiedActes(Request $request, User $user, Collection $familyMemberIds): array
    {
        $filters = $this->resolveActesFilters($request, $familyMemberIds);
        $baseQuery = $this->familyActesQuery($user, $familyMemberIds);

        // Vue légère de tous les actes de la famille : KPI, compteurs par membre, filtre par statut.
        $tousLesActes = (clone $baseQuery)->get(['id', 'statut', 'suivi_sacrement', 'membre_id']);
        $stats = ActeLiturgique::compterParCategorie($tousLesActes);
        $parMembre = $tousLesActes->whereNotNull('membre_id')->countBy('membre_id');

        $query = clone $baseQuery;

        if ($filters['type'] !== '') {
            // « Baptême » et « Première communion » incluent aussi le dossier combiné
            $types = in_array($filters['type'], [ActeLiturgique::TYPE_BAPTEME, ActeLiturgique::TYPE_PREMIERE_COMMUNION], true)
                ? [$filters['type'], ActeLiturgique::TYPE_BAPTEME_PREMIERE_COMMUNION]
                : [$filters['type']];
            $query->whereIn('type_acte', $types);
        }

        if ($filters['membre'] !== null) {
            $query->where('membre_id', $filters['membre']);
        }

        if ($filters['statut'] !== '') {
            // Catégorie calculée sur le DERNIER statut (étape du circuit pour les sacrements),
            // avec la même règle que les KPI : ActeLiturgique::categorieKpi().
            $ids = $tousLesActes
                ->filter(fn (ActeLiturgique $acte) => $acte->categorieKpi() === $filters['statut'])
                ->pluck('id');
            $query->whereIn('id', $ids);
        }

        if ($filters['q'] !== '') {
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $query->where(function (Builder $w) use ($like) {
                $w->where('reference', 'like', $like)
                    ->orWhere('type_acte', 'like', $like)
                    ->orWhere('details->titre', 'like', $like)
                    ->orWhereHas('membre', function (Builder $m) use ($like) {
                        $m->where('nom', 'like', $like)
                            ->orWhere('prenom', 'like', $like);
                    });
            });
        }

        $unifiedActes = $query
            ->with([
                'membre.classe:id,nom',
                'membre.family:id,nom',
                'classe:id,nom',
                'createur:id,prenom,nom,telephone,email',
                'historiques.acteur:id,prenom,nom,role',
                'piecesJointes',
                'conducteur:id,prenom,nom,telephone,email',
                'bureauConducteur:id,prenom,nom',
                'pasteur:id,prenom,nom',
            ])
            // Tri par dernière mise à jour (tout acte créé ou modifié remonte en haut),
            // avec l'identifiant en départage pour un ordre stable.
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(self::ACTES_PER_PAGE, ['*'], 'actes_page')
            ->withQueryString()
            ->through(fn (ActeLiturgique $acte) => $this->enrichActeForUnifiedView($acte, $user));

        return [$unifiedActes, $stats, $parMembre, $filters];
    }

    /**
     * Valide les filtres du flux unifié reçus dans la query string.
     * Toute valeur inconnue est ignorée (aucune erreur, aucun filtre appliqué).
     */
    private function resolveActesFilters(Request $request, Collection $familyMemberIds): array
    {
        $texte = function (string $key) use ($request): string {
            $value = $request->query($key);
            return is_string($value) ? trim($value) : '';
        };

        // « filtre_type » et non « type » : SacrementLegacyGuard redirige toute URL liturgie
        // portant type=bapteme|premiere_communion vers le module Sacrements.
        $type = $texte('filtre_type');
        $statut = $texte('statut');
        $membre = (int) $texte('membre');
        $categories = [
            ActeLiturgique::CATEGORIE_EN_COURS,
            ActeLiturgique::CATEGORIE_SUCCES,
            ActeLiturgique::CATEGORIE_ECHEC,
        ];

        return [
            'type' => in_array($type, self::TYPES_FILTRABLES, true) ? $type : '',
            'statut' => in_array($statut, $categories, true) ? $statut : '',
            'membre' => $membre > 0 && $familyMemberIds->contains($membre) ? $membre : null,
            'q' => mb_substr($texte('q'), 0, 100),
        ];
    }

    /**
     * Valide les filtres dédiés de l'onglet « Mes annonces » reçus dans la query string.
     * Toute valeur inconnue est ignorée (aucune erreur, aucun filtre appliqué).
     */
    private function resolveAnnoncesFilters(Request $request): array
    {
        $texte = function (string $key) use ($request): string {
            $value = $request->query($key);
            return is_string($value) ? trim($value) : '';
        };

        $statut = $texte('ann_statut');

        // Clés alignées sur les noms de paramètres query (annoncesFilters.ann_q / annoncesFilters.ann_statut)
        return [
            'ann_q' => mb_substr($texte('ann_q'), 0, 100),
            'ann_statut' => in_array($statut, self::ANN_STATUT_GROUPES, true) ? $statut : '',
        ];
    }

    /**
     * Annonces soumises par le responsable (onglet « Mes annonces ») : flash info,
     * annonces liturgiques et autres annonces — hors demandes de prière familiales,
     * qui suivent déjà dans le flux « Mes actes ».
     *
     * Paginées côté serveur (5 par page, plus récentes en premier) avec filtres dédiés
     * (recherche texte ann_q + statut regroupé ann_statut), indépendants des filtres
     * du flux « Mes actes ». Le badge des publications non encore vues est ensuite
     * marqué comme vu.
     *
     * @return array{0: LengthAwarePaginator, 1: int, 2: array}
     */
    private function loadFlashAnnonces(Request $request, User $user): array
    {
        $filters = $this->resolveAnnoncesFilters($request);

        $base = ActeLiturgique::query()
            ->where('created_by', $user->id)
            ->annonces()
            ->where(function (Builder $q) {
                // Prières / grâces / générales / félicitations rattachées à une famille :
                // déjà suivies dans « Mes actes » — exclues pour éviter toute duplication.
                $q->whereNull('family_id')
                    ->orWhereNotIn('type_acte', ActeLiturgique::PRIERE_TYPES);
            });

        $query = clone $base;

        // Filtre statut : comparaisons sur les GROUPES (attente/publiee/refusee/archivee),
        // car le statut brut en base peut être intermédiaire (EN_ATTENTE_CONDUCTEUR, …)
        if ($filters['ann_statut'] !== '') {
            $query->where(function (Builder $q) use ($filters) {
                match ($filters['ann_statut']) {
                    'refusee' => $q->where('statut', 'like', 'REFUSEE%'),
                    'publiee' => $q->whereIn('statut', [
                        ActeLiturgique::STATUT_PUBLIEE,
                        ActeLiturgique::STATUT_CELEBRE,
                    ]),
                    'archivee' => $q->whereIn('statut', [
                        ActeLiturgique::STATUT_ARCHIVEE,
                        ActeLiturgique::STATUT_TERMINE,
                        ActeLiturgique::STATUT_ANNULEE,
                    ]),
                    default => $q->whereNotIn('statut', [
                        ActeLiturgique::STATUT_PUBLIEE,
                        ActeLiturgique::STATUT_CELEBRE,
                        ActeLiturgique::STATUT_ARCHIVEE,
                        ActeLiturgique::STATUT_TERMINE,
                        ActeLiturgique::STATUT_ANNULEE,
                    ])->where('statut', 'not like', 'REFUSEE%'),
                };
            });
        }

        if ($filters['ann_q'] !== '') {
            $like = '%' . addcslashes($filters['ann_q'], '%_\\') . '%';
            $query->where(function (Builder $q) use ($like) {
                $q->where('reference', 'like', $like)
                    ->orWhere('details->titre', 'like', $like)
                    ->orWhere('details->contenu', 'like', $like);
            });
        }

        $flashAnnonces = $query
            ->with(['membre:id,prenom,nom', 'createur:id,prenom,nom'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(self::ANNONCES_PER_PAGE, ['*'], 'annonces_page')
            ->withQueryString()
            ->through(fn (ActeLiturgique $acte) => $this->enrichActeWithPermissions($acte, $user));

        $nonVues = (clone $base)
            ->whereNull('family_id')
            ->where('statut', ActeLiturgique::STATUT_PUBLIEE)
            ->where('vu_par_demandeur', false);

        $flashInfoBadgeCount = (clone $nonVues)->count();
        if ($flashInfoBadgeCount > 0) {
            $nonVues->update(['vu_par_demandeur' => true]);
        }

        return [$flashAnnonces, $flashInfoBadgeCount, $filters];
    }

    /**
     * Enrichit un acte pour la vue unifiée (flux actes + prières)
     * Charge toutes les données nécessaires pour la stepline et la modale détails
     */
    private function enrichActeForUnifiedView(ActeLiturgique $acte, User $user): ActeLiturgique
    {
        // Permissions de téléchargement
        $certPerm = $this->service->canDownloadCertificate($user, $acte);
        $fichePerm = $this->service->canDownloadFiche($user, $acte);

        $acte->can_download_certificate = $certPerm['allowed'];
        $acte->can_download_fiche = $fichePerm['allowed'];
        $acte->download_blocked_reason = $certPerm['allowed'] || $fichePerm['allowed'] ? null : ($certPerm['reason'] ?? $fichePerm['reason']);

        // Données pour stepline et modale
        $type = strtolower((string) $acte->type_acte);
        $details = (array) ($acte->details ?? []);
        $ceremonyStatut = strtoupper((string) ($details['ceremonie_statut'] ?? ""));
        $blockedStatuses = [
            'CEREMONIE_SOUMISE_AU_CONDUCTEUR',
            'CEREMONIE_TRANSMISE_AU_PASTEUR',
            'CEREMONIE_VALIDEE_PAR_PASTEUR',
            'CEREMONIE_VALIDE_PAR_PASTEUR',
        ];

        // Pour les mariages : choix date dispo
        $acte->can_choose_date =
            $type === 'mariage'
            && in_array($acte->statut, ['VALIDEE', 'PUBLIEE'], true)
            && !in_array($ceremonyStatut, $blockedStatuses, true);

        // Pour les obsèques : programme clos
        $acte->programme_est_clos =
            strtoupper((string) ($details['programme_statut'] ?? 'OUVERT')) === 'CLOS';

        // Pour les sacrements (dossiers de campagne) : circuit propre + lien de correction
        $acte->is_sacrement_dossier = $acte->campagne_id
            && in_array($type, ['bapteme', 'premiere_communion', 'bapteme_premiere_communion'], true);
        $acte->correction_url = null;
        if ($acte->is_sacrement_dossier) {
            $etape = ($acte->suivi_sacrement ?? [])['etape'] ?? null;
            $acte->correction_url = $etape === 'a_corriger'
                ? route('sacrements.index', ['campagne_id' => $acte->campagne_id, 'edit' => $acte->id])
                : null;
        }

        // Catégorie KPI (en_cours | succes | echec) : même règle que les compteurs
        $acte->categorie_kpi = $acte->categorieKpi();

        // Pièces jointes : mapping explicite en snake_case attendu par la modale
        // partagée ActeDetailsModal, avec lien de téléchargement et aperçu en
        // ligne protégés (contrôle d'accès dans SacrementController::piece).
        // Aucune pièce n'est exposée aux personnes sans droit de lecture.
        $acte->pieces_jointes = ! $acte->piecesJointes || ! \App\Support\SacrementAccess::reads($user, $acte)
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

        // La relation brute n'est jamais sérialisée : seul le mapping
        // snake_case (déjà filtré par SacrementAccess::reads) part au client.
        $acte->unsetRelation('piecesJointes');

        // Pour les obsèques : canEditProgramme
        $isDeces = $type === 'deces';
        if ($isDeces) {
            $acte->can_edit_programme = !$acte->programme_est_clos
                && !in_array($acte->statut, ['REFUSEE_PAR_CONDUCTEUR', 'REFUSEE_PAR_PASTEUR', 'ARCHIVEE']);
        }

        return $acte;
    }
}
