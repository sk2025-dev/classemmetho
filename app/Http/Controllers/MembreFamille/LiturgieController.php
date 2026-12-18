<?php

namespace App\Http\Controllers\MembreFamille;

use App\Http\Controllers\Controller;
use App\Models\ActeLiturgique;
use App\Models\ActeLiturgiquePieceJointe;
use App\Models\User;
use App\Services\ActeLiturgiqueService;
use App\Services\DocumentAuditService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/**
 * Liturgie côté Membre Famille : flux UNIFIÉ en lecture seule.
 *
 * Le membre ne crée rien depuis cette page (toutes les demandes sont portées par
 * le Responsable Famille ou les Conducteurs) : il suit ses actes (« Mes actes »)
 * et les annonces qui le concernent (« Mes annonces »).
 */
class LiturgieController extends Controller
{
    public function __construct(
        private ActeLiturgiqueService $service,
    ) {}

    /** Nombre d'actes affichés par page dans le flux unifié « Mes actes ». */
    private const ACTES_PER_PAGE = 5;

    /** Nombre d'annonces affichées par page dans l'onglet « Mes annonces ». */
    private const ANNONCES_PER_PAGE = 5;

    /** Groupes de statut du filtre « Mes annonces » (regroupement 4 états réels). */
    private const ANN_STATUT_GROUPES = ['attente', 'publiee', 'refusee', 'archivee'];

    /** Types proposés dans le filtre « Type » du flux unifié (actes + prières/grâces). */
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
    ];

    public function index(Request $request)
    {
        $user = Auth::user();
        $user->load('classe', 'sacrements');

        [$unifiedActes, $actesStats, $filters] = $this->loadUnifiedActes($request, $user);
        [$mesAnnonces, $annoncesFilters] = $this->loadMesAnnonces($request, $user);

        // Conducteurs de la classe du membre (modale de contact)
        $conducteurs = $user->classe_id
            ? User::query()
                ->where('role', 'conducteur')
                ->where('classe_id', $user->classe_id)
                ->select(['id', 'prenom', 'nom', 'telephone', 'email', 'classe_id'])
                ->get()
                ->groupBy('classe_id')
            : collect();

        return Inertia::render('MembreFamille/Liturgie/Index', [
            'unifiedActes' => $unifiedActes,
            'actesStats' => $actesStats,
            'filters' => $filters,
            'mesAnnonces' => $mesAnnonces,
            'annoncesFilters' => $annoncesFilters,
            'familyMembers' => [[
                'id' => $user->id,
                'nom' => $user->nom,
                'prenom' => $user->prenom,
                'classe_id' => $user->classe_id,
                'classe' => $user->classe,
                'genre' => $user->genre,
                'date_naissance' => $user->date_naissance?->format('Y-m-d'),
                'lieu_naissance' => $user->lieu_naissance ?? null,
                'pere' => $user->pere ?? null,
                'mere' => $user->mere ?? null,
                'sacrements' => $user->sacrements,
            ]],
            'conducteurs' => $conducteurs,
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

    /**
     * Requête de base du flux « Mes actes » : strictement les actes qui concernent
     * le membre connecté (il l'a créés ou sont faits pour lui).
     *
     * Sont exclus : les autres types d'annonces (generale, felicitations, annonce…)
     * qui suivent dans l'onglet « Mes annonces », pour éviter toute duplication.
     */
    private function mesActesQuery(User $user): Builder
    {
        return ActeLiturgique::query()
            ->where(function (Builder $q) use ($user) {
                $q->where('created_by', $user->id)
                    ->orWhere('membre_id', $user->id);
            })
            ->where(function (Builder $q) {
                // Actes liturgiques et sacrements : jamais une annonce
                $q->where(function (Builder $acte) {
                    $acte->where(fn (Builder $nonAnnonce) => $nonAnnonce
                        ->where('est_annonce', false)
                        ->orWhereNull('est_annonce'))
                        ->whereNotIn('type_acte', ActeLiturgique::ANNOUNCE_TYPES);
                })
                    // Prières et actions de grâce du membre (suivies comme des actes)
                    ->orWhereIn('type_acte', [ActeLiturgique::TYPE_PRIERE, ActeLiturgique::TYPE_GRACE]);
            });
    }

    /**
     * Flux unifié paginé (5 par page, plus récents en premier) + indicateurs KPI.
     *
     * Les filtres (type, statut, recherche) sont appliqués côté serveur, sur
     * l'ensemble des actes du membre et non sur la seule page affichée.
     *
     * @return array{0: LengthAwarePaginator, 1: array, 2: array}
     */
    private function loadUnifiedActes(Request $request, User $user): array
    {
        $filters = $this->resolveActesFilters($request);
        $baseQuery = $this->mesActesQuery($user);

        // Vue légère de tous les actes du membre : KPI, filtre par statut.
        $tousLesActes = (clone $baseQuery)->get(['id', 'statut', 'suivi_sacrement']);
        $stats = ActeLiturgique::compterParCategorie($tousLesActes);

        $query = clone $baseQuery;

        if ($filters['type'] !== '') {
            // « Baptême » et « Première communion » incluent aussi le dossier combiné
            $types = in_array($filters['type'], [ActeLiturgique::TYPE_BAPTEME, ActeLiturgique::TYPE_PREMIERE_COMMUNION], true)
                ? [$filters['type'], ActeLiturgique::TYPE_BAPTEME_PREMIERE_COMMUNION]
                : [$filters['type']];
            $query->whereIn('type_acte', $types);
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

        return [$unifiedActes, $stats, $filters];
    }

    /**
     * Valide les filtres du flux unifié reçus dans la query string.
     * Toute valeur inconnue est ignorée (aucune erreur, aucun filtre appliqué).
     */
    private function resolveActesFilters(Request $request): array
    {
        $texte = function (string $key) use ($request): string {
            $value = $request->query($key);
            return is_string($value) ? trim($value) : '';
        };

        // « filtre_type » et non « type » : SacrementLegacyGuard redirige toute URL liturgie
        // portant type=bapteme|premiere_communion vers le module Sacrements.
        $type = $texte('filtre_type');
        $statut = $texte('statut');
        $categories = [
            ActeLiturgique::CATEGORIE_EN_COURS,
            ActeLiturgique::CATEGORIE_SUCCES,
            ActeLiturgique::CATEGORIE_ECHEC,
        ];

        return [
            'type' => in_array($type, self::TYPES_FILTRABLES, true) ? $type : '',
            'statut' => in_array($statut, $categories, true) ? $statut : '',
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
     * Annonces qui concernent le membre connecté (il en est l'auteur ou le destinataire),
     * prières et actions de grâce exclues (suivies dans « Mes actes »).
     *
     * Paginées côté serveur (5 par page, plus récentes en premier) avec filtres dédiés
     * (recherche texte ann_q + statut regroupé ann_statut), indépendants des filtres
     * du flux « Mes actes ».
     *
     * @return array{0: LengthAwarePaginator, 1: array}
     */
    private function loadMesAnnonces(Request $request, User $user): array
    {
        $filters = $this->resolveAnnoncesFilters($request);

        $query = ActeLiturgique::query()
            ->annonces()
            ->where(function (Builder $q) use ($user) {
                $q->where('created_by', $user->id)
                    ->orWhere('membre_id', $user->id);
            })
            ->where(function (Builder $q) {
                // Prières et actions de grâce : hors « Mes annonces » (voir « Mes actes »)
                $q->whereNull('type_acte')
                    ->orWhereNotIn('type_acte', [ActeLiturgique::TYPE_PRIERE, ActeLiturgique::TYPE_GRACE]);
            });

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

        $mesAnnonces = $query
            ->with(['membre:id,prenom,nom', 'classe:id,nom', 'createur:id,prenom,nom'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(self::ANNONCES_PER_PAGE, ['*'], 'annonces_page')
            ->withQueryString()
            ->through(fn (ActeLiturgique $acte) => $this->enrichActeWithPermissions($acte, $user));

        return [$mesAnnonces, $filters];
    }

    /**
     * Enrichit un acte pour la vue unifiée (mêmes partials que le Responsable Famille) :
     * permissions, catégorie KPI, dossier sacrement avec lien de correction.
     */
    private function enrichActeForUnifiedView(ActeLiturgique $acte, User $user): ActeLiturgique
    {
        $acte = $this->enrichActeWithPermissions($acte, $user);

        // Pour les sacrements (dossiers de campagne) : circuit propre + lien de correction
        $type = strtolower((string) $acte->type_acte);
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

        // Visibilité stricte (Lot 14, correctif 4) : les pièces jointes et les
        // entrées d'audit documentaire ne sont transmises qu'aux personnes
        // autorisées (SacrementAccess::reads). Le téléchargement reste de toute
        // façon protégé côté serveur (403 dans SacrementController::piece).
        $autorise = \App\Support\SacrementAccess::reads($user, $acte);

        if (!$autorise && $acte->relationLoaded('piecesJointes')) {
            $acte->setRelation('piecesJointes', collect());
        }

        if (!$autorise && $acte->relationLoaded('historiques')) {
            $acte->setRelation(
                'historiques',
                $acte->historiques->reject(fn ($h) => strtolower((string) $h->statut_nouveau) === 'document_telecharge'),
            );
        }

        // Pièces jointes : lien de téléchargement protégé (contrôle d'accès dans SacrementController::piece)
        if ($acte->relationLoaded('piecesJointes')) {
            $acte->piecesJointes->each(function (ActeLiturgiquePieceJointe $piece) {
                $piece->setAttribute('url', route('sacrements.piece', $piece->id));
            });
        }

        return $acte;
    }

    public function certificat(Request $request, int $id)
    {
        $user    = Auth::user();
        $preview = $request->boolean('preview');
        $acte    = ActeLiturgique::with(['membre', 'classe', 'conducteur', 'pasteur', 'createur'])
            ->where(function ($query) use ($user) {
                $query->where('created_by', $user->id)
                    ->orWhere('membre_id', $user->id);
            })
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
            $logoDataUri  = $this->buildImageDataUri(public_path('images/logo.png'));
            $methoDataUri = $this->buildImageDataUri(public_path('images/metho.jpg'));
            $view = match ($typeActe) {
                'naissance' => 'pdf.fiche-naissance',
                'deces'     => 'pdf.fiche-deces',
                default     => 'pdf.fiche-demande',
            };

            $signatureConducteurDataUri = $this->buildSignatureDataUri($acte->conducteur?->signature_path);
            $signaturePasteurDataUri    = $this->buildSignatureDataUri($acte->pasteur?->signature_path);

            try {
                $pdf = Pdf::loadView($view, [
                    'acte'                      => $acte,
                    'logoDataUri'               => $logoDataUri,
                    'methoDataUri'              => $methoDataUri,
                    'signatureConducteurDataUri' => $signatureConducteurDataUri,
                    'signaturePasteurDataUri'   => $signaturePasteurDataUri,
                ])->setPaper('a4', 'portrait');

                $filename = 'fiche-' . ($acte->reference ?: ('acte-' . $acte->id)) . '.pdf';

                // Tracé dans l'historique, comme pour les autres espaces
                DocumentAuditService::record(
                    $acte->id,
                    'Fiche liturgique',
                    null,
                    $preview ? 'apercu' : 'telechargement',
                    $user,
                );

                return $this->respondWithPdf($pdf, $filename, $preview);
            } catch (\Throwable $e) {
                Log::error('Echec generation fiche membre-famille', [
                    'acte_id' => $acte->id,
                    'type_acte' => $typeActe,
                    'view' => $view,
                    'error' => $e->getMessage(),
                ]);

                return response()->json([
                    'error' => 'Erreur generation fiche',
                ], 500);
            }
        }

        if (!in_array($typeActe, $typesCertificat, true)) {
            abort(422, 'Un certificat PDF est disponible uniquement pour les actes de baptême et mariage.');
        }

        $pasteurSignature = $acte->pasteur?->signature_path && Storage::disk('public')->exists($acte->pasteur->signature_path)
            ? Storage::disk('public')->path($acte->pasteur->signature_path)
            : null;
        $signaturePath = $pasteurSignature;
        $signatureName = trim(($acte->pasteur->prenom ?? '') . ' ' . ($acte->pasteur->nom ?? '')) ?: null;
        $signatureRole = 'Pasteur';

        $signatureConducteurDataUri = $this->buildSignatureDataUri($acte->conducteur?->signature_path);
        $signaturePasteurDataUri    = $this->buildSignatureDataUri($acte->pasteur?->signature_path);

        $qrUrl = $acte->reference
            ? url('/certificat/verification/' . $acte->reference)
            : url('/certificat/verification/' . $acte->id);
        $qrDataUri = $this->buildQrDataUri($qrUrl);
        $logoDataUri = $this->buildImageDataUri(public_path('images/logo.png'));
        $scanDataUri = $this->buildImageDataUri(public_path('images/scan.png'))
            ?? $this->buildImageDataUri(public_path('images/image.png'));

        try {
            $pdf = Pdf::loadView('pdf.acte-liturgique-certificat', [
                'acte'                      => $acte,
                'signaturePath'             => $signaturePath,
                'signatureName'             => $signatureName,
                'signatureRole'             => $signatureRole,
                'signatureConducteurDataUri' => $signatureConducteurDataUri,
                'signaturePasteurDataUri'   => $signaturePasteurDataUri,
                'qrDataUri'                 => $qrDataUri,
                'logoDataUri'               => $logoDataUri,
                'scanDataUri'               => $scanDataUri,
            ])->setPaper('a4', 'landscape');

            $filename = 'certificat-' . ($acte->reference ?: ('acte-' . $acte->id)) . '.pdf';

            // Tracé dans l'historique, comme pour les autres espaces
            DocumentAuditService::record(
                $acte->id,
                'Certificat liturgique',
                null,
                $preview ? 'apercu' : 'telechargement',
                $user,
            );

            return $this->respondWithPdf($pdf, $filename, $preview);
        } catch (\Throwable $e) {
            Log::error('Echec generation certificat membre-famille', [
                'acte_id' => $acte->id,
                'type_acte' => $typeActe,
                'view' => 'pdf.acte-liturgique-certificat',
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Erreur generation certificat',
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
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
        ]);
    }

    private function buildSignatureDataUri(?string $signaturePath): ?string
    {
        if (empty($signaturePath)) {
            return null;
        }

        // Data URI directe (canvas/base64 déjà encodé)
        if (str_starts_with($signaturePath, 'data:image/')) {
            return $signaturePath;
        }

        $fullPath = Storage::disk('public')->exists($signaturePath)
            ? Storage::disk('public')->path($signaturePath)
            : null;

        if (!$fullPath) {
            return null;
        }

        $ext  = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION) ?: 'png');
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'gif'         => 'image/gif',
            'webp'        => 'image/webp',
            default       => 'image/png',
        };

        $raw = @file_get_contents($fullPath);
        return $raw !== false ? 'data:' . $mime . ';base64,' . base64_encode($raw) : null;
    }
}