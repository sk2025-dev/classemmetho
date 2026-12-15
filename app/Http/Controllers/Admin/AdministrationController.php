<?php

namespace App\Http\Controllers\Admin;

use Inertia\Inertia;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use App\Models\Inscription;
use App\Models\Family;
use App\Models\Classe;
use App\Models\ClassTransferRequest;
use App\Services\TransferWorkflowService;
use App\Helpers\PhotoHelper;
use App\Models\Ville;

use App\Models\Fonction; // <--- MODÈLE FONCTIONS CONSERVÉ
use App\Models\User;

use App\Http\Controllers\Controller;

// Importation des Form Requests pour la validation propre
use App\Http\Requests\Admin\StoreClasseRequest;
use App\Http\Requests\Admin\UpdateClasseRequest;
use App\Http\Requests\Admin\StoreMembreRequest;
use App\Http\Requests\Admin\UpdateMembreRequest;

class AdministrationController extends Controller
{
    public function index()
    {
        // Cette page charge et formate tous les comptes de la plateforme
        // (~1700+, avec relations famille/classe/sacrements) : ça dépasse
        // régulièrement le memory_limit CLI par défaut (128M — vu en
        // pratique jusqu'à ~240M de pic), ce qui provoquait une 500
        // "Allowed memory size exhausted" indépendamment de toute erreur de
        // code. On relève la limite pour cette requête si elle est trop
        // basse, sans jamais la réduire si elle est déjà plus haute.
        $this->ensureAdequateMemoryLimit();

        // ═══════════════════════════════════════════════════════════════
        // ÉTAPE 1: CHARGER TOUTES LES DONNÉES DE BASE
        // ═══════════════════════════════════════════════════════════════

        $transferService = app(TransferWorkflowService::class);

        // Utilisateurs avec relations
        $allUsers = User::with([
            'family',
            'family.classe',
            'family.responsable',
            'family.ville',
            'classe',
            'ville',
            'fonction',
            'fonctions',
            'sacrements',
        ])->get();
        $allUsers = $transferService->hydrateUsersTransferState($allUsers)->values();
        $totalUsersCount = $allUsers->count();

        $completedTransfers = ClassTransferRequest::with('sourceClass:id,nom')
            ->whereIn('statut', ['TERMINEE', 'completed'])
            ->where(function ($query) use ($allUsers) {
                $query->whereIn('membre_id', $allUsers->pluck('id')->all());

                $familyIds = $allUsers->pluck('family_id')->filter()->unique()->values()->all();
                if (!empty($familyIds)) {
                    $query->orWhereIn('famille_id', $familyIds);
                }
            })
            ->orderByDesc('date_validation_accueil')
            ->orderByDesc('updated_at')
            ->get();

        $completedTransfersByUserId = $completedTransfers
            ->filter(fn (ClassTransferRequest $transfer) => !empty($transfer->membre_id))
            ->unique('membre_id')
            ->keyBy('membre_id');

        $completedTransfersByFamilyId = $completedTransfers
            ->filter(fn (ClassTransferRequest $transfer) => !empty($transfer->famille_id))
            ->unique('famille_id')
            ->keyBy('famille_id');

        // Classes
        $classes = Classe::with(['responsables'])->withCount(['membres', 'families'])->orderBy('nom')->get();

        // Fonctions
        $fonctions = Fonction::all();

        // Inscriptions
        $allInscriptions = Inscription::with(['admin'])->get();

        // ═══════════════════════════════════════════════════════════════
        // ÉTAPE 2: FORMATER LES INSCRIPTIONS
        // ═══════════════════════════════════════════════════════════════

        $inscriptionsFormatted = $allInscriptions->map(function ($item) use ($classes) {
            // A. Déterminer le NOM à afficher
            if ($item->type === 'family') {
                $nomAffiche = $item->data['famille']['nom'] ?? "Famille inconnue";
                $nbMembres = count($item->data['membres'] ?? []) + 1; // +1 pour le responsable
            } else {
                // Individuel
                $nomAffiche = ($item->prenom ?? '') . ' ' . ($item->nom ?? '');
                $nbMembres = 1;
            }

            // B. Déterminer le RESPONSABLE
            $responsable = "N/A";
            if ($item->responsable_nom && $item->responsable_prenom) {
                $responsable = $item->responsable_nom . ' ' . $item->responsable_prenom;
            }

            // C. Déterminer la CLASSE
            $nomClasse = "Non assignée";
            $classeId = $item->data['famille']['classe_id'] ?? null;
            if ($classeId) {
                $nomClasse = $classes->find($classeId)?->nom ?? "Non assignée";
            }

            // D. Calculer le STATUT ADMIN (Logique Métier -> Affichage UI)
            $uiStatus = "En attente";
            if ($item->status === 'rejete') {
                $uiStatus = "Rejeté";
            } elseif ($item->admin_id) {
                $uiStatus = "Approuvé";
            }

            return [
                'id' => $item->id,
                'classe' => $nomClasse,
                'famille' => $nomAffiche,
                'responsable' => $responsable,
                'membres' => $nbMembres,
                'date_de_creation' => $item->created_at->format('d/m/Y'),
                'statut' => $uiStatus,
                'type' => $item->type,
            ];
        });

        // ═══════════════════════════════════════════════════════════════
        // ÉTAPE 2: FORMATER LES CLASSES AVEC STATISTIQUES
        // ═══════════════════════════════════════════════════════════════

        // Regroupement en une seule passe : filtrer tous les comptes pour
        // chaque classe coûtait classes × comptes itérations.
        $usersByClasseId = $allUsers->groupBy('classe_id');

        // Conducteurs + bureau_conducteur actifs, regroupés par classe (lien : users.classe_id).
        // users.status est un enum ['active', 'inactive'] : 'actif' est le libellé de la
        // colonne membre `statut`, pas de `status` (l'ancien filtre renvoyait toujours 0).
        $conducteursByClasseId = $allUsers
            ->whereIn('role', ['conducteur', 'bureau_conducteur'])
            ->filter(fn ($u) => ($u->status ?? 'active') === 'active')
            ->groupBy('classe_id');

        $conducteursCountByClasseId = $conducteursByClasseId->map(fn ($users) => $users->count());

        $classesFormatted = $classes->map(function ($c) use ($usersByClasseId, $conducteursCountByClasseId, $conducteursByClasseId) {
            // Compter les utilisateurs de cette classe
            $usersInClasse = $usersByClasseId->get($c->id, collect());

            // Même source que conducteurs_count : la liste du modal et le compteur restent cohérents
            $conducteursInClasse = $conducteursByClasseId->get($c->id, collect())->map(function ($u) {
                return [
                    'id' => $u->id,
                    'nom' => $u->nom,
                    'prenom' => $u->prenom,
                    'email' => $u->email,
                    'telephone' => $u->telephone,
                ];
            })->values();

            return [
                'id' => $c->id,
                'nom' => $c->nom,
                'description' => $c->description ?? '',
                'commune' => $c->commune,
                'conducteur' => $c->conducteur,
                'contact' => $c->contact,
                'familles' => $c->familles,
                'status' => $c->status ?? 'active',
                'logo_url' => PhotoHelper::getImageUrl($c->logo_path),
                'cachet_url' => PhotoHelper::getImageUrl($c->cachet_path),
                'theme_texte' => $c->theme_texte,
                'has_tribus' => (bool) $c->has_tribus,
                'carte_virtuelle_active' => (bool) $c->carte_virtuelle_active,
                'created_at' => $c->created_at ? $c->created_at->toISOString() : null,
                'updated_at' => $c->updated_at ? $c->updated_at->toISOString() : null,
                'membres_count' => $c->membres_count ?? 0,
                'families_count' => $c->families_count ?? 0,
                'conducteurs_count' => $conducteursCountByClasseId->get($c->id, 0),
                'conducteurs' => $conducteursInClasse,
                'responsables' => $c->responsables->map(function ($r) {
                    return [
                        'id' => $r->id,
                        'nom' => $r->nom,
                        'prenom' => $r->prenom,
                        'email' => $r->email,
                        'telephone' => $r->telephone,
                    ];
                })->values(),
            ];
        });

        // ═══════════════════════════════════════════════════════════════
        // ÉTAPE 4: FORMATER LES FONCTIONS AVEC STATISTIQUES
        // ═══════════════════════════════════════════════════════════════

        // Compter les utilisateurs par fonction (pivot ou fonction_id) en une
        // seule passe sur les comptes, chaque compte n'étant compté qu'une
        // fois par fonction.
        $membresCountByFonctionId = [];
        foreach ($allUsers as $u) {
            $fonctionIds = $u->fonctions->pluck('id')
                ->push($u->fonction_id)
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique();

            foreach ($fonctionIds as $fonctionId) {
                $membresCountByFonctionId[$fonctionId] = ($membresCountByFonctionId[$fonctionId] ?? 0) + 1;
            }
        }

        $fonctionsFormatted = $fonctions->map(function ($f) use ($membresCountByFonctionId) {
            return [
                'id' => $f->id,
                'nom' => $f->nom,
                'description' => $f->description,
                'niveau' => $f->niveau,
                'membres_count' => $membresCountByFonctionId[(int) $f->id] ?? 0,
            ];
        });

        // ═══════════════════════════════════════════════════════════════
        // ÉTAPE 5: FORMATER LES UTILISATEURS
        // ═══════════════════════════════════════════════════════════════

        $consentementActif = \App\Support\DataConsent::isEnabled();

        $membersFormatted = $allUsers->map(function ($m) use ($completedTransfersByUserId, $completedTransfersByFamilyId, $consentementActif) {
            // Charger les sacrements s'ils existent
            $sacrements = $m->sacrements;
            $originFamilyCode = $m->getRelation('computedOriginFamilyTransferRequest')?->family?->code_famille;
            $familyCodeHistory = collect([
                $originFamilyCode,
                $m->family?->code_famille,
            ])->filter()->unique()->values()->all();
            $latestMemberTransfer = $completedTransfersByUserId->get($m->id);
            $latestFamilyTransfer = $m->family_id
                ? $completedTransfersByFamilyId->get($m->family_id)
                : null;
            $ancienneClasse = $latestMemberTransfer?->sourceClass?->nom
                ?? $latestFamilyTransfer?->sourceClass?->nom
                ?? $m->getRelation('computedOriginFamilyTransferRequest')?->sourceClass?->nom;

            if ($ancienneClasse === $m->classe?->nom) {
                $ancienneClasse = null;
            }

            // Déterminer le statut marital
            $statut_marital = 'Célibataire';
            if ($sacrements) {
                if ($sacrements->est_marie) $statut_marital = 'Marié(e)';
                else if ($sacrements->est_divorce) $statut_marital = 'Divorcé(e)';
                else if ($sacrements->est_veuf) $statut_marital = 'Veuf(ve)';
                else if ($sacrements->dot_effectue) $statut_marital = 'Dote';
            }

            // Consentement RGPD : s'applique aussi à l'administrateur sur cette
            // page — aucun rôle n'est exempté du flou tant que la famille n'a
            // pas validé.
            $consentementNonValide = $consentementActif && !$m->aValideConsentement();
            $consentementRequis = $consentementNonValide;
            $photoUrl = $m->profile_photo_url ?: PhotoHelper::getPhotoUrl($m->photo_path, $m->prenom, $m->nom);

            return [
                'id' => $m->id,
                'nom' => $m->nom,
                'prenom' => $m->prenom,
                'telephone' => $m->telephone,
                'telephone2' => $m->telephone2,
                'date_naissance' => $m->date_naissance ? $m->date_naissance->format('Y-m-d') : null,
                'email' => $m->email,
                'genre' => $m->genre,
                'identifiant' => $m->identifier,
                'classe_id' => $m->classe_id,
                'fonction_id' => $m->fonction_id,
                'photo' => $photoUrl,
                'profil_photo' => $photoUrl,
                'profile_photo_url' => $photoUrl,
                'consentement_requis' => $consentementRequis,
                'consentement_statut' => !$consentementActif
                    ? null
                    : ($consentementNonValide ? 'en_attente' : 'valide'),
                'consentement_statut_label' => !$consentementActif
                    ? null
                    : ($consentementNonValide ? 'Consentement en attente' : 'Consentement validé'),
                'role' => $m->role ?? 'utilisateur',
                'is_secretariat' => (bool) $m->is_secretariat,
                'is_president_conducteurs' => (bool) $m->is_president_conducteurs,
                'statut' => $m->statut ?? ($m->status ?? null),
                'is_active' => (($m->statut ?? null) === 'actif' || ($m->status ?? null) === 'active') ? 1 : 0,
                'created_at' => $m->created_at ? $m->created_at->format('d/m/Y') : null,
                'updated_at' => ($m->updated_at ?? $m->created_at) ? ($m->updated_at ?? $m->created_at)->format('d/m/Y H:i') : null,
                'fonction' => $m->fonction?->nom,
                'fonctions' => $m->relationLoaded('fonctions')
                    ? $m->fonctions->pluck('nom')->filter()->values()->all()
                    : [],
                'classe' => $m->classe?->nom,
                'ancienne_classe' => $ancienneClasse,
                'ville_id' => $m->ville_id,
                'famille_ville_id' => $m->family?->ville_id,
                'ville' => $m->ville?->nom
                    ?? $m->family?->ville?->nom
                    ?? ($m->family?->ville_id ? ('Ville ID: ' . $m->family->ville_id) : null),
                'famille' => $m->family?->nom,
                'code_famille' => $m->family?->code_famille,
                'ancienne_famille_code' => $originFamilyCode,
                'nouvelle_famille_code' => count($familyCodeHistory) > 1 ? $m->family?->code_famille : null,
                'code_famille_historique' => $familyCodeHistory,

                	// Champs de transfert (hydrate par TransferWorkflowService)
                	'transfer_status' => $m->transfer_status ?? null,
                	'transfer_label' => $m->transfer_label ?? null,
                	'transfer_history_label' => count($familyCodeHistory) > 1 ? 'Nouveau membre' : null,
                	'transfer_locked' => (bool) ($m->transfer_locked ?? false),
                'code_membre' => $m->code_membre,
                'is_deceased' => (bool) $m->is_deceased,
                'deceased_at' => $m->deceased_at?->format('Y-m-d'),

                // === CHAMPS SUPPLÉMENTAIRES POUR LA MODIFICATION ===
                'profession'        => $m->profession,
                'employment_status' => $m->employment_status,
                'relation' => $m->relation,
                'famille_nom' => $m->family?->nom,
                'statut_marital' => $statut_marital,
                'date_mariage' => $sacrements?->mariage_civil_date ? $sacrements->mariage_civil_date->format('Y-m-d') : null,
                'lieu_mariage' => $sacrements?->mariage_civil_lieu,

                // === SACREMENTS RELIGIEUX ===
                'baptise' => (bool) $sacrements?->baptise,
                'date_bapteme' => $sacrements?->bapteme_date ? $sacrements->bapteme_date->format('Y-m-d') : null,
                'lieu_bapteme' => $sacrements?->bapteme_lieu,

                'premiere_communion' => (bool) $sacrements?->premiere_communion,
                'date_premiere_communion' => $sacrements?->premiere_communion_date ? $sacrements->premiere_communion_date->format('Y-m-d') : null,
                'lieu_premiere_communion' => $sacrements?->premiere_communion_lieu,

                'marie_religieusement' => (bool) $sacrements?->marie_religieusement,
                'date_mariage_religieux' => $sacrements?->mariage_religieux_date ? $sacrements->mariage_religieux_date->format('Y-m-d') : null,
                'lieu_mariage_religieux' => $sacrements?->mariage_religieux_lieu,

                'dot_effectue' => (bool) $sacrements?->dot_effectue,
                'adresse'              => $m->family?->adresse,
                'quartier'             => $m->family?->quartier,
                'lieu_naissance'       => $m->lieu_naissance,
                'numero_cni'           => $m->numero_cni,
                'hors_communaute'      => (bool) $m->hors_communaute,
                'retrait'              => (bool) $m->retrait,
                'date_retrait'         => $m->date_retrait?->format('Y-m-d'),
                'commentaire_retrait'  => $m->commentaire_retrait,
            ];
        });

        // ═══════════════════════════════════════════════════════════════
        // ÉTAPE 6: GROUPER LES UTILISATEURS (USAGE INTERNE)
        // ═══════════════════════════════════════════════════════════════

        // Ces regroupements servent seulement à calculer les familles
        // ci-dessous. Ils ne sont plus envoyés à la page : chacun recopiait
        // la liste complète des membres (~3 Mo), si bien que la page recevait
        // ~17 Mo de JSON. Administration.jsx les recalcule à partir de
        // `membres`, envoyé une seule fois.
        $membersByFamily = [];
        $membersByFamilyCode = [];

        foreach ($membersFormatted as $memberData) {
            if ($memberData['famille']) {
                $familyName = $memberData['famille'];
                if (!isset($membersByFamily[$familyName])) {
                    $membersByFamily[$familyName] = [];
                }
                $membersByFamily[$familyName][] = $memberData;
            }

            if ($memberData['code_famille']) {
                $familyCode = $memberData['code_famille'];
                if (!isset($membersByFamilyCode[$familyCode])) {
                    $membersByFamilyCode[$familyCode] = [];
                }
                $membersByFamilyCode[$familyCode][] = $memberData;
            }
        }

        // ═══════════════════════════════════════════════════════════════
        // ÉTAPE 8: CRÉER LES LISTES DE SÉLECTION
        // ═══════════════════════════════════════════════════════════════

        $availableClasses = $classes->map(function ($c) {
            return [
                'id' => $c->id,
                'value' => $c->id,
                'label' => $c->nom,
                'nom' => $c->nom,
            ];
        })->prepend([
            'id' => null,
            'value' => null,
            'label' => 'Toutes les classes',
            'nom' => 'Toutes les classes',
        ]);

        $availableFonctions = $fonctions->map(function ($f) {
            return [
                'id' => $f->id,
                'value' => $f->id,
                'label' => $f->nom,
                'nom' => $f->nom,
            ];
        })->prepend([
            'id' => null,
            'value' => null,
            'label' => 'Toutes les fonctions',
            'nom' => 'Toutes les fonctions',
        ]);

        $availableVilles = Ville::orderBy('nom')
            ->get(['id', 'nom'])
            ->map(function ($v) {
                return [
                    'id' => $v->id,
                    'value' => $v->id,
                    'label' => $v->nom,
                    'nom' => $v->nom,
                ];
            })->prepend([
                'id' => null,
                'value' => null,
                'label' => 'Toutes les villes',
                'nom' => 'Toutes les villes',
            ]);

        // ═══════════════════════════════════════════════════════════════
        // ÉTAPE 9: CRÉER LES FAMILLES FORMATÉES
        // ═══════════════════════════════════════════════════════════════

        $famillesFormatted = Family::with(['ville', 'classe'])->get()->map(function ($f) use ($membersByFamily, $membersByFamilyCode) {
            // Le responsable et son code membre sont déduits des membres de la
            // famille (mêmes données que celles utilisées par l'onglet
            // Utilisateurs), pas de la colonne responsable_id de la famille,
            // qui n'est pas toujours renseignée.
            $famille_membres = $membersByFamilyCode[$f->code_famille] ?? [];
            $famNomNormalise = mb_strtoupper(trim($f->nom));

            $responsableMembre = collect($famille_membres)->first(fn ($m) => $m['role'] === 'responsable_famille')
                ?? collect($famille_membres)->first(function ($m) use ($famNomNormalise) {
                    $full1 = mb_strtoupper(trim($m['prenom'] . ' ' . $m['nom']));
                    $full2 = mb_strtoupper(trim($m['nom'] . ' ' . $m['prenom']));
                    return $full1 === $famNomNormalise || $full2 === $famNomNormalise;
                })
                ?? collect($famille_membres)->first();

            $responsableNom = $responsableMembre
                ? trim(($responsableMembre['prenom'] ?? "") . " " . ($responsableMembre['nom'] ?? ""))
                : null;
            $responsableCode = $responsableMembre['code_membre'] ?? null;

            return [
                'id' => $f->id,
                'nom' => $f->nom,
                'code_famille' => $f->code_famille,
                'responsable' => $responsableNom,
                'responsable_code' => $responsableCode,
                'classe_id' => $f->classe_id,
                'classe_nom' => $f->classe?->nom,
                'contact' => $f->contact,
                'telephone' => $f->telephone,
                'telephone2' => $f->telephone2,
                'email' => $f->email,
                'adresse' => $f->adresse,
                'quartier' => $f->quartier,
                'ville' => $f->ville?->nom ?? $f->adresse,
                'status' => $f->status ?? ($f->deleted_at ? 'supprimée' : 'active'),
                'created_at' => $f->created_at?->format('d/m/Y'),
                'updated_at' => $f->updated_at?->format('d/m/Y'),
                'membres_count' => count($membersByFamily[$f->nom] ?? []),
            ];
        });

        // ═══════════════════════════════════════════════════════════════
        // ÉTAPE 10: ASSEMBLER ET RETOURNER LES DONNÉES
        // ═══════════════════════════════════════════════════════════════

        $dataByType = [
            // Inscriptions groupées par statut
            'inscrites' => $inscriptionsFormatted->where('statut', 'En attente')->values(),
            'approuvees' => $inscriptionsFormatted->where('statut', 'Approuvé')->values(),
            'rejetees' => $inscriptionsFormatted->where('statut', 'Rejeté')->values(),
            'attente' => [],

            // Classes et fonctions avec statistiques
            'classes' => $classesFormatted,
            'fonctions' => $fonctionsFormatted,

            // Familles (les membres sont dans la prop `membres`)
            'familles' => $famillesFormatted,

            // Totaux
            'total_members' => $totalUsersCount,
        ];

        return Inertia::render('Admin/Administration', [
            'dataByType' => $dataByType,
            'membres' => $membersFormatted,
            'availableClasses' => $availableClasses,
            'availableFonctions' => $availableFonctions,
            'availableVilles' => $availableVilles,
            'total_users_count' => $totalUsersCount,  // ✅ Total global des personnes
            'carteVirtuelleTheme' => \App\Models\SiteSetting::get(
                \App\Http\Controllers\Admin\SiteSettingController::CARTE_THEME_KEY,
                \App\Http\Controllers\Admin\SiteSettingController::CARTE_THEME_DEFAULT,
            ),
            'pasteurPrincipalNom' => \App\Models\SiteSetting::get(
                \App\Http\Controllers\Admin\SiteSettingController::PASTEUR_PRINCIPAL_KEY,
                \App\Http\Controllers\Admin\SiteSettingController::PASTEUR_PRINCIPAL_DEFAULT,
            ),
            'consentementActif' => $consentementActif,
            'consentementTexte' => \App\Support\DataConsent::texte(),
            'campagnesSacrements' => $this->campagnesSacrementsPayload(),
            'campagneSacrementStatus' => app(\App\Services\CampagneSacrementService::class)->publicStatus(),
        ]);
    }

    private function campagnesSacrementsPayload(): array
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('campagnes_sacrements')) {
            return [];
        }

        return \App\Models\CampagneSacrement::query()
            ->orderByDesc('id')
            ->get()
            ->map(fn (\App\Models\CampagneSacrement $c) => $c->toPublicArray())
            ->all();
    }

    /**
     * Relève memory_limit à 512M pour la requête courante si la limite active
     * est plus basse (ne redescend jamais une limite déjà supérieure, et ne
     * touche pas à une limite illimitée `-1`). Évite les 500 "Allowed memory
     * size exhausted" sur cette page volumineuse selon l'environnement PHP.
     */
    private function ensureAdequateMemoryLimit(int $minimumBytes = 512 * 1024 * 1024): void
    {
        $limit = ini_get('memory_limit');

        if ($limit === false || $limit === '-1') {
            return;
        }

        $currentBytes = function_exists('ini_parse_quantity')
            ? ini_parse_quantity($limit)
            : (int) $limit;

        if ($currentBytes > 0 && $currentBytes < $minimumBytes) {
            ini_set('memory_limit', (string) $minimumBytes);
        }
    }

    /**
     * Récupérer les détails d'une inscription spécifique
     */
    public function getInscriptionDetails($id)
    {
        $inscription = Inscription::with(['admin'])->findOrFail($id);

        // Formatage similaire à la méthode index
        if ($inscription->type === 'family') {
            $nomAffiche = $inscription->data['famille']['nom'] ?? "Famille inconnue";
            $nbMembres = count($inscription->data['membres'] ?? []) + 1;
        } else {
            $nomAffiche = ($inscription->prenom ?? '') . ' ' . ($inscription->nom ?? '');
            $nbMembres = 1;
        }

        $responsable = "N/A";
        if ($inscription->responsable_nom && $inscription->responsable_prenom) {
            $responsable = $inscription->responsable_nom . ' ' . $inscription->responsable_prenom;
        }

        // Récupérer la classe depuis le JSON
        $nomClasse = "Non assignée";
        $classeId = $inscription->data['famille']['classe_id'] ?? null;
        if ($classeId) {
            try {
                $classeModel = \App\Models\Classe::find($classeId);
                $nomClasse = $classeModel?->nom ?? "Non assignée";
            } catch (\Exception $e) {
                $nomClasse = "Non assignée";
            }
        }

        $uiStatus = "En attente";
        if ($inscription->status === 'rejete') {
            $uiStatus = "Rejeté";
        } elseif ($inscription->admin_id) {
            $uiStatus = "Approuvé";
        }

        // Informations supplémentaires pour le modal
        $membresDetails = [];
        if ($inscription->type === 'family' && isset($inscription->data['membres'])) {
            $membresDetails = array_map(function ($membre) {
                return [
                    'nom' => $membre['nom'] ?? null,
                    'prenom' => $membre['prenom'] ?? null,
                    'telephone' => $membre['telephone'] ?? null,
                    'email' => $membre['email'] ?? null,
                    'genre' => $membre['genre'] ?? null,
                    'date_naissance' => $membre['date_naissance'] ?? null,
                    'relation' => $membre['lien_parente'] ?? null,
                ];
            }, $inscription->data['membres']);
        }

        return response()->json([
            'id' => $inscription->id,
            'classe' => $nomClasse,
            'famille' => $nomAffiche,
            'responsable' => $responsable,
            'membres' => $nbMembres,
            'date_de_creation' => $inscription->created_at->format('d/m/Y'),
            'statut' => $uiStatus,
            'type' => $inscription->type,
            'type_affichage' => $inscription->type === 'family' ? 'Famille' : 'Individuel',
            'membres_details' => $membresDetails,
            'email' => $inscription->responsable_email ?? null,
            'telephone' => $inscription->responsable_tel ?? null,
            'adresse' => $inscription->data['famille']['adresse'] ?? null,
            'created_at' => $inscription->created_at->format('d/m/Y H:i'),
            'updated_at' => $inscription->updated_at->format('d/m/Y H:i'),
        ]);
    }

    public function storeMembre(StoreMembreRequest $request)
    {
        $validated = $request->validated();

        $userData = [
            'identifier' => $validated['identifier'] ?? \App\Traits\GeneratesIdentifier::generateIdentifier(
                $validated['nom'],
                $validated['prenom'],
                $validated['date_naissance'] ?? null
            ),
            'nom' => $validated['nom'],
            'prenom' => $validated['prenom'],
            'genre' => $validated['genre'] ?? null,
            'telephone' => $validated['telephone'] ?? null,
            'email' => $validated['email'] ?? null,
            'date_naissance' => $validated['date_naissance'] ?? null,
            'role' => $validated['role'] ?? 'membre_famille',
            'profession' => $validated['profession'] ?? null,
            'relation' => $validated['relation'] ?? null,
            'fonction_id' => $validated['fonction_id'] ?? null,
            'classe_id' => $validated['classe_id'] ?? null,
            'family_id' => $validated['family_id'] ?? null,
            'statut' => 'actif',
            'password' => Hash::make('11111'),
        ];

        if ($request->hasFile('photo')) {
            $userData['photo_path'] = $request->file('photo')->store('photos/users', 'public');
        }

        User::create($userData);

        return back()->with('success', 'Membre créé avec succès.');
    }

    public function updateMembre(UpdateMembreRequest $request, $id)
    {
        $user = User::findOrFail($id);
        $validated = $request->validated();

        // Protection: seul un admin peut modifier is_president_conducteurs
        // (ce contrôleur est déjà protégé par role:admin, mais on vérifie quand même)
        $isPresidentChanged = array_key_exists('is_president_conducteurs', $validated);
        $newPresidentValue = $isPresidentChanged ? (bool) $validated['is_president_conducteurs'] : null;

        DB::transaction(function () use ($user, $validated, $request, $isPresidentChanged, $newPresidentValue) {
            // Gestion du changement de Bureau des conducteurs
            // Note: is_president_conducteurs doit TOUJOURS être false pour role=bureau_conducteur
            // Le frontend ne doit plus afficher is_president_conducteurs pour ce rôle
            // IMPORTANT: L'admin peut nommer plusieurs bureau_conducteur simultanément SANS révoquer les existants
            if ($isPresidentChanged && $newPresidentValue !== (bool) $user->is_president_conducteurs) {
                if ($newPresidentValue === true) {
                    // Nomination : vérifier que c'est un conducteur
                    if ($user->role !== 'conducteur') {
                        throw new \Illuminate\Validation\ValidationException(
                            \Illuminate\Validation\ValidationException::withMessages([
                                'is_president_conducteurs' => 'Seul un conducteur peut être désigné au Bureau des conducteurs.',
                            ])
                        );
                    }

                    // PAS de destitution automatique : l'admin peut nommer plusieurs bureau_conducteur
                    // Nomination du nouveau membre du Bureau
                    $user->role = 'bureau_conducteur';
                    $user->is_president_conducteurs = false; // TOUJOURS false pour bureau_conducteur
                } else {
                    // Révocation : repasser conducteur
                    $user->role = 'conducteur';
                    $user->is_president_conducteurs = false;
                }
            }

            $user->nom = $validated['nom'] ?? $user->nom;
            $user->prenom = $validated['prenom'] ?? $user->prenom;
            $user->genre = $validated['genre'] ?? $user->genre;
            $user->telephone = $validated['telephone'] ?? $user->telephone;
            $user->email = $validated['email'] ?? $user->email;
            $user->date_naissance = $validated['date_naissance'] ?? $user->date_naissance;
            $user->role = $validated['role'] ?? $user->role;
            $user->profession = $validated['profession'] ?? $user->profession;
            $user->relation = $validated['relation'] ?? $user->relation;
            $user->fonction_id = $validated['fonction_id'] ?? $user->fonction_id;
            $user->classe_id = $validated['classe_id'] ?? $user->classe_id;
            $user->family_id = $validated['family_id'] ?? $user->family_id;

            if ($request->hasFile('photo')) {
                if ($user->photo_path) {
                    Storage::disk('public')->delete($user->photo_path);
                }
                $user->photo_path = $request->file('photo')->store('photos/users', 'public');
            }

            $user->save();
        });

        return back()->with('success', 'Membre modifié avec succès.');
    }

    public function destroyMembre($id)
    {
        $user = User::findOrFail($id);
        $user->delete();

        return back()->with('success', 'Membre supprimé avec succès.');
    }

    public function assignPresidentConducteurs($id)
    {
        $user = User::findOrFail($id);

        if ($user->role !== 'conducteur') {
            return back()->with('error', 'Seul un conducteur peut être désigné au Bureau des conducteurs.');
        }

        // Transaction : nomination SANS destitution automatique
        // L'admin peut nommer plusieurs bureau_conducteur simultanément
        DB::transaction(function () use ($user) {
            // Nomination du nouveau membre du Bureau (SANS révoquer les existants)
            $user->role = 'bureau_conducteur';
            $user->is_president_conducteurs = false; // TOUJOURS false pour bureau_conducteur
            $user->save();
        });

        return back()->with('success', 'Membre du Bureau des conducteurs désigné avec succès.');
    }

    public function unassignPresidentConducteurs($id)
    {
        $user = User::findOrFail($id);

        if ($user->role === 'bureau_conducteur') {
            DB::transaction(function () use ($user) {
                $user->role = 'conducteur';
                $user->is_president_conducteurs = false;
                $user->save();
            });
        }

        return back()->with('success', 'Membre du Bureau des conducteurs retiré avec succès.');
    }

    /**
     * Désigne un membre comme secrétariat : reçoit une notification à chaque
     * validation pastorale d'une demande de prière, et peut l'archiver ou
     * l'imprimer. Il s'agit d'une désignation en plus du rôle habituel
     * (comme "Responsable FIMECO" ou "Président des conducteurs") : le membre
     * garde l'accès à tous ses modules habituels, et accède en plus au module
     * Secrétariat.
     */
    public function assignSecretariat($id)
    {
        $user = User::findOrFail($id);

        if (!in_array($user->role, ['membre_famille', 'responsable_famille'], true)) {
            return back()->with('error', 'Seul un membre ou responsable de famille peut être désigné secrétariat.');
        }

        // Un seul secrétariat à la fois : retirer l'ancien avant d'assigner le nouveau.
        User::where('is_secretariat', true)
            ->where('id', '!=', $user->id)
            ->update(['is_secretariat' => false]);

        $user->update(['is_secretariat' => true]);

        return back()->with('success', 'Secrétariat désigné avec succès.');
    }

    public function unassignSecretariat($id)
    {
        $user = User::findOrFail($id);

        if ($user->is_secretariat) {
            $user->update(['is_secretariat' => false]);
        }

        return back()->with('success', 'Secrétariat retiré avec succès.');
    }
}
