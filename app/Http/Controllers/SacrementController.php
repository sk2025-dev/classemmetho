<?php

namespace App\Http\Controllers;

use App\Models\ActeLiturgique;
use App\Models\ActeLiturgiquePieceJointe;
use App\Models\CampagneSacrement;
use App\Models\Classe;
use App\Models\ListeSacrement;
use App\Models\User;
use App\Services\CampagneSacrementService;
use App\Services\DocumentAuditService;
use App\Services\SacrementWorkflowService;
use App\Support\SacrementAccess as Access;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class SacrementController extends Controller
{
    public function __construct(private SacrementWorkflowService $workflow) {}

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless(Access::allowed($user), 403);

        // Récupérer toutes les campagnes, mais privilégier la campagne actuellement ouverte
        $campaigns = CampagneSacrement::orderBy('annee', 'desc')->get();
        $openCampaign = $campaigns->first(fn ($c) => $c->statut === CampagneSacrement::STATUT_OUVERTE && $c->isCurrentlyOpen());

        // Sélection de la campagne : priorité au paramètre, puis campagne ouverte, puis la plus récente
        $campaign = $request->filled('campagne_id')
            ? $campaigns->firstWhere('id', (int) $request->campagne_id)
            : ($openCampaign ?? $campaigns->first());

        // Construire la requête de base
        $query = ActeLiturgique::with([
            'membre:id,nom,prenom',
            'classe:id,nom',
            'historiques.acteur:id,nom,prenom',
            'piecesJointes',
        ]);

        // Filtre par campagne : on ne garde que les dossiers de la campagne sélectionnée
        // (toutes les inscriptions Baptême / Première Communion passent par /sacrements qui impose une campagne ouverte valide)
        if ($campaign) {
            $query->where('campagne_id', $campaign->id);
        } elseif (in_array($user->role, ['admin', 'pasteur'], true) || Access::bureau($user)) {
            // Pas de filtre campagne pour les rôles élevés = toutes les campagnes
        } else {
            // Pour les autres rôles, ne rien afficher si aucune campagne n'est sélectionnée
            $query->whereRaw('1 = 0');
        }

        // Filtres par rôle (hormis admin/pasteur qui voient tout)
        if (! in_array($user->role, ['admin', 'pasteur'], true)) {
            $query->where(function ($q) use ($user) {
                $q->whereRaw('1 = 0');
                if (Access::responsable($user)) {
                    $q->orWhere('family_id', $user->family_id);
                }
                // FIX 2: Conducteur ET bureau_conducteur voient leurs classes gérées
                if (in_array($user->role, ['conducteur', 'bureau_conducteur'], true)) {
                    $managedClassIds = collect($user->getManagedClasses()->pluck('id'))
                        ->push($user->classe_id)
                        ->filter()
                        ->unique()
                        ->values()
                        ->all();
                    if (! empty($managedClassIds)) {
                        $q->orWhereIn('classe_id', $managedClassIds);
                    }
                }
                // Bureau voit aussi les listes transmises (toutes classes)
                if (Access::bureau($user)) {
                    $q->orWhereNotNull('liste_sacrement_id');
                }
            });
        }

        // Exclure les brouillons sauf pour le propriétaire ou admin
        $query->where(function ($q) use ($user) {
            if ($user->role === 'admin') {
                return;
            }
            // FIX 3: Protéger la clause d'exclusion des brouillons pour MySQL JSON
            $q->where(function ($sq) {
                $sq->whereNull('suivi_sacrement')
                    ->orWhereRaw('JSON_EXTRACT(suivi_sacrement, "$.etape") IS NULL')
                    ->orWhere('suivi_sacrement->etape', '!=', 'brouillon');
            });
            if (in_array($user->role, ['conducteur', 'bureau_conducteur'], true)) {
                $managedClassIds = collect($user->getManagedClasses()->pluck('id'))
                    ->push($user->classe_id)
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
                if (! empty($managedClassIds)) {
                    $q->orWhere(fn ($draft) => $draft->where('created_by', $user->id)->whereIn('classe_id', $managedClassIds));
                }
            }
            if (Access::responsable($user)) {
                $q->orWhere('family_id', $user->family_id);
            }
        });

        // Filtres additionnels
        foreach (['classe_id', 'type_acte'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->input($field));
            }
        }
        if ($request->filled('etape')) {
            $query->where('suivi_sacrement->etape', $request->etape);
        }
        if ($request->filled('search')) {
            $query->whereHas('membre', fn ($q) => $q->where('nom', 'like', '%'.$request->search.'%')->orWhere('prenom', 'like', '%'.$request->search.'%'));
        }

        $actes = $query->latest('id')->paginate(30)->withQueryString();

        $actes->through(function ($acte) use ($user, $campaign) {
            $row = $acte->toArray();
            // La relation brute (chemins de stockage inclus) ne part jamais au
            // client : seul le mapping snake_case filtré ci-dessous est exposé.
            unset($row['piecesJointes']);
            $row['bapteme_a_verifier'] = $acte->type_acte === 'premiere_communion' && ! (bool) \App\Models\UserSacrement::where('user_id', $acte->membre_id)->value('baptise');
            $row['peut_corriger'] = Access::owns($user, $acte);
            // FIX 2: utiliser les classes gérées pour peut_controler
            if (in_array($user->role, ['conducteur', 'bureau_conducteur'], true)) {
                $managedClassIds = collect($user->getManagedClasses()->pluck('id'))
                    ->push($user->classe_id)
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
                $row['peut_controler'] = ! empty($managedClassIds) && in_array($acte->classe_id, $managedClassIds);
            } else {
                $row['peut_controler'] = false;
            }
            if ($row['peut_controler']) {
                $row['indicateurs'] = $this->workflow->indicators($acte, $campaign);
            }
            // Les pieces jointes ne sont envoyees qu'aux personnes autorisees
            // a consulter le dossier (le reste ne voit aucune section documents).
            $row['pieces_jointes'] = Access::reads($user, $acte)
                ? $acte->piecesJointes->map(fn ($p) => ['id' => $p->id, 'nom' => $p->original_name, 'url' => route('sacrements.piece', $p), 'previewUrl' => route('sacrements.piece', ['piece' => $p, 'inline' => 1]), 'taille' => $p->size])
                : [];

            return $row;
        });

        // Listes de sacrements : filtrer par campagne si sélectionnée
        $lists = ListeSacrement::with('classe:id,nom');
        if ($campaign) {
            $lists->where('campagne_id', $campaign->id);
        } elseif (! in_array($user->role, ['admin', 'pasteur'], true) && ! Access::bureau($user)) {
            $lists->whereRaw('1 = 0');
        }
        if (! in_array($user->role, ['admin', 'pasteur'], true) && ! Access::bureau($user)) {
            if (in_array($user->role, ['conducteur', 'bureau_conducteur'], true)) {
                // FIX 2: utiliser les classes gérées pour les listes
                $managedClassIds = collect($user->getManagedClasses()->pluck('id'))
                    ->push($user->classe_id)
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
                if (! empty($managedClassIds)) {
                    $lists->whereIn('classe_id', $managedClassIds);
                } else {
                    $lists->whereRaw('1 = 0');
                }
            } else {
                $lists->whereRaw('1 = 0');
            }
        }

        $members = Access::canRegister($user)
            ? Access::candidates($user)->with('family')->get(['id', 'family_id', 'nom', 'prenom', 'classe_id', 'telephone', 'telephone2', 'email'])
                ->map(function ($member) use ($user) {
                    $family = $member->family;
                    $contactActor = (int) $member->family_id === (int) $user->family_id ? $user : null;
                    $phones = collect([$member->telephone, $member->telephone2, $family?->telephone, $family?->telephone2, $contactActor?->telephone, $contactActor?->telephone2])
                        ->map(fn ($phone) => trim((string) $phone))->filter()->unique()->values();

                    return [
                        'id' => $member->id, 'nom' => $member->nom, 'prenom' => $member->prenom, 'classe_id' => $member->classe_id,
                        'contacts' => ['telephone' => $phones->get(0, ''), 'telephone2' => $phones->get(1, ''),
                            'email' => $member->email ?: ($family?->email ?: ($contactActor?->email ?? ''))],
                    ];
                })
            : [];

        return Inertia::render('Sacrements/Index', [
            'ajoutMembreUrl' => Access::responsable($user) ? route('responsable_famille.members.create', ['family_id' => $user->family_id]) : null,
            'membrePreselectionne' => Access::responsable($user) && $request->filled('membre_id') ? User::where('family_id', $user->family_id)->where('id', $request->integer('membre_id'))->value('id') : null,
            'inscriptionType' => in_array($request->input('type_acte'), CampagneSacrementService::TYPES_GATED, true) ? $request->input('type_acte') : 'bapteme',
            'ouvrirInscription' => $request->boolean('inscription') && Access::canRegister($user) && $campaign?->isCurrentlyOpen(),
            'anciensDossiers' => $user->role === 'admin' ? ActeLiturgique::with('membre:id,nom,prenom')->whereNull('campagne_id')->whereIn('type_acte', CampagneSacrementService::TYPES_GATED)->whereIn('statut', ['SOUMISE', 'EN_ATTENTE_CONDUCTEUR', 'TRANSMISE_AU_BUREAU_CONDUCTEUR', 'TRANSMISE_AU_PASTEUR', 'VALIDEE'])->orderBy('id')->limit(100)->get(['id', 'reference', 'membre_id', 'type_acte', 'statut']) : [],
            'campagnes' => $campaigns->map(fn ($c) => $c->toArray() + ['est_ouverte' => $c->isCurrentlyOpen()]),
            'campagne' => $campaign ? $campaign->toArray() + ['est_ouverte' => $campaign->isCurrentlyOpen()] : null,
            'dossiers' => $actes,
            'listes' => $lists->latest('id')->get(),
            'membres' => $members,
            'classes' => in_array($user->role, ['admin', 'pasteur'], true) || Access::bureau($user) ? Classe::orderBy('nom')->get(['id', 'nom']) : [],
            'droits' => ['inscrire' => Access::canRegister($user), 'responsable' => Access::responsable($user), 'conducteur' => in_array($user->role, ['conducteur', 'bureau_conducteur'], true) && (bool) $user->classe_id,
                'bureau' => Access::bureau($user), 'pasteur' => $user->role === 'pasteur', 'admin' => $user->role === 'admin'],
            'filters' => $request->only(['campagne_id', 'classe_id', 'type_acte', 'etape', 'search']),
        ]);
    }

    private function dossierRules(): array
    {
        // Regex Unicode stricte : au moins 2 lettres, uniquement lettres, espaces, tirets, apostrophes, points, virgules, esperluette
        $strictNameRegex = '/^(?=(?:.*\p{L}){2,})[\p{L}\s\'\x{2019}\-\.,&]+$/u';
        // Regex pour lieux : au moins 2 lettres
        $strictLieuRegex = '/^(?=(?:.*\p{L}){2,}).+$/u';

        return ['details' => ['required', 'array:telephone,telephone2,email,parents,parrain,marraine,observations,bapteme_date,bapteme_lieu'],
            'details.bapteme_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'details.bapteme_lieu' => ['nullable', 'string', 'max:255', 'regex:' . $strictLieuRegex],
            'details.telephone' => ['nullable', 'string', 'max:50'],
            'details.telephone2' => ['nullable', 'string', 'max:50'],
            'details.email' => ['nullable', 'email', 'max:255'],
            'details.parents' => ['nullable', 'string', 'max:255', 'regex:' . $strictNameRegex],
            'details.parrain' => ['nullable', 'string', 'max:255', 'regex:' . $strictNameRegex],
            'details.marraine' => ['nullable', 'string', 'max:255', 'regex:' . $strictNameRegex],
            'details.observations' => ['nullable', 'string', 'max:2000']];
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->dossierRules() + [
            'membre_id' => ['required', 'integer'], 'type_acte' => ['required', Rule::in(CampagneSacrementService::TYPES_GATED)],
            'brouillon' => ['sometimes', 'boolean'], 'pieces_jointes' => ['nullable', 'array', 'max:5'],
            'pieces_jointes.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);
        $paths = [];
        try {
            DB::transaction(function () use ($data, $request, &$paths) {
                $acte = $this->workflow->create($data, $request->user());
                foreach ($request->file('pieces_jointes', []) as $file) {
                    $path = $file->store('sacrements/'.$acte->id, 'local');
                    $paths[] = $path;
                    ActeLiturgiquePieceJointe::create(['acte_id' => $acte->id, 'path' => $path,
                        'original_name' => $file->getClientOriginalName(), 'mime_type' => $file->getMimeType(),
                        'size' => $file->getSize(), 'uploaded_by' => $request->user()->id]);
                }
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($paths);
            throw $e;
        }

        return to_route('sacrements.index')->with('success', 'Dossier enregistré.');
    }

    public function action(Request $request)
    {
        $data = $request->validate([
            'campagne_id' => ['required', 'integer'], 'ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['integer', 'distinct'],
            'action' => ['required', Rule::in(['valider', 'retourner', 'exclure', 'soumettre', 'corriger', 'annuler', 'celebrer', 'planifier', 'rectifier', 'reporter', 'archiver'])],
            'commentaire' => ['nullable', 'string', 'max:2000'], 'revision' => ['nullable', 'integer'], 'revisions' => ['required', 'array'], 'revisions.*' => ['required', 'integer'],
        ]);
        if (in_array($data['action'], ['corriger', 'soumettre'], true)) {
            $data += $request->validate($this->dossierRules() + ['pieces_jointes' => ['nullable', 'array', 'max:5'], 'pieces_jointes.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120']]);
            $this->workflow->require(count($data['ids']) === 1, 'Corrigez un dossier à la fois.');
        }
        if (in_array($data['action'], ['celebrer', 'rectifier', 'planifier'], true)) {
            $perCandidate = $data['action'] !== 'planifier' && $request->has('sacrements');
            // Regex Unicode stricte pour lieu et célébrant : au moins 2 lettres
            $strictNameRegex = '/^(?=(?:.*\p{L}){2,})[\p{L}\s\'\x{2019}\-\.,&]+$/u';
            $strictLieuRegex = '/^(?=(?:.*\p{L}){2,}).+$/u';
            $data += $request->validate(['sacrement' => [$data['action'] === 'planifier' || $perCandidate ? 'nullable' : 'required', Rule::in(['bapteme', 'premiere_communion'])],
                'date' => array_filter(['required', 'date_format:Y-m-d', $data['action'] === 'planifier' ? null : 'before_or_equal:today']),
                'lieu' => ['required', 'string', 'max:255', 'regex:' . $strictLieuRegex],
                'celebrant' => ['required', 'string', 'max:255', 'regex:' . $strictNameRegex]]);
            if ($perCandidate) {
                $allowed = $data['action'] === 'celebrer' ? ['bapteme', 'premiere_communion', 'bapteme_premiere_communion'] : ['bapteme', 'premiere_communion'];
                $data += $request->validate(['sacrements' => ['required', 'array', 'min:1', 'max:100'], 'sacrements.*' => ['required', Rule::in($allowed)]]);
                $this->workflow->require(count($data['sacrements']) === count($data['ids']) && collect($data['ids'])->every(fn ($id) => isset($data['sacrements'][$id])), 'Précisez le sacrement pour chaque candidat sélectionné.');
            }
            if ($data['action'] === 'planifier') {
                $data += $request->validate(['formation' => ['required', Rule::in(['en_cours', 'terminee', 'non_requise'])]]);
            }
        }
        $paths = [];
        try {
            DB::transaction(function () use ($request, $data, &$paths) {
                $this->workflow->action($request->user(), $data['campagne_id'], $data['ids'], $data['action'], $data);
                foreach (in_array($data['action'], ['corriger', 'soumettre'], true) ? $request->file('pieces_jointes', []) : [] as $file) {
                    $path = $file->store('sacrements/'.$data['ids'][0], 'local');
                    $paths[] = $path;
                    ActeLiturgiquePieceJointe::create(['acte_id' => $data['ids'][0], 'path' => $path,
                        'original_name' => $file->getClientOriginalName(), 'mime_type' => $file->getMimeType(),
                        'size' => $file->getSize(), 'uploaded_by' => $request->user()->id]);
                }
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($paths);
            throw $e;
        }

        return back()->with('success', 'Décision enregistrée pour chaque dossier sélectionné.');
    }

    public function reprendre(Request $request)
    {
        $data = $request->validate(['campagne_id' => ['required', 'integer'], 'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'distinct'], 'commentaire' => ['required', 'string', 'max:2000']]);
        $this->workflow->reprendre($request->user(), $data['campagne_id'], $data['ids'], $data['commentaire']);

        return back()->with('success', 'Dossiers repris ; le conducteur doit effectuer un nouveau contrôle.');
    }

    public function transmit(Request $request)
    {
        $data = $request->validate(['campagne_id' => ['required', 'integer']]);
        $this->workflow->transmit($request->user(), $data['campagne_id']);

        return back()->with('success', 'Liste de classe transmise.');
    }

    public function decidePastoralCandidates(Request $request)
    {
        abort_unless($request->user()->role === 'pasteur', 403);
        $data = $request->validate([
            'candidats' => ['required', 'array', 'min:1'],
            'candidats.*.id' => ['required', 'integer', 'distinct'],
            'candidats.*.liste_id' => ['required', 'integer'],
            'candidats.*.revision' => ['required', 'integer'],
            'decision' => ['required', Rule::in(['valider', 'refuser'])],
            'commentaire' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->workflow->decidePastoralCandidates($request->user(), $data['candidats'], $data['decision'], $data['commentaire'] ?? '');
        return back()->with('success', 'Décision pastorale enregistrée pour '.count($data['candidats']).' candidat(s).');
    }

    public function refuseCandidate(Request $request, ListeSacrement $liste, int $candidate)
    {
        $data = $request->validate(['commentaire' => ['required', 'string', 'max:2000']]);
        $this->workflow->refuseCandidate($request->user(), $liste->id, $candidate, $data['commentaire']);

        return back()->with('success', 'Candidat refusé. Les autres inscriptions de la liste sont conservées.');
    }

    public function decideBatch(Request $request)
    {
        abort_unless(Access::bureau($request->user()), 403);
        $data = $request->validate([
            'campagne_id' => ['required', 'integer'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer', 'distinct'],
            'commentaire' => ['nullable', 'string', 'max:2000'],
        ]);
        DB::transaction(function () use ($data, $request) {
            CampagneSacrement::lockForUpdate()->findOrFail($data['campagne_id']);
            $ids = $data['ids'];
            sort($ids);
            foreach ($ids as $id) {
                $list = ListeSacrement::where('campagne_id', $data['campagne_id'])->lockForUpdate()->findOrFail($id);
                $this->workflow->decideList($request->user(), $list->id, 'valider', $data['commentaire'] ?? '', 'bureau');
            }
        });

        return back()->with('success', count($data['ids']).' liste(s) validée(s) et transmise(s) au pasteur.');
    }

    public function decide(Request $request, ListeSacrement $liste)
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['valider', 'retourner', 'refuser'])],
            'commentaire' => ['nullable', 'string', 'max:2000'], 'statut' => ['required', 'string']]);
        $this->workflow->decideList($request->user(), $liste->id, $data['decision'], $data['commentaire'] ?? '', $data['statut']);

        return back()->with('success', 'Décision sur la liste enregistrée.');
    }

    public function campaign(Request $request, CampagneSacrementService $service)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate(['action' => ['required', Rule::in(['ouvrir', 'fermer', 'reouvrir', 'archiver'])], 'id' => ['nullable', 'integer']]);
        if (in_array($data['action'], ['ouvrir', 'reouvrir'], true)) {
            $data += $request->validate([
                'annee' => ['required', 'integer', 'min:2000', 'max:2100'], 'titre' => ['required', 'string', 'max:255'],
                'date_ouverture' => ['required', 'date_format:Y-m-d'], 'date_fermeture' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_ouverture'],
                'motif_reouverture' => [$data['action'] === 'reouvrir' ? 'required' : 'nullable', 'string', 'max:255'],
            ]);
        }
        try {
            match ($data['action']) {
                'ouvrir' => $service->ouvrir($data, $request->user()->id),
                'fermer' => $service->fermer(CampagneSacrement::findOrFail($data['id'] ?? 0), $request->user()->id),
                'reouvrir' => $service->reouvrir(CampagneSacrement::findOrFail($data['id'] ?? 0), $data, $request->user()->id),
                'archiver' => $this->workflow->archiveCampaign($request->user(), $data['id'] ?? 0),
            };
        } catch (\InvalidArgumentException $e) {
            $this->workflow->require(false, $e->getMessage());
        }

        return back()->with('success', 'Campagne mise à jour.');
    }

    public function piece(Request $request, ActeLiturgiquePieceJointe $piece)
    {
        abort_unless($piece->acte && Access::reads($request->user(), $piece->acte), 403);

        $disk = str_starts_with($piece->path, 'sacrements/') ? 'local' : 'public';
        $diskObj = Storage::disk($disk);
        abort_unless($diskObj->exists($piece->path), 404);

        $nomOriginal = (string) ($piece->original_name ?: basename((string) $piece->path));
        $mime = $diskObj->mimeType($piece->path);

        // Content-Disposition (RFC 6266) : le nom original peut contenir des
        // accents. Symfony leve une InvalidArgumentException si le « fallback »
        // n'est pas du pur ASCII — on fournit donc explicitement un fallback
        // ASCII calcule, en plus du filename* UTF-8 (nom original intact).
        $fallbackAscii = $this->asciiFilenameFallback($nomOriginal);

        $response = new BinaryFileResponse(new \Symfony\Component\HttpFoundation\File\File($diskObj->path($piece->path)));
        if ($mime) {
            $response->headers->set('Content-Type', $mime);
        }
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $nomOriginal,
            $fallbackAscii,
        );

        // Aperçu en ligne (?inline=1) : comme le telechargement, l'apercu
        // effectif laisse une trace dans l'historique (action « apercu »).
        if ($request->boolean('inline')) {
            // Securite : un SVG ou HTML televerse par un utilisateur et servi
            // en ligne sur notre origine serait du XSS stocke. On ne rend en
            // ligne que les formats de confiance (PDF, PNG, JPEG) ; tout le
            // reste reste en telechargement (attachment).
            $formatsDeConfiance = ['application/pdf', 'image/png', 'image/jpeg'];
            $apercuEffectue = false;

            if ($mime && in_array($mime, $formatsDeConfiance, true)) {
                $response->setContentDisposition(
                    ResponseHeaderBag::DISPOSITION_INLINE,
                    $nomOriginal,
                    $fallbackAscii,
                );
                $apercuEffectue = true;
            }

            // Defense en profondeur : meme un format accepte ne doit jamais
            // s'executer ni etre interprete comme une page.
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            $response->headers->set('Content-Security-Policy', "sandbox; default-src 'none'; img-src 'self' data:;");

            // Trace d'audit : apercu si rendu en ligne, telechargement sinon
            // (format non de confiance force en attachment).
            DocumentAuditService::record(
                $piece->acte->id,
                'Pièce jointe',
                $piece->original_name,
                $apercuEffectue ? 'apercu' : 'telechargement',
                $request->user(),
            );

            return $response;
        }

        DocumentAuditService::record(
            $piece->acte->id,
            'Pièce jointe',
            $piece->original_name,
            'telechargement',
            $request->user(),
        );

        return $response;
    }

    /**
     * Fallback ASCII d'un nom de fichier pour l'en-tete Content-Disposition
     * (RFC 6266). Symfony exige un fallback purge de tout caractere non-ASCII
     * (accents, %, slashes). Iconv n'est pas toujours disponible (Windows),
     * on retombe donc sur un simple filtrage, puis sur un nom neutre.
     */
    private function asciiFilenameFallback(string $name): string
    {
        $translit = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
        $ascii = is_string($translit) && $translit !== '' ? $translit : preg_replace('/[^\x20-\x7E]/', '', $name);
        $ascii = str_replace(['/', '\\', '%', '"'], ['-', '-', '-', ''], (string) $ascii);
        $ascii = trim((string) preg_replace('/\s+/', ' ', $ascii));

        return $ascii !== '' ? $ascii : 'document';
    }

    public function certificate(Request $request, ActeLiturgique $acte, string $type)
    {
        abort_unless(Access::reads($request->user(), $acte), 403);
        $celebration = $acte->suivi_sacrement['celebrations'][$type] ?? null;
        $ancienneVersion = false;
        if ($request->filled('version') && $celebration && (int) $request->version !== (int) ($celebration['version'] ?? 1)) {
            $celebration = collect($acte->suivi_sacrement['versions_certificats'][$type] ?? [])->firstWhere('version', (int) $request->version);
            $ancienneVersion = true;
        }
        abort_unless($celebration, 422, 'Le sacrement doit avoir été confirmé par le pasteur.');

        // Libellé lisible pour l'historique : aucun type technique en brut.
        $libelleType = match ($type) {
            'bapteme' => 'baptême',
            'premiere_communion' => 'première communion',
            'bapteme_premiere_communion' => 'baptême et première communion',
            default => mb_strtolower(str_replace('_', ' ', $type)),
        };
        $referenceRegistre = trim((string) ($celebration['reference'] ?? '')) ?: ('registre-acte-'.$acte->id);
        $nomFichier = $referenceRegistre.'-v'.($celebration['version'] ?? 1);

        DocumentAuditService::record(
            $acte->id,
            'Certificat de '.$libelleType,
            $nomFichier,
            'export',
            $request->user(),
        );

        return Pdf::loadView('sacrements.certificat', compact('acte', 'celebration', 'type', 'ancienneVersion'))->download($nomFichier.'.pdf');
    }

    public function listPdf(Request $request, ListeSacrement $liste)
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['admin', 'pasteur'], true) || Access::bureau($user)
            || (in_array($user->role, ['conducteur', 'bureau_conducteur'], true) && (int) $user->classe_id === (int) $liste->classe_id), 403);
        $liste->load('classe', 'campagne', 'dossiers:id,liste_sacrement_id');

        DocumentAuditService::recordForMany(
            $liste->dossiers->pluck('id'),
            'Liste des sacrements',
            'liste #'.$liste->id.' (classe '.($liste->classe?->nom ?? '?').')',
            'export',
            $user,
        );

        return Pdf::loadView('sacrements.liste', compact('liste'))->download('liste-'.$liste->id.'-v'.$liste->version.'.pdf');
    }
}
