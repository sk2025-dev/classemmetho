<?php

namespace App\Http\Controllers\Conducteur;

use App\Http\Controllers\Controller;
use App\Http\Requests\ActesLiturgiques\StoreActeLiturgiqueRequest;
use App\Http\Requests\ActesLiturgiques\TransitionActeLiturgiqueRequest;
use App\Models\ActeLiturgique;
use App\Models\User;
use App\Services\ActeLiturgiqueService;
use App\Services\CampagneSacrementService;
use App\Services\DocumentAuditService;
use App\Services\ProgrammeObsequesService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;

class LiturgieController extends Controller
{
    /** Nombre d'éléments par page dans les flux unifiés des onglets Conducteur. */
    public const FLUX_PER_PAGE = 5;

    /**
     * Préfixe de la query string pour chaque phase de flux. Il doit rester
     * identique côté frontend (SoumisesTab / FluxUnifieConducteur) et côté tests :
     * {prefixe}_page, {prefixe}_q, {prefixe}_type, {prefixe}_statut, {prefixe}_membre.
     */
    private const PREFIXES_FLUX = [
        'soumise' => 'soumises',
        'transmise' => 'transmises',
        'mes-demandes' => 'mes_demandes',
    ];

    /** Statuts proposés au filtre de l'onglet « Mes demandes d'acte » (tout le cycle de vie). */
    public const STATUTS_FLUX_MES_DEMANDES = [
        ActeLiturgique::STATUT_Soumise,
        ActeLiturgique::STATUT_EN_ATTENTE_CONDUCTEUR,
        ActeLiturgique::STATUT_TRANSMISE_AU_BUREAU_CONDUCTEUR,
        ActeLiturgique::STATUT_TRANSMISE_AU_PASTEUR,
        ActeLiturgique::STATUT_VALIDEE,
        ActeLiturgique::STATUT_PUBLIEE,
        ActeLiturgique::STATUT_REFUSEE_PAR_CONDUCTEUR,
        ActeLiturgique::STATUT_REFUSEE_PAR_BUREAU_CONDUCTEUR,
        ActeLiturgique::STATUT_REFUSEE_PAR_PASTEUR,
        ActeLiturgique::STATUT_REFUSEE_PAR_ADMIN,
        ActeLiturgique::STATUT_CELEBRE,
        ActeLiturgique::STATUT_TERMINE,
        ActeLiturgique::STATUT_ARCHIVEE,
        ActeLiturgique::STATUT_ANNULEE,
    ];

    /** Types d'acte sélectionnables dans les filtres des flux unifiés. */
    public const TYPES_FLUX_FILTRES = [
        ActeLiturgique::TYPE_BAPTEME,
        ActeLiturgique::TYPE_PREMIERE_COMMUNION,
        ActeLiturgique::TYPE_BAPTEME_PREMIERE_COMMUNION,
        ActeLiturgique::TYPE_MARIAGE,
        ActeLiturgique::TYPE_NAISSANCE,
        ActeLiturgique::TYPE_DECES,
        // Les demandes de prière font partie du flux unifié (jamais les annonces paroissiales).
        ...ActeLiturgique::PRIERE_TYPES,
    ];

    public function __construct(
        private ActeLiturgiqueService $service,
        private ProgrammeObsequesService $programme,
        private CampagneSacrementService $campagneSacrement,
    ) {}

    public function index(Request $request)
    {
        $user = Auth::user();
        $classIds = $user->getManagedClasses()->pluck('id')->toArray();

        // bureauConducteur et pasteur servent au repli de la stepline (buildStepline
        // du Responsable Famille lit acte.conducteur / bureau_conducteur / pasteur).
        $query = ActeLiturgique::with(['membre', 'classe', 'historiques.acteur', 'createur', 'conducteur', 'bureauConducteur:id,prenom,nom', 'pasteur:id,prenom,nom', 'piecesJointes'])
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
        $annoncesParoissiales = ActeLiturgique::with(['createur', 'family', 'membre', 'piecesJointes'])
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

        $demandesPriere = ActeLiturgique::with(['createur', 'family', 'membre', 'piecesJointes'])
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

        // Filtres dédiés de l'onglet « Calendrier » (query string calendrier_*) :
        // recherche conjoint/membre et bornes de période (yyyy-mm-dd depuis le sélecteur mois).
        $calFilterQ = trim((string) $request->query('calendrier_q', ''));
        $calFilterDebut = $request->query('calendrier_debut');
        $calFilterFin = $request->query('calendrier_fin');

        $calendarQuery = ActeLiturgique::with(['membre', 'classe'])
            ->whereIn('classe_id', $classIds)
            ->where('type_acte', ActeLiturgique::TYPE_MARIAGE)
            ->whereIn('statut', $calendarStatuses)
            ->whereNotNull('date_souhaitee')
            ->orderBy('date_souhaitee', 'asc');

        if ($calFilterQ !== '') {
            $likeCal = '%' . addcslashes($calFilterQ, '%_\\') . '%';
            $calendarQuery->where(function (Builder $w) use ($likeCal) {
                $w->where('details->conjoint_prenom', 'like', $likeCal)
                    ->orWhere('details->conjoint_nom', 'like', $likeCal)
                    ->orWhere('details->epoux_prenom', 'like', $likeCal)
                    ->orWhere('details->epoux_nom', 'like', $likeCal)
                    ->orWhereHas('membre', function (Builder $m) use ($likeCal) {
                        $m->where('nom', 'like', $likeCal)
                            ->orWhere('prenom', 'like', $likeCal);
                    });
            });
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $calFilterDebut)) {
            $calendarQuery->whereDate('date_souhaitee', '>=', $calFilterDebut);
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $calFilterFin)) {
            $calendarQuery->whereDate('date_souhaitee', '<=', $calFilterFin);
        }

        $calendarEvents = $calendarQuery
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

        // ── Flux unifiés paginés côté serveur (onglets « À valider » et « Transmises ») ──
        // Actes liturgiques + demandes de prière des familles, en excluant strictement
        // les annonces paroissiales / Flash Info (qui restent dans leur onglet dédié).
        // Chaque phase a ses propres paramètres de page et de filtres préfixés
        // (soumises_page / transmises_page…) pour ne pas qu'un onglet écrase l'autre.
        [$soumisesFlux, $soumisesFilters] = $this->loadFluxConducteur($request, $user, $classIds, 'soumise');
        [$transmisesFlux, $transmisesFilters] = $this->loadFluxConducteur($request, $user, $classIds, 'transmise');
        [$mesDemandesFlux, $mesDemandesFilters] = $this->loadFluxConducteur($request, $user, $classIds, 'mes-demandes');
        [$annoncesFlux, $annoncesFilters] = $this->loadAnnoncesFlux($request, $user, $classIds);

        return Inertia::render('Conducteur/Liturgie/Index', [
            'actes' => $actes,
            'annonces' => $annonces,
            'familyMembers' => $familyMembers,
            'classes' => $user->getManagedClasses()->values(),
            'calendarEvents' => $calendarEvents,
            'flashInfoPropres' => $flashInfoPropres,
            'authUserId' => $conducteurId,
            'annoncesFlux' => $annoncesFlux,
            'annoncesFilters' => $annoncesFilters,
            'calendarFilters' => [
                'q' => $calFilterQ,
                'debut' => $calFilterDebut,
                'fin' => $calFilterFin,
            ],
            'soumisesFlux' => $soumisesFlux,
            'transmisesFlux' => $transmisesFlux,
            'mesDemandesFlux' => $mesDemandesFlux,
            'soumisesFilters' => $soumisesFilters,
            'transmisesFilters' => $transmisesFilters,
            'mesDemandesFilters' => $mesDemandesFilters,
        ]);
    }

    /**
     * Flux unifié d'une phase du circuit d'acte du Conducteur (5 par page,
     * triés par dernière modification la plus récente).
     *
     * Phases « soumise » / « transmise » : fusionne les actes liturgiques ET
     * les demandes de prière des familles (family_id renseigné), en excluant
     * strictement les annonces paroissiales et Flash Info.
     * Phase « mes-demandes » : uniquement les actes, dossiers sacrements et
     * demandes de prière initiés par le conducteur connecté (created_by =
     * $user->id), annonces exclues, tout statut confondu.
     *
     * @return array{0: \Illuminate\Pagination\LengthAwarePaginator, 1: array}
     */
    private function loadFluxConducteur(Request $request, User $user, array $classIds, string $phase): array
    {
        // Préfixe de la query string (soumises_* / transmises_* / mes_demandes_*) :
        // il doit rester identique côté frontend et côté tests.
        $prefixe = self::PREFIXES_FLUX[$phase] ?? 'soumises';
        $filters = $this->resolveFluxFilters($request, $prefixe);

        if ($phase === 'mes-demandes') {
            // « Mes demandes d'acte » : ce que le conducteur a initié lui-même
            // (y compris ses dossiers sacrements et ses propres prières), hors annonces.
            $query = $this->fluxUnifieBaseQuery($classIds, $user, false)
                ->where('created_by', $user->id);
        } else {
            $query = $this->fluxUnifieBaseQuery($classIds, $user);
        }

        // Conditions de phase, miroir des prédicats frontend
        // isAwaitingConductor (« À valider ») et isTransmittedActe (« Transmises »).
        // La phase « mes-demandes » traverse tout le cycle de vie : aucun filtre de statut.
        // NB : les deux branches (cycle sacrementaire / prières) doivent être
        // encapsulées dans UN groupe, sinon l'orWhere s'applique à toute la
        // requête et neutralise les exclusions ainsi que les filtres.
        if ($phase !== 'mes-demandes') {
            $query->where(function (Builder $groupePhase) use ($phase) {
                $groupePhase
                    ->where(function (Builder $cycle) use ($phase) {
                        if ($phase === 'soumise') {
                            $cycle->where(function (Builder $sansCampagne) {
                                $sansCampagne->whereNull('campagne_id')
                                    ->whereIn('statut', [
                                        ActeLiturgique::STATUT_Soumise,
                                        ActeLiturgique::STATUT_EN_ATTENTE_CONDUCTEUR,
                                    ]);
                            })
                                ->orWhere(function (Builder $avecCampagne) {
                                    $avecCampagne->whereNotNull('campagne_id')
                                        ->whereIn('suivi_sacrement->etape', ['soumis', 'a_corriger']);
                                });
                        } else {
                            $cycle->where(function (Builder $sansCampagne) {
                                $sansCampagne->whereNull('campagne_id')
                                    ->whereIn('statut', [
                                        ActeLiturgique::STATUT_TRANSMISE_AU_BUREAU_CONDUCTEUR,
                                        ActeLiturgique::STATUT_TRANSMISE_AU_PASTEUR,
                                    ]);
                            })
                                ->orWhere(function (Builder $avecCampagne) {
                                    $avecCampagne->whereNotNull('campagne_id')
                                        ->where('suivi_sacrement->etape', 'transmis');
                                });
                        }
                    })
                    ->orWhere(function (Builder $prieres) use ($phase) {
                        if ($phase === 'soumise') {
                            // Demandes de prière des familles en attente de traitement
                            $prieres->whereIn('type_acte', ActeLiturgique::PRIERE_TYPES)
                                ->whereNotNull('family_id')
                                ->where('statut', ActeLiturgique::STATUT_Soumise);
                        } else {
                            // Prières transmises au bureau des conducteurs / au pasteur
                            $prieres->whereIn('type_acte', ActeLiturgique::PRIERE_TYPES)
                                ->whereNotNull('family_id')
                                ->whereIn('statut', [
                                    ActeLiturgique::STATUT_TRANSMISE_AU_BUREAU_CONDUCTEUR,
                                    ActeLiturgique::STATUT_TRANSMISE_AU_PASTEUR,
                                ]);
                        }
                    });
            });
        }

        if ($filters['type'] !== '') {
            // « Baptême » et « Première communion » incluent aussi le dossier combiné
            $types = in_array($filters['type'], [
                ActeLiturgique::TYPE_BAPTEME,
                ActeLiturgique::TYPE_PREMIERE_COMMUNION,
            ], true)
                ? [$filters['type'], ActeLiturgique::TYPE_BAPTEME_PREMIERE_COMMUNION]
                : [$filters['type']];
            $query->whereIn('type_acte', $types);
        }

        if ($filters['statut'] !== '') {
            $query->where('statut', $filters['statut']);
        }

        if ($filters['membre'] !== null) {
            $query->where('membre_id', $filters['membre']);
        }

        if ($filters['q'] !== '') {
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $query->where(function (Builder $w) use ($like) {
                $w->where('reference', 'like', $like)
                    ->orWhere('type_acte', 'like', $like)
                    ->orWhere('details->titre', 'like', $like)
                    ->orWhere('details->contenu', 'like', $like)
                    ->orWhereHas('membre', function (Builder $m) use ($like) {
                        $m->where('nom', 'like', $like)
                            ->orWhere('prenom', 'like', $like);
                    });
            });
        }

        $flux = $query
            ->with([
                'membre.classe:id,nom',
                'membre.family:id,nom',
                'family:id,nom',
                'classe:id,nom',
                'createur:id,prenom,nom,telephone,email',
                'historiques.acteur:id,prenom,nom,role',
                'conducteur:id,prenom,nom,telephone,email',
                // Repli de la stepline (mêmes relations que le flux Responsable Famille) :
                // sans elles, les étapes « Bureau des conducteurs » et « Pasteur »
                // restent muettes dans UnifiedActeCard / buildStepline.
                'bureauConducteur:id,prenom,nom',
                'pasteur:id,prenom,nom',
                'piecesJointes',
            ])
            // Tri par dernière mise à jour (le plus récent en haut),
            // avec l'identifiant en départage pour un ordre stable.
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(self::FLUX_PER_PAGE, ['*'], "{$prefixe}_page")
            ->withQueryString()
            ->through(fn (ActeLiturgique $acte) => $this->enrichActeForFlux($acte, $user));

        return [$flux, $filters];
    }

    /**
     * Flux de l'onglet fusionné « Annonces » : uniquement les annonces
     * paroissiales (Flash Info, annonces liturgiques, annonces générales),
     * 5 par page, les plus récentes en haut.
     *
     * Exclusion STRICTE des prières / actions de grâce des familles
     * (types « priere » et « grace » déjà couverts par les flux unifiés) :
     * une annonce paroissiale n'a pas de family_id (créée par un conducteur,
     * un admin ou une famille pour la paroisse entière).
     *
     * Filtres dédiés (query string préfixée « annonces_ ») :
     * annonces_q (titre / contenu / référence), annonces_type
     * (annonce | annonce_liturgique | generale), annonces_statut (groupe :
     * attente | publiee | archivee | refusee — miroir de annGroupeStatut côté
     * frontend) et annonces_debut / annonces_fin (période sur created_at).
     *
     * @return array{0: \Illuminate\Pagination\LengthAwarePaginator, 1: array}
     */
    private function loadAnnoncesFlux(Request $request, User $user, array $classIds): array
    {
        $texte = function (string $key) use ($request): string {
            $value = $request->query($key);
            return is_string($value) ? trim($value) : '';
        };

        $type = $texte('annonces_type');
        $statut = $texte('annonces_statut');
        $debut = $texte('annonces_debut');
        $fin = $texte('annonces_fin');

        // Groupes de statuts (miroir de annGroupeStatut / ANN_GROUPES côté frontend).
        $groupesStatuts = [
            'attente' => [
                ActeLiturgique::STATUT_Soumise,
                ActeLiturgique::STATUT_EN_ATTENTE_CONDUCTEUR,
                ActeLiturgique::STATUT_TRANSMISE_AU_BUREAU_CONDUCTEUR,
                ActeLiturgique::STATUT_TRANSMISE_AU_PASTEUR,
                ActeLiturgique::STATUT_VALIDEE,
            ],
            'publiee' => [
                ActeLiturgique::STATUT_PUBLIEE,
                ActeLiturgique::STATUT_CELEBRE,
            ],
            'archivee' => [
                ActeLiturgique::STATUT_ARCHIVEE,
                ActeLiturgique::STATUT_TERMINE,
                ActeLiturgique::STATUT_ANNULEE,
            ],
            'refusee' => [
                ActeLiturgique::STATUT_REFUSEE_PAR_CONDUCTEUR,
                ActeLiturgique::STATUT_REFUSEE_PAR_BUREAU_CONDUCTEUR,
                ActeLiturgique::STATUT_REFUSEE_PAR_PASTEUR,
                ActeLiturgique::STATUT_REFUSEE_PAR_ADMIN,
            ],
        ];

        // Valeurs normalisées retournées au frontend (état contrôlé des filtres).
        $filters = [
            'q' => mb_substr($texte('annonces_q'), 0, 100),
            'type' => in_array($type, [
                ActeLiturgique::TYPE_ANNOUNCE,
                ActeLiturgique::TYPE_ANNOUNCE_LITURGIQUE,
                ActeLiturgique::TYPE_GENERALE,
            ], true) ? $type : '',
            'statut' => isset($groupesStatuts[$statut]) ? $statut : '',
            'debut' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $debut) ? $debut : '',
            'fin' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin) ? $fin : '',
        ];

        $query = ActeLiturgique::query()
            // Périmètre : classes gérées + annonces paroissiales sans classe.
            ->where(function (Builder $perimetre) use ($classIds) {
                $perimetre->whereIn('classe_id', $classIds)
                    ->orWhereNull('classe_id');
            })
            // Annonces paroissiales stricto sensu : sans famille, et en excluant
            // strictement les prières / actions de grâce déjà traitées dans les
            // flux unifiés « À valider » / « Transmises ».
            ->whereNull('family_id')
            ->whereIn('type_acte', [
                ActeLiturgique::TYPE_ANNOUNCE,
                ActeLiturgique::TYPE_ANNOUNCE_LITURGIQUE,
                ActeLiturgique::TYPE_GENERALE,
            ])
            ->whereNotIn('type_acte', [
                ActeLiturgique::TYPE_PRIERE,
                ActeLiturgique::TYPE_GRACE,
            ]);

        if ($filters['type'] !== '') {
            $query->where('type_acte', $filters['type']);
        }

        if ($filters['statut'] !== '') {
            $query->whereIn('statut', $groupesStatuts[$filters['statut']]);
        }

        if ($filters['q'] !== '') {
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $query->where(function (Builder $w) use ($like) {
                $w->where('reference', 'like', $like)
                    ->orWhere('details->titre', 'like', $like)
                    ->orWhere('details->contenu', 'like', $like);
            });
        }

        if ($filters['debut'] !== '') {
            $query->whereDate('created_at', '>=', $filters['debut']);
        }

        if ($filters['fin'] !== '') {
            $query->whereDate('created_at', '<=', $filters['fin']);
        }

        $flux = $query
            ->with(['membre', 'classe:id,nom', 'createur:id,prenom,nom,telephone,email'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::FLUX_PER_PAGE, ['*'], 'annonces_page')
            ->withQueryString()
            ->through(fn (ActeLiturgique $acte) => $this->enrichActeWithPermissions($acte, $user));

        return [$flux, $filters];
    }

    /**
     * Requête de base du flux unifié du Conducteur : périmètre des classes gérées,
     * exclusion stricte des annonces / Flash Info et (sauf $exclurePropres = false,
     * phase « mes-demandes ») des demandes propres du Conducteur.
     */
    private function fluxUnifieBaseQuery(array $classIds, User $user, bool $exclurePropres = true): Builder
    {
        $query = ActeLiturgique::query()
            ->where(function (Builder $perimetre) use ($classIds) {
                $perimetre->whereIn('classe_id', $classIds)
                    ->orWhere(function (Builder $sansClasse) {
                        // Les demandes de prière peuvent être paroissiales (sans classe)
                        $sansClasse->whereNull('classe_id')
                            ->whereIn('type_acte', ActeLiturgique::PRIERE_TYPES);
                    });
            })
            // Flux unifié : actes liturgiques + demandes de prière des familles.
            // Exclusion : annonces paroissiales / Flash Info. Une demande de prière de
            // famille porte toujours un family_id (créée via les contrôleurs RF/Conducteur),
            // tandis que les annonces Flash Info ont family_id null.
            ->where(function (Builder $w) {
                $w->whereNotIn('type_acte', ActeLiturgique::ANNOUNCE_TYPES)
                    ->orWhere(function (Builder $prieres) {
                        $prieres->whereIn('type_acte', ActeLiturgique::PRIERE_TYPES)
                            ->whereNotNull('family_id');
                    });
            });

        // On n'affiche pas les demandes soumises par le Conducteur lui-même
        // (sauf dossiers sacrements), pour ne pas lui demander de valider ses propres demandes.
        // Exception : la phase « mes-demandes » cherche précisément ses propres demandes.
        if ($exclurePropres) {
            $query->where(function (Builder $w) use ($user) {
                $w->where('created_by', '!=', $user->id)
                    ->orWhereNull('created_by')
                    ->orWhereIn('type_acte', [
                        ActeLiturgique::TYPE_BAPTEME,
                        ActeLiturgique::TYPE_PREMIERE_COMMUNION,
                        ActeLiturgique::TYPE_BAPTEME_PREMIERE_COMMUNION,
                    ]);
            });
        }

        return $query;
    }

    /**
     * Valide les filtres dédiés d'une phase de flux (query string préfixée :
     * {prefixe}_q, {prefixe}_type, {prefixe}_statut, {prefixe}_membre —
     * « soumises », « transmises » ou « mes_demandes », cf. loadFluxConducteur).
     * Toute valeur inconnue est ignorée (aucune erreur, aucun filtre appliqué).
     */
    private function resolveFluxFilters(Request $request, string $prefixe): array
    {
        $texte = function (string $key) use ($request): string {
            $value = $request->query($key);
            return is_string($value) ? trim($value) : '';
        };

        $statutsValides = match ($prefixe) {
            'transmises' => [
                ActeLiturgique::STATUT_TRANSMISE_AU_BUREAU_CONDUCTEUR,
                ActeLiturgique::STATUT_TRANSMISE_AU_PASTEUR,
            ],
            'mes_demandes' => self::STATUTS_FLUX_MES_DEMANDES,
            default => [
                ActeLiturgique::STATUT_Soumise,
                ActeLiturgique::STATUT_EN_ATTENTE_CONDUCTEUR,
            ],
        };

        $type = $texte("{$prefixe}_type");
        $statut = $texte("{$prefixe}_statut");
        $membre = $texte("{$prefixe}_membre");

        return [
            'q' => mb_substr($texte("{$prefixe}_q"), 0, 100),
            'type' => in_array($type, self::TYPES_FLUX_FILTRES, true) ? $type : '',
            'statut' => in_array($statut, $statutsValides, true) ? $statut : '',
            'membre' => ctype_digit($membre) && (int) $membre > 0 ? (int) $membre : null,
        ];
    }

    /**
     * Enrichit un acte du flux unifié pour l'affichage Conducteur
     * (mêmes attributs que la prop « actes » historique).
     */
    private function enrichActeForFlux(ActeLiturgique $acte, User $user): ActeLiturgique
    {
        $acte->demandeur_is_conducteur = $acte->created_by === $user->id;
        $acte->programme_est_clos = strtoupper((string) (($acte->details['programme_statut'] ?? 'OUVERT'))) === 'CLOS';

        return $this->enrichActeWithPermissions($acte, $user);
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

    /**
     * Création d'une annonce paroissiale depuis l'onglet fusionné « Annonces » :
     * annonce liturgique ou annonce générale (Flash Info passe par
     * POST /conducteur/flash-info, inchangé). L'annonce est créée au statut
     * SOUMISE, sans famille (annonces paroissiales), en attente de validation.
     */
    public function storeAnnonceParoissiale(Request $request)
    {
        $validated = $request->validate([
            'type' => ['required', 'string', \Illuminate\Validation\Rule::in([
                ActeLiturgique::TYPE_ANNOUNCE_LITURGIQUE,
                ActeLiturgique::TYPE_GENERALE,
            ])],
            'titre' => 'required|string|max:255',
            'contenu' => 'required|string|max:2000',
            'date_expiration' => 'nullable|date|after:now',
            'membre_id' => 'nullable|exists:users,id',
        ], [
            'titre.required' => 'Le titre est obligatoire.',
            'contenu.required' => 'Le contenu est obligatoire.',
            'type.in' => 'Type d\'annonce invalide.',
        ]);

        $user = Auth::user();

        $acte = ActeLiturgique::create([
            'reference' => 'CDT-' . strtoupper(uniqid()),
            'type_acte' => $validated['type'],
            'statut' => ActeLiturgique::STATUT_Soumise,
            'details' => [
                'titre' => $validated['titre'],
                'contenu' => $validated['contenu'],
            ],
            'date_souhaitee' => now(),
            'date_publication' => null,
            'date_expiration' => $validated['date_expiration'] ?? null,
            'created_by' => $user->id,
            'conducteur_id' => $user->id,
            'membre_id' => $validated['membre_id'] ?? null,
            'classe_id' => $user->classe_id ?? null,
            'est_annonce' => true,
            'family_id' => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Annonce soumise. Elle sera publiée après validation par l\'administrateur.',
            'annonce' => $acte->fresh(),
        ]);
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

                DocumentAuditService::record($acte->id, 'Fiche liturgique', null, 'telechargement', $user);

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

            DocumentAuditService::record($acte->id, 'Certificat liturgique', null, 'telechargement', $user);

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
                    // Aperçu en ligne : tracé dans l'historique comme les téléchargements
                    DocumentAuditService::recordForMany($actes->pluck('id'), 'Fiche du conducteur (regroupée)', null, 'apercu', $user);

                    return $pdf->stream($filename);
                }

                DocumentAuditService::recordForMany($actes->pluck('id'), 'Fiche du conducteur (regroupée)', null, 'telechargement', $user);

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
                // Aperçu en ligne : tracé dans l'historique comme les téléchargements
                DocumentAuditService::record($acte->id, 'Fiche du conducteur', null, 'apercu', $user);

                return $pdf->stream($filename);
            }

            DocumentAuditService::record($acte->id, 'Fiche du conducteur', null, 'telechargement', $user);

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

        DocumentAuditService::recordForMany($actes->pluck('id'), 'Fiche du conducteur', 'envoyée par courriel à '.$payload['destinataire'], 'export', $user);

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

        $libelleFiche = $prefix === 'Priere' ? 'Fiche de prière' : 'Fiche de demande';

        if ($request->query('preview')) {
            // Aperçu en ligne : tracé dans l'historique comme les téléchargements
            DocumentAuditService::record($acte->id, $libelleFiche, null, 'apercu', $user);

            return $pdf->stream($filename);
        }

        DocumentAuditService::record($acte->id, $libelleFiche, null, 'telechargement', $user);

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
