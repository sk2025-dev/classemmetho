<?php

namespace App\Models;

use App\Traits\TrackModifications;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

class ActeLiturgique extends Model
{
    use HasFactory, SoftDeletes, TrackModifications;

    protected $table = 'actes_liturgiques';

    protected $fillable = [
        'campagne_id',
        'liste_sacrement_id',
        'suivi_sacrement',
        'reference',
        'type_acte',
        'statut',
        'vu_par_demandeur',
        'membre_id',
        'classe_id',
        'conducteur_id',
        'bureau_conducteur_id',
        'pasteur_id',
        'date_souhaitee',
        'details',
        'note_conducteur',
        'note_pastorale',
        'note_admin',
        'created_by',
        // Nouveaux champs pour les annonces
        'date_publication',
        'date_expiration',
        'est_principale',
        'family_id',
        'publiee_par',
        'est_annonce',
        'target_role',
    ];

    protected $casts = [
        'date_souhaitee' => 'date',
        'date_publication' => 'datetime',
        'date_expiration' => 'datetime',
        'details' => 'array',
        'suivi_sacrement' => 'array',
        'est_principale' => 'boolean',
        'est_annonce' => 'boolean',
        'vu_par_demandeur' => 'boolean',
    ];

    // Constantes pour les types d'actes
    public const TYPE_BAPTEME = 'bapteme';
    public const TYPE_PREMIERE_COMMUNION = 'premiere_communion';
    public const TYPE_BAPTEME_PREMIERE_COMMUNION = 'bapteme_premiere_communion';
    public const TYPE_MARIAGE = 'mariage';
    public const TYPE_NAISSANCE = 'naissance';
    public const TYPE_DECES = 'deces';
    public const TYPE_ANNOUNCE = 'annonce';
    public const TYPE_ANNOUNCE_LITURGIQUE = 'annonce_liturgique';
    public const TYPE_PRIERE = 'priere';
    public const TYPE_GRACE = 'grace';
    public const TYPE_GENERALE = 'generale';
    public const TYPE_FELICITATIONS = 'felicitations';

    // Types d'annonces paroissiales (flash info, annonces liturgiques)
    public const ANNOUNCE_PAROISSIALE_TYPES = [
        self::TYPE_ANNOUNCE,
        self::TYPE_ANNOUNCE_LITURGIQUE,
    ];

    // Types de demandes de prière / actions de grâce (familiales)
    public const PRIERE_TYPES = [
        self::TYPE_PRIERE,
        self::TYPE_GRACE,
        self::TYPE_GENERALE,
        self::TYPE_FELICITATIONS,
    ];

    // Tous les types d'annonces au sens large (paroissiales + prières)
    public const ANNOUNCE_TYPES = [
        self::TYPE_ANNOUNCE,
        self::TYPE_ANNOUNCE_LITURGIQUE,
        self::TYPE_PRIERE,
        self::TYPE_GRACE,
        self::TYPE_GENERALE,
        self::TYPE_FELICITATIONS,
    ];

    // Cibles possibles pour un flash info
    public const TARGET_ALL = 'all';
    public const TARGET_CONDUCTEUR = 'conducteur';
    public const TARGET_RESPONSABLE_FAMILLE = 'responsable_famille';
    public const TARGET_PASTEUR = 'pasteur';

    public const TARGET_ROLES = [
        self::TARGET_ALL,
        self::TARGET_CONDUCTEUR,
        self::TARGET_RESPONSABLE_FAMILLE,
        self::TARGET_PASTEUR,
    ];

    // Constantes pour les statuts
    public const STATUT_Soumise = 'SOUMISE';
    public const STATUT_EN_ATTENTE_CONDUCTEUR = 'EN_ATTENTE_CONDUCTEUR';
    public const STATUT_TRANSMISE_AU_BUREAU_CONDUCTEUR = 'TRANSMISE_AU_BUREAU_CONDUCTEUR';
    public const STATUT_REFUSEE_PAR_BUREAU_CONDUCTEUR = 'REFUSEE_PAR_BUREAU_CONDUCTEUR';
    public const STATUT_TRANSMISE_AU_PASTEUR = 'TRANSMISE_AU_PASTEUR';
    public const STATUT_VALIDEE = 'VALIDEE';
    public const STATUT_REFUSEE_PAR_CONDUCTEUR = 'REFUSEE_PAR_CONDUCTEUR';
    public const STATUT_REFUSEE_PAR_PASTEUR = 'REFUSEE_PAR_PASTEUR';
    public const STATUT_REFUSEE_PAR_ADMIN = 'REFUSEE_PAR_ADMIN';
    public const STATUT_CELEBRE = 'CELEBRE';
    public const STATUT_TERMINE = 'TERMINE';
    public const STATUT_PUBLIEE = 'PUBLIEE';
    public const STATUT_ARCHIVEE = 'ARCHIVEE';
    public const STATUT_ANNULEE = 'ANNULEE';

    public const STATUTS_BLOQUANT_NOUVELLE_DEMANDE = [
        self::STATUT_Soumise,
        self::STATUT_EN_ATTENTE_CONDUCTEUR,
        self::STATUT_TRANSMISE_AU_BUREAU_CONDUCTEUR,
        self::STATUT_TRANSMISE_AU_PASTEUR,
        self::STATUT_VALIDEE,
        self::STATUT_PUBLIEE,
        self::STATUT_CELEBRE,
        self::STATUT_TERMINE,
        self::STATUT_REFUSEE_PAR_ADMIN,
    ];

    /*
     * Catégories des KPIs « En cours / Succès / Échec ».
     * Elles se calculent uniquement sur le DERNIER statut de l'acte
     * (voir dernierStatut()). Miroir JS : resources/js/Pages/Liturgie/constants/workflowLabels.js
     */
    public const CATEGORIE_EN_COURS = 'en_cours';
    public const CATEGORIE_SUCCES = 'succes';
    public const CATEGORIE_ECHEC = 'echec';

    /** Statuts / étapes transitoires : le dossier est encore en traitement. */
    public const STATUTS_EN_COURS = [
        'SOUMISE', 'EN_ATTENTE_CONDUCTEUR', 'TRANSMISE_AU_BUREAU_CONDUCTEUR', 'VALIDEE_CONDUCTEUR',
        'TRANSMISE_A_ADMIN', 'TRANSMISE_AU_PASTEUR',
        'CEREMONIE_SOUMISE_AU_CONDUCTEUR', 'CEREMONIE_TRANSMISE_AU_PASTEUR',
        // Étapes du circuit sacrements (suivi_sacrement.etape)
        'brouillon', 'soumis', 'controle', 'transmis', 'bureau', 'pasteur', 'a_corriger', 'partiel', 'reporte',
    ];

    /** Statuts / étapes finaux positifs. */
    public const STATUTS_SUCCES = [
        'VALIDEE', 'PUBLIEE', 'CELEBRE', 'TERMINE', 'ARCHIVEE', 'CEREMONIE_VALIDEE_PAR_PASTEUR',
        'admis', 'celebre', 'archive',
    ];

    /** Statuts / étapes finaux négatifs. */
    public const STATUTS_ECHEC = [
        'ANNULEE', 'REFUSEE_PAR_CONDUCTEUR', 'REFUSEE_PAR_BUREAU_CONDUCTEUR', 'REFUSEE_PAR_PASTEUR',
        'REFUSEE_PAR_ADMIN', 'CEREMONIE_REFUSEE_PAR_CONDUCTEUR', 'CEREMONIE_REFUSEE_PAR_PASTEUR',
        'refuse', 'annule',
    ];

    /**
     * Dernier statut significatif d'un acte.
     * - Sacrement : l'étape du circuit (suivi_sacrement.etape). Pour un dossier
     *   archivé, on remonte à son issue réelle (celebre, refuse, annule, reporte).
     * - Autres actes : la colonne `statut`.
     */
    public static function dernierStatut(?string $statut, $suivi = null): ?string
    {
        $suivi = is_array($suivi) ? $suivi : [];
        $etape = $suivi['etape'] ?? null;

        if ($etape === 'archive') {
            $issue = $suivi['issue'] ?? null;
            // Un dossier archivé « reporté » est clos sans célébration : c'est un échec.
            return $issue === 'reporte' ? 'annule' : ($issue ?: 'archive');
        }

        return $etape ?: $statut;
    }

    /** Catégorie KPI (en_cours | succes | echec) d'un statut, ou null si inconnu. */
    public static function categorieStatut(?string $statut, $suivi = null): ?string
    {
        $dernier = self::dernierStatut($statut, $suivi);

        return match (true) {
            $dernier === null => null,
            in_array($dernier, self::STATUTS_ECHEC, true) => self::CATEGORIE_ECHEC,
            in_array($dernier, self::STATUTS_SUCCES, true) => self::CATEGORIE_SUCCES,
            in_array($dernier, self::STATUTS_EN_COURS, true) => self::CATEGORIE_EN_COURS,
            default => null,
        };
    }

    /** Catégorie KPI de cet acte, calculée sur son dernier statut. */
    public function categorieKpi(): ?string
    {
        return self::categorieStatut($this->statut, $this->suivi_sacrement);
    }

    /**
     * Compte une collection d'actes par catégorie KPI.
     *
     * @param  iterable<self>  $actes
     * @return array{en_cours:int, succes:int, echec:int, total:int}
     */
    public static function compterParCategorie(iterable $actes): array
    {
        $compteurs = [self::CATEGORIE_EN_COURS => 0, self::CATEGORIE_SUCCES => 0, self::CATEGORIE_ECHEC => 0, 'total' => 0];

        foreach ($actes as $acte) {
            $compteurs['total']++;
            $categorie = $acte->categorieKpi();
            if ($categorie !== null) {
                $compteurs[$categorie]++;
            }
        }

        return $compteurs;
    }

    // Méthodes pour vérifier le type
    public function isAnnonce(): bool
    {
        return $this->est_annonce || in_array($this->type_acte, self::ANNOUNCE_TYPES, true);
    }

    /**
     * Vrai si c'est une annonce paroissiale (flash info, annonce liturgique)
     * N'inclut PAS les demandes de prière/grâce familiales.
     */
    public function isAnnonceParoissiale(): bool
    {
        // Les demandes de prière portent aussi est_annonce=true (elles sont
        // créées via les modules « annonces ») : le type fait foi, une prière
        // n'est jamais une annonce paroissiale.
        if (in_array($this->type_acte, self::PRIERE_TYPES, true)) {
            return false;
        }

        return $this->est_annonce || in_array($this->type_acte, self::ANNOUNCE_PAROISSIALE_TYPES, true);
    }

    /**
     * Vrai si c'est une demande de prière / action de grâce / félicitations (familiale)
     * N'inclut PAS les annonces paroissiales.
     */
    public function isPriere(): bool
    {
        return in_array($this->type_acte, self::PRIERE_TYPES, true);
    }

    /**
     * Vrai si c'est une flash info paroissiale (est_annonce=true + family_id=null)
     */
    public function isFlashInfo(): bool
    {
        return $this->isAnnonceParoissiale() && $this->family_id === null;
    }

    public function isAnnonceGenerale(): bool
    {
        return $this->type_acte === self::TYPE_ANNOUNCE;
    }

    public function isAnnonceLiturgique(): bool
    {
        return $this->type_acte === self::TYPE_ANNOUNCE_LITURGIQUE;
    }

    // Relations
    public function membre(): BelongsTo
    {
        return $this->belongsTo(User::class, 'membre_id');
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class, 'classe_id');
    }

    public function conducteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conducteur_id');
    }

    public function bureauConducteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'bureau_conducteur_id')->withTrashed();
    }

    public function pasteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pasteur_id');
    }

    public function createur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class, 'family_id');
    }

    public function publieePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'publiee_par');
    }

    public function historiques()
    {
        return $this->hasMany(ActeLiturgiqueHistorique::class, 'acte_id')->latest();
    }

    public function piecesJointes()
    {
        return $this->hasMany(ActeLiturgiquePieceJointe::class, 'acte_id')->latest();
    }

    // Scopes
    public function scopeAnnonces($query)
    {
        $table = $this->getTable();
        return $query->where(function ($q) use ($table) {
            $q->whereIn('type_acte', self::ANNOUNCE_TYPES);
            if (Schema::hasColumn($table, 'est_annonce')) {
                $q->orWhere('est_annonce', true);
            }
        });
    }

    /**
     * Scope : Annonces paroissiales uniquement (flash info, annonces liturgiques)
     * Exclut les demandes de prière/grâce familiales.
     */
    public function scopeAnnoncesParoissiales($query)
    {
        $table = $this->getTable();
        return $query->where(function ($q) use ($table) {
            $q->whereIn('type_acte', self::ANNOUNCE_PAROISSIALE_TYPES);
            if (Schema::hasColumn($table, 'est_annonce')) {
                // Les demandes de prière portent aussi est_annonce=true (créées
                // via les modules « annonces ») : elles sont exclues ici pour
                // ne pas doublonner avec le scope prieresFamiliales().
                $q->orWhere(function ($q2) {
                    $q2->where('est_annonce', true)
                        ->whereNotIn('type_acte', self::PRIERE_TYPES);
                });
            }
        });
    }

    /**
     * Scope : Demandes de prière / actions de grâce / félicitations (familiales)
     * Exclut les annonces paroissiales.
     */
    public function scopePrieresFamiliales($query)
    {
        return $query->whereIn('type_acte', self::PRIERE_TYPES);
    }

    public function scopePubliees($query)
    {
        return $query->where('statut', self::STATUT_PUBLIEE);
    }

    public function scopeEnAttente($query)
    {
        return $query->where('statut', self::STATUT_Soumise);
    }

    public function scopePrincipale($query)
    {
        return $query->where('est_principale', true);
    }

    // Méthodes de permission
    public function peutEtreModifiePar(User $user): bool
    {
        if ($this->statut !== self::STATUT_Soumise) {
            return false;
        }

        return $this->created_by === $user->id
            || ($this->family_id && $this->family_id === $user->family_id);
    }

    /* ─────────────── Programme d'obsèques (annonce décès) ─────────────── */

    public const PROGRAMME_STATUT_OUVERT = 'OUVERT';
    public const PROGRAMME_STATUT_CLOS = 'CLOS';

    /** @return array<int, array<string, mixed>> */
    public function programmeEvenements(): array
    {
        return (array) ($this->details['programme_evenements'] ?? []);
    }

    public function programmeStatut(): string
    {
        return strtoupper((string) ($this->details['programme_statut'] ?? self::PROGRAMME_STATUT_OUVERT));
    }

    public function programmeEstClos(): bool
    {
        return $this->programmeStatut() === self::PROGRAMME_STATUT_CLOS;
    }

    /**
     * La famille (propriétaire / même famille) peut-elle éditer le programme ?
     * Possible tant que le conducteur n'a pas clôturé et que l'acte n'est pas
     * dans un statut terminal — sans exiger la validation pastorale.
     */
    public function peutEditerProgramme(User $user): bool
    {
        if (strtolower((string) $this->type_acte) !== self::TYPE_DECES) {
            return false;
        }

        if ($this->programmeEstClos()) {
            return false;
        }

        if (in_array($this->statut, ['REFUSEE_PAR_CONDUCTEUR', 'REFUSEE_PAR_PASTEUR', 'ARCHIVEE'], true)) {
            return false;
        }

        if ((int) $this->created_by === (int) $user->id) {
            return true;
        }

        return $this->membre_id
            && User::where('id', $this->membre_id)
                ->where('family_id', $user->family_id)
                ->exists();
    }

    public function peutEtreValideParConducteur(User $user): bool
    {
        if ($this->statut !== self::STATUT_Soumise) {
            return false;
        }
        return in_array($user->role, ['conducteur', 'admin']);
    }

    public function peutEtreTransmiseAuPasteur(User $user): bool
    {
        if ($this->statut !== self::STATUT_EN_ATTENTE_CONDUCTEUR) {
            return false;
        }
        return in_array($user->role, ['conducteur', 'admin']);
    }

    public function peutEtrePublieePar(User $user): bool
    {
        if (!$this->isAnnonce()) {
            return false;
        }

        if ($this->statut !== self::STATUT_VALIDEE) {
            return false;
        }

        return in_array($user->role, ['pasteur', 'admin'], true);
    }

    public static function getTypeOptions(): array
    {
        return [
            self::TYPE_BAPTEME => 'Baptême',
            self::TYPE_PREMIERE_COMMUNION => 'Première Communion',
            self::TYPE_BAPTEME_PREMIERE_COMMUNION => 'Baptême + Première communion',
            self::TYPE_MARIAGE => 'Mariage',
            self::TYPE_NAISSANCE => 'Naissance',
            self::TYPE_DECES => 'Décès',
            self::TYPE_ANNOUNCE => 'Flash annonce',
            self::TYPE_ANNOUNCE_LITURGIQUE => 'Annonce liturgique',
            self::TYPE_PRIERE => 'Demande de prière',
            self::TYPE_GRACE => 'Action de grâce',
            self::TYPE_GENERALE => 'Annonce libre',
        ];
    }

    public static function getStatutOptions(): array
    {
        return [
            self::STATUT_Soumise => 'Soumise',
            self::STATUT_EN_ATTENTE_CONDUCTEUR => 'En attente du conducteur',
            self::STATUT_TRANSMISE_AU_BUREAU_CONDUCTEUR => 'Transmise au Bureau des Conducteurs',
            self::STATUT_TRANSMISE_AU_PASTEUR => 'Transmise au pasteur',
            self::STATUT_VALIDEE => 'Validée',
            self::STATUT_REFUSEE_PAR_CONDUCTEUR => 'Refusée par le conducteur',
            self::STATUT_REFUSEE_PAR_BUREAU_CONDUCTEUR => 'Refusée par le Bureau des Conducteurs',
            self::STATUT_REFUSEE_PAR_PASTEUR => 'Refusée par le pasteur',
            self::STATUT_REFUSEE_PAR_ADMIN => 'Refusée par l\'admin',
            self::STATUT_ANNULEE => 'Annulée',
            self::STATUT_CELEBRE => 'Célébré',
            self::STATUT_TERMINE => 'Terminé',
            self::STATUT_PUBLIEE => 'Publiée',
            self::STATUT_ARCHIVEE => 'Archivée',
        ];
    }
    public static function statutsBloquantNouvelleDemande(): array
    {
        return self::STATUTS_BLOQUANT_NOUVELLE_DEMANDE;
    }

    /**
     * Les attributs à ajouter à la représentation array/JSON du modèle.
     */
    protected $appends = ['motif_refus', 'refuse_par'];

    /**
     * Accesseur unifié pour récupérer le motif de refus.
     * Ordre de priorité :
     * 1. Dernier historique avec statut REFUSEE_* et commentaire non vide
     * 2. note_admin / note_pastorale / note_conducteur (selon le rôle qui a refusé)
     * 3. details['motif_rejet'] / details['motif_refus'] / details['commentaire_refus']
     */
    public function getMotifRefusAttribute(): ?string
    {
        $statut = $this->statut;

        // 1. Chercher dans les historiques (le plus fiable car horodaté et signé)
        $historiqueRefus = $this->historiques()
            ->whereIn('statut_nouveau', [
                self::STATUT_REFUSEE_PAR_CONDUCTEUR,
                self::STATUT_REFUSEE_PAR_BUREAU_CONDUCTEUR,
                self::STATUT_REFUSEE_PAR_PASTEUR,
                self::STATUT_REFUSEE_PAR_ADMIN,
                'CEREMONIE_REFUSEE_PAR_CONDUCTEUR',
                'CEREMONIE_REFUSEE_PAR_PASTEUR',
            ])
            ->whereNotNull('commentaire')
            ->where('commentaire', '!=', '')
            ->latest('created_at')
            ->first();

        if ($historiqueRefus) {
            return trim($historiqueRefus->commentaire);
        }

        // 2. Vérifier les notes selon le statut de refus
        if (str_starts_with($statut, 'REFUSEE_PAR_')) {
            return match (true) {
                $statut === self::STATUT_REFUSEE_PAR_ADMIN => $this->note_admin,
                $statut === self::STATUT_REFUSEE_PAR_BUREAU_CONDUCTEUR => $this->note_admin,
                $statut === self::STATUT_REFUSEE_PAR_PASTEUR => $this->note_pastorale,
                $statut === self::STATUT_REFUSEE_PAR_CONDUCTEUR => $this->note_conducteur,
                default => null,
            };
        }

        // 3. Vérifier les motifs dans details
        $details = $this->details ?? [];
        foreach (['motif_rejet', 'motif_refus', 'commentaire_refus', 'motif_refus_conducteur', 'motif_refus_pasteur'] as $key) {
            if (!empty($details[$key])) {
                return trim((string) $details[$key]);
            }
        }

        return null;
    }

    /**
     * Accesseur pour récupérer l'auteur du refus.
     */
    public function getRefuseParAttribute(): ?string
    {
        $statut = $this->statut;

        // 1. Chercher dans les historiques
        $historiqueRefus = $this->historiques()
            ->whereIn('statut_nouveau', [
                self::STATUT_REFUSEE_PAR_CONDUCTEUR,
                self::STATUT_REFUSEE_PAR_BUREAU_CONDUCTEUR,
                self::STATUT_REFUSEE_PAR_PASTEUR,
                self::STATUT_REFUSEE_PAR_ADMIN,
                'CEREMONIE_REFUSEE_PAR_CONDUCTEUR',
                'CEREMONIE_REFUSEE_PAR_PASTEUR',
            ])
            ->latest('created_at')
            ->first();

        if ($historiqueRefus && $historiqueRefus->acteur) {
            return $historiqueRefus->acteur->prenom . ' ' . $historiqueRefus->acteur->nom;
        }

        // 2. Déduire selon le statut
        if (str_starts_with($statut, 'REFUSEE_PAR_')) {
            return match (true) {
                $statut === self::STATUT_REFUSEE_PAR_ADMIN => 'Administrateur',
                $statut === self::STATUT_REFUSEE_PAR_BUREAU_CONDUCTEUR => 'Bureau des Conducteurs',
                $statut === self::STATUT_REFUSEE_PAR_PASTEUR => 'Pasteur',
                $statut === self::STATUT_REFUSEE_PAR_CONDUCTEUR => 'Conducteur',
                default => null,
            };
        }

        // 3. Vérifier les statuts de cérémonie
        $details = $this->details ?? [];
        $ceremonyStatut = $details['ceremonie_statut'] ?? null;
        if ($ceremonyStatut && str_starts_with($ceremonyStatut, 'CEREMONIE_REFUSEE_')) {
            return match (true) {
                $ceremonyStatut === 'CEREMONIE_REFUSEE_PAR_CONDUCTEUR' => 'Conducteur',
                $ceremonyStatut === 'CEREMONIE_REFUSEE_PAR_PASTEUR' => 'Pasteur',
                default => null,
            };
        }

        return null;
    }
}
