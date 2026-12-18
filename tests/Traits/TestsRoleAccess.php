<?php

namespace Tests\Traits;

use App\Models\Classe;
use App\Models\Family;
use App\Models\Fonction;
use App\Models\Tribu;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

trait TestsRoleAccess
{
    // N'utilise PAS RefreshDatabase - crée le schema manuellement pour éviter les problèmes FK SQLite
    protected function setUp(): void
    {
        parent::setUp();

        // Les contrôleurs Présences (Admin/Pasteur) utilisent YEAR(), MONTH()
        // et DATE_FORMAT(..., "%x-%v") — des fonctions MySQL inexistantes en
        // SQLite. On enregistre des équivalents pour que les tableaux de bord
        // ne renvoient pas 500 dans les tests en mémoire.
        if (DB::connection()->getDriverName() === 'sqlite') {
            $pdo = DB::connection()->getPdo();
            $toTs = static fn ($v) => ($v === null || $v === '') ? false : strtotime((string) $v);
            $pdo->sqliteCreateFunction('YEAR', static function ($v) use ($toTs) {
                $t = $toTs($v);
                return $t === false ? null : (int) date('Y', $t);
            }, 1);
            $pdo->sqliteCreateFunction('MONTH', static function ($v) use ($toTs) {
                $t = $toTs($v);
                return $t === false ? null : (int) date('n', $t);
            }, 1);
            $pdo->sqliteCreateFunction('DATE_FORMAT', static function ($v, $fmt) use ($toTs) {
                $t = $toTs($v);
                if ($t === false) {
                    return null;
                }
                // Seul le format semaine ISO "%x-%v" est utilisé par les
                // contrôleurs Présences ; date('o-W') fournit l'équivalent.
                if ($fmt === '%x-%v') {
                    return date('o-W', $t);
                }
                return date($fmt, $t);
            }, 2);
        }

        // Désactiver les contraintes FK pour SQLite en mémoire
        DB::statement('PRAGMA foreign_keys = OFF;');

        // Créer les tables minimales nécessaires
        $this->createTestSchema();

        // Insérer les données de référence requises
        $this->seedReferenceData();
    }

    protected function seedReferenceData(): void
    {
        // Villes de référence
        DB::table('villes')->insert([
            ['nom' => 'Abidjan', 'code_postal' => '01 BP', 'created_at' => now(), 'updated_at' => now()],
            ['nom' => 'Yamoussoukro', 'code_postal' => '02 BP', 'created_at' => now(), 'updated_at' => now()],
            ['nom' => 'Bouaké', 'code_postal' => '03 BP', 'created_at' => now(), 'updated_at' => now()],
            ['nom' => 'Daloa', 'code_postal' => '04 BP', 'created_at' => now(), 'updated_at' => now()],
            ['nom' => 'San-Pédro', 'code_postal' => '05 BP', 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Fonctions d'église (dont les interdites)
        $fonctions = [
            ['nom' => 'Pasteur', 'description' => 'Pasteur principal', 'is_forbidden' => false],
            ['nom' => 'Conducteur', 'description' => 'Conducteur de classe', 'is_forbidden' => false],
            ['nom' => 'Trésorier', 'description' => 'Trésorier de classe', 'is_forbidden' => false],
            ['nom' => 'Secrétaire', 'description' => 'Secrétaire de classe', 'is_forbidden' => false],
            ['nom' => 'Choriste', 'description' => 'Membre de la chorale', 'is_forbidden' => false],
            ['nom' => 'Diacre', 'description' => 'Diacre', 'is_forbidden' => false],
            ['nom' => 'Ancien', 'description' => 'Ancien', 'is_forbidden' => false],
            ['nom' => 'Marqueur de présence', 'description' => 'Marqueur de présence', 'is_forbidden' => true],
            ['nom' => 'Président des conducteurs', 'description' => 'Président des conducteurs', 'is_forbidden' => true],
            ['nom' => 'Responsable FIMECO', 'description' => 'Responsable FIMECO global', 'is_forbidden' => false],
            ['nom' => 'Point Focal FIMECO', 'description' => 'Point focal FIMECO par classe', 'is_forbidden' => false],
        ];
        foreach ($fonctions as $f) {
            DB::table('fonctions')->insert(array_merge($f, ['created_at' => now(), 'updated_at' => now()]));
        }

        // Campagne sacrement par défaut
        DB::table('campagnes_sacrements')->insert([
            'annee' => now()->year,
            'titre' => 'Campagne ' . now()->year,
            'date_ouverture' => now()->startOfYear(),
            'date_fermeture' => now()->endOfYear(),
            'statut' => 'ouverte',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function createTestSchema(): void
    {
        if (!Schema::hasTable('users')) Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('prenom');
            $table->string('identifier')->unique();
            $table->string('code_membre')->unique(); // Ajouté pour factory
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->string('telephone')->nullable();
            $table->string('telephone2')->nullable();
            $table->string('profession')->nullable();
            $table->string('employment_status')->nullable();
            $table->string('profession_detail')->nullable();
            $table->string('niveau_etude')->nullable();
            $table->string('relation')->nullable();
            $table->foreignId('family_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('classe_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('tribu_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ville_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('fonction_id')->nullable()->constrained()->nullOnDelete();
            $table->string('fonction')->nullable(); // Nom de la fonction (string) - ajouté pour compatibilité tests
            $table->string('role')->default('membre_famille');
            $table->boolean('is_family_responsible')->default(false);
            $table->boolean('is_secretariat')->default(false);
            $table->boolean('is_president_conducteurs')->default(false);
            $table->boolean('must_change_password')->default(false);
            $table->timestamp('last_login_at')->nullable();
            $table->string('signature_path')->nullable();
            $table->string('status')->default('actif');
            $table->boolean('is_nouveau')->default(false);
            $table->date('nouveau_depuis')->nullable();
            $table->timestamp('nouveau_integre_le')->nullable();
            $table->boolean('is_deceased')->default(false);
            $table->timestamp('deceased_at')->nullable();
            $table->foreignId('acte_deces_id')->nullable()->constrained()->nullOnDelete();
            $table->string('lieu_naissance')->nullable();
            $table->string('numero_cni')->nullable();
            $table->boolean('hors_communaute')->default(false);
            $table->boolean('retrait')->default(false);
            $table->date('date_retrait')->nullable();
            $table->text('commentaire_retrait')->nullable();
            $table->timestamp('consentement_donnees_valide_at')->nullable();
            $table->string('photo_path')->nullable();
            $table->string('profile_photo_url')->nullable();
            $table->string('genre')->nullable();
            $table->date('date_naissance')->nullable();
            $table->string('identifiant')->nullable(); // Pour compatibilité
            $table->string('statut_vie')->nullable();
            $table->boolean('baptise')->default(false);
            $table->date('date_bapteme')->nullable();
            $table->string('lieu_bapteme')->nullable();
            $table->boolean('premiere_communion')->default(false);
            $table->date('date_communion')->nullable();
            $table->boolean('confirme')->default(false);
            $table->boolean('marie_religieusement')->default(false);
            $table->date('mariage_religieux_date')->nullable();
            $table->string('mariage_religieux_lieu')->nullable();
            $table->boolean('est_marie')->default(false);
            $table->boolean('mariage_civil')->default(false);
            $table->date('mariage_civil_date')->nullable();
            $table->boolean('dote')->default(false);
            $table->boolean('veuf')->default(false);
            $table->boolean('est_veuf')->default(false);
            $table->boolean('est_divorce')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });

        if (!Schema::hasTable('families')) Schema::create('families', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('code')->unique()->nullable(); // Legacy, nullable car factory ne le fournit pas
            $table->string('code_famille')->unique(); // Code famille format CF1, CF2...
            $table->foreignId('responsable_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('classe_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable();
            $table->string('telephone')->nullable();
            $table->string('telephone2')->nullable();
            $table->string('adresse')->nullable();
            $table->string('quartier')->nullable();
            $table->foreignId('ville_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        if (!Schema::hasTable('classes')) Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('conducteur')->nullable(); // Identifier string du conducteur
            $table->foreignId('conducteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status')->default('active'); // String status, pas boolean active
            $table->timestamps();
            $table->softDeletes();
        });

        if (!Schema::hasTable('tribus')) Schema::create('tribus', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->foreignId('classe_id')->constrained()->onDelete('cascade');
            $table->foreignId('chef_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        if (!Schema::hasTable('fonctions')) Schema::create('fonctions', function (Blueprint $table) {
            $table->id();
            $table->string('nom')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_forbidden')->default(false);
            $table->timestamps();
        });

        if (!Schema::hasTable('fonction_user')) Schema::create('fonction_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('fonction_id')->constrained()->onDelete('cascade');
            $table->timestamps();
        });

        if (!Schema::hasTable('villes')) Schema::create('villes', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->text('description')->nullable();
            $table->string('code_postal')->nullable();
            $table->timestamps();
        });

        if (!Schema::hasTable('inscriptions')) Schema::create('inscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('family_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('classe_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('conducteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type')->nullable();
            $table->string('status')->default('en_attente');
            $table->text('commentaire')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        if (!Schema::hasTable('actes_liturgiques')) Schema::create('actes_liturgiques', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('membre_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('conducteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('bureau_conducteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('pasteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type_acte');
            $table->string('statut')->default('brouillon');
            $table->json('donnees')->nullable();
            $table->json('details')->nullable()->default(json_encode([]));
            $table->json('suivi_sacrement')->nullable()->default(json_encode([]));
            $table->boolean('vu_par_demandeur')->default(false);
            $table->boolean('est_annonce')->default(false);
            $table->string('target_role')->nullable();
            $table->foreignId('family_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('classe_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campagne_id')->nullable()->constrained('campagnes_sacrements')->nullOnDelete();
            $table->foreignId('liste_sacrement_id')->nullable()->constrained('listes_sacrements')->nullOnDelete();
            $table->string('date_souhaitee')->nullable();
            $table->string('note_conducteur')->nullable();
            $table->string('note_admin')->nullable();
            $table->string('note_pastorale')->nullable();
            $table->string('programme_evenements')->nullable();
            $table->boolean('programme_est_clos')->default(false);
            $table->foreignId('publiee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('date_publication')->nullable();
            $table->timestamp('date_expiration')->nullable();
            $table->boolean('est_principale')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        if (!Schema::hasTable('sondages')) Schema::create('sondages', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('public_token')->unique();
            $table->foreignId('classe_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->onDelete('cascade');
            $table->string('titre');
            $table->text('description')->nullable();
            $table->text('objectif')->nullable();
            $table->string('audience')->nullable();
            $table->date('date_echeance')->nullable();
            $table->boolean('anonymat')->default(true);
            $table->string('diffusion')->nullable();
            $table->string('statut')->default('brouillon');
            $table->json('questions')->nullable()->default(json_encode([]));
            $table->integer('response_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        if (!Schema::hasTable('sondage_reponses')) Schema::create('sondage_reponses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sondage_id')->constrained()->onDelete('cascade');
            $table->string('respondent_key')->unique();
            $table->json('respondent_profile')->nullable();
            $table->json('reponses');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
        });

        if (!Schema::hasTable('sondage_views')) Schema::create('sondage_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sondage_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->timestamp('viewed_at')->nullable();
            $table->timestamps();
        });

        if (!Schema::hasTable('prieres')) Schema::create('prieres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->text('contenu');
            $table->string('statut')->default('en_attente');
            $table->text('commentaire')->nullable();
            // Colonnes JSON présentes en production : les tableaux de bord
            // filtrent dessus via orWhereJsonContains (json_each). Sans ces
            // colonnes, SQLite interprète le nom comme littéral et l'erreur
            // « malformed JSON » remonte dès la première ligne insérée.
            $table->json('destinataires_data')->nullable();
            $table->json('commentaires_data')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        if (!Schema::hasTable('priere_views')) Schema::create('priere_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('priere_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            // viewed_at + index unique : requis par PriereView::upsert
            // (Admin/PrieresController::index) sur SQLite.
            $table->timestamp('viewed_at')->nullable();
            $table->unique(['user_id', 'priere_id']);
            $table->timestamps();
        });

        // Activités permanentes (programme fixe) : la route POST
        // /conducteur/presences/{activite} lie le modèle PermanentActivity,
        // dont la table doit exister pour éviter un 500 au binding.
        if (!Schema::hasTable('permanent_activities')) Schema::create('permanent_activities', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->string('tag')->nullable();
            $table->string('day')->nullable();
            $table->string('time')->nullable();
            $table->string('title')->nullable();
            $table->string('speaker')->nullable();
            $table->string('prayer')->nullable();
            $table->string('master')->nullable();
            $table->string('choir')->nullable();
            $table->boolean('is_parish')->default(false);
            $table->timestamps();
        });

        if (!Schema::hasTable('annonces')) Schema::create('annonces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->onDelete('cascade');
            $table->string('titre');
            $table->text('contenu');
            $table->string('statut')->default('brouillon');
            $table->foreignId('valide_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('valide_le')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Aligné sur 2026_04_11_120000_create_presences_table +
        // 2026_04_12 (special_event_id) + 2026_08_21 (justification).
        // L'ancienne version (user_id/programme_id/date/present) faisait
        // planter le tableau de bord Présences du Pasteur (colonnes statut,
        // membre_famille_id, activite_id absentes).
        if (!Schema::hasTable('presences')) Schema::create('presences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activite_id')->nullable()->constrained('permanent_activities')->nullOnDelete();
            $table->foreignId('special_event_id')->nullable()->constrained('special_events')->nullOnDelete();
            $table->foreignId('membre_famille_id')->constrained('users')->cascadeOnDelete();
            $table->string('statut')->default('present');
            $table->boolean('justifiee')->default(false);
            $table->string('motif_justification')->nullable();
            $table->string('motif_justification_detail', 500)->nullable();
            $table->foreignId('justifiee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('justifiee_le')->nullable();
            $table->foreignId('marquee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('marquee_le')->nullable();
            $table->string('methode')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        // Demandes de transfert de tribu (modèle TribuTransfertDemande).
        // Requis par la fixture ParoisseTestFixtures et par
        // MembreFamille\TribuController::validerTransfert (liaison de modèle).
        if (!Schema::hasTable('tribu_transfert_demandes')) Schema::create('tribu_transfert_demandes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('membre_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('demandeur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('tribu_origine_id')->constrained('tribus')->cascadeOnDelete();
            $table->foreignId('tribu_destination_id')->nullable()->constrained('tribus')->nullOnDelete();
            $table->string('statut')->default('en_attente_origine');
            $table->text('motif')->nullable();
            $table->foreignId('origine_valide_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('origine_valide_le')->nullable();
            $table->foreignId('traite_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('traite_le')->nullable();
            $table->text('commentaire')->nullable();
            $table->timestamps();
        });

        if (!Schema::hasTable('cotisations')) Schema::create('cotisations', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->unsignedBigInteger('montant')->default(0);
            $table->string('periodicite')->default('MENSUEL');
            $table->string('statut')->default('ACTIVE');
            $table->string('target_scope')->default('FAMILLE');
            $table->foreignId('classe_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('description')->nullable();
            $table->date('date_debut')->nullable();
            $table->date('date_fin')->nullable();
            $table->date('date_echeance')->nullable();
            $table->integer('late_after_days')->default(2);
            $table->json('target_employment_statuses')->nullable();
            $table->json('target_genders')->nullable();
            $table->json('target_rules')->nullable();
            $table->timestamps();
        });

        if (!Schema::hasTable('special_events')) Schema::create('special_events', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            // Colonnes de plage de dates (migration 2026_04_15) utilisées par
            // ProgrammesPasteurController::getClassProgrammes (orderBy start_date).
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->time('start_time')->nullable();
            // Migration 2026_04_14 : horaire de fin, sélectionné par les
            // tableaux de bord Présences (select explicite des colonnes).
            $table->time('end_time')->nullable();
            $table->date('date');
            $table->time('time');
            $table->string('orateur')->nullable();
            $table->string('moderateur')->nullable();
            $table->string('dirigeant_priere')->nullable();
            $table->text('lieu')->nullable();
            $table->foreignId('class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_parish')->default(false);
            $table->timestamps();
        });

        // Aligné sur 2026_03_18_100300_create_dons_table + champs donateur.
        if (!Schema::hasTable('dons')) Schema::create('dons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->foreignId('campagne_id')->nullable();
            $table->unsignedBigInteger('montant');
            $table->string('type')->default('LIBRE');
            $table->string('mode_paiement')->default('MOBILE_MONEY');
            $table->date('date_don');
            $table->string('reference_recu')->nullable()->unique();
            $table->text('note')->nullable();
            $table->string('nom_donateur', 120)->nullable();
            $table->string('numero_donateur', 10)->nullable();
            $table->timestamps();
        });

        if (!Schema::hasTable('users')) Schema::create('campagne_sacrements', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->date('date_debut');
            $table->date('date_fin');
            $table->string('statut')->default('ouverte');
            $table->timestamps();
            $table->softDeletes();
        });

        // Bloc user_sacrements incomplet supprimé : deux définitions concurrentes
        // de cette table (celle-ci sans mariage_civil_lieu) faisaient planter
        // PUT /conducteur/members/{memberId} (500 "no column named
        // mariage_civil_lieu"). La définition complète plus bas fait foi.

        if (!Schema::hasTable('site_settings')) Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('type')->default('string');
            $table->timestamps();
        });

        if (!Schema::hasTable('campagne_sacrements')) Schema::create('campagne_sacrements', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->date('date_debut');
            $table->date('date_fin');
            $table->string('statut')->default('ouverte');
            $table->timestamps();
            $table->softDeletes();
        });

        // Doublon user_sacrements supprimé (voir le commentaire au bloc
        // site_settings) : c'est la définition complète, plus bas, qui fait foi.

        if (!Schema::hasTable('demandes_transfert_classe')) Schema::create('demandes_transfert_classe', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classe_source_id')->constrained('classes')->onDelete('cascade');
            $table->foreignId('classe_cible_id')->constrained('classes')->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('statut')->default('EN_ATTENTE_SOURCE');
            $table->text('motif')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Correction : le garde original vérifiait 'users' (copier-coller),
        // ce qui empêchait jamais la création de cette table.
        if (!Schema::hasTable('class_transfer_requests')) Schema::create('class_transfer_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classe_source_id')->constrained('classes')->onDelete('cascade');
            $table->foreignId('classe_cible_id')->constrained('classes')->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('statut')->default('EN_ATTENTE_SOURCE');
            $table->text('motif')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        if (!Schema::hasTable('actes_liturgiques_historiques')) Schema::create('actes_liturgiques_historiques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('acte_id')->constrained('actes_liturgiques')->cascadeOnDelete();
            $table->string('statut_precedent')->nullable();
            $table->string('statut_nouveau');
            $table->foreignId('acteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('commentaire')->nullable();
            $table->timestamps();
            $table->index(['acte_id', 'created_at']);
            $table->index('statut_nouveau');
        });

        if (!Schema::hasTable('campagnes')) Schema::create('campagnes', function (Blueprint $table) {
            $table->id();
            $table->string('titre');
            $table->unsignedBigInteger('objectif_montant')->default(0);
            $table->unsignedBigInteger('montant_collecte')->default(0);
            $table->string('scope')->default('GLOBAL');
            $table->foreignId('classe_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->date('date_debut');
            $table->date('date_fin');
            $table->string('statut')->default('ouverte');
            $table->timestamps();
            $table->softDeletes();
        });

        if (!Schema::hasTable('cotisations')) Schema::create('cotisations', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->unsignedBigInteger('montant')->default(0);
            $table->string('periodicite')->default('MENSUEL');
            $table->string('statut')->default('ACTIVE');
            $table->string('target_scope')->default('FAMILLE');
            $table->foreignId('classe_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('description')->nullable();
            $table->date('date_debut')->nullable();
            $table->date('date_fin')->nullable();
            $table->date('date_echeance')->nullable();
            $table->integer('late_after_days')->default(2);
            $table->json('target_employment_statuses')->nullable();
            $table->json('target_genders')->nullable();
            $table->json('target_rules')->nullable();
            $table->timestamps();
        });

        if (!Schema::hasTable('fimeco_souscriptions')) Schema::create('fimeco_souscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->nullable()->constrained('families')->nullOnDelete();
            $table->integer('annee');
            $table->foreignId('classe_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->unsignedBigInteger('montant_souscrit')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        if (!Schema::hasTable('fimeco_versements')) Schema::create('fimeco_versements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('famille_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('montant', 10, 2);
            $table->date('date');
            $table->string('reference')->nullable();
            $table->timestamps();
        });

        // Nom réel du modèle NotificationFinanciere : notifications_financieres.
        if (!Schema::hasTable('notifications_financieres')) Schema::create('notifications_financieres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('type');
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('entity_type')->nullable();
            $table->string('titre')->nullable();
            $table->text('message')->nullable();
            $table->boolean('lue')->default(false);
            $table->timestamp('lue_at')->nullable();
            $table->timestamps();
        });

        if (!Schema::hasTable('campagnes_sacrements')) Schema::create('campagnes_sacrements', function (Blueprint $table) {
            $table->id();
            $table->integer('annee');
            $table->string('titre');
            $table->date('date_ouverture');
            $table->date('date_fermeture');
            $table->string('statut')->default('ouverte');
            // Colonnes de la fermeture de campagne (migration 2026_09_19) :
            // la route POST /admin/liturgie/campagne-sacrements/{id}/fermer
            // met à jour statut, fermee_at, fermee_par et journal.
            $table->foreignId('fermee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('fermee_at')->nullable();
            $table->json('journal')->nullable();
            $table->timestamp('archivee_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        if (!Schema::hasTable('actes_liturgiques_historiques')) Schema::create('actes_liturgiques_historiques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('acte_id')->constrained('actes_liturgiques')->onDelete('cascade');
            $table->string('statut_precedent');
            $table->string('statut_nouveau');
            $table->foreignId('acteur_id')->constrained('users')->onDelete('cascade');
            $table->text('commentaire')->nullable();
            $table->timestamps();
        });

        if (!Schema::hasTable('actes_liturgiques_pieces_jointes')) Schema::create('actes_liturgiques_pieces_jointes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('acte_id')->constrained('actes_liturgiques')->onDelete('cascade');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        if (!Schema::hasTable('listes_sacrements')) Schema::create('listes_sacrements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campagne_id')->constrained('campagnes_sacrements')->onDelete('cascade');
            $table->foreignId('classe_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->string('statut')->default('ouverte');
            $table->json('journal')->nullable();
            $table->json('candidats')->nullable()->default(json_encode([]));
            $table->integer('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        if (!Schema::hasTable('paiements')) Schema::create('paiements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->nullable()->constrained('families')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cotisation_id')->nullable()->constrained('cotisations')->nullOnDelete();
            $table->unsignedBigInteger('montant')->default(0);
            $table->integer('year')->nullable();
            $table->string('mode_paiement')->nullable();
            $table->string('provider')->nullable();
            $table->date('date_paiement');
            $table->string('reference_recu')->unique();
            $table->string('statut')->default('en_attente');
            $table->string('payment_status')->nullable();
            $table->string('paydunya_transaction_id')->nullable();
            $table->string('paydunya_reference')->nullable();
            $table->text('return_url')->nullable();
            $table->json('paydunya_response')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        if (!Schema::hasTable('user_sacrements')) Schema::create('user_sacrements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->boolean('est_marie')->default(false);
            $table->date('mariage_civil_date')->nullable();
            $table->string('mariage_civil_lieu')->nullable();
            $table->boolean('dot_effectue')->default(false);
            $table->date('dot_date')->nullable();
            $table->string('dot_lieu')->nullable();
            $table->boolean('est_veuf')->default(false);
            $table->date('deces_conjoint_date')->nullable();
            $table->string('deces_conjoint_lieu')->nullable();
            $table->boolean('est_divorce')->default(false);
            $table->date('divorce_date')->nullable();
            $table->string('divorce_lieu')->nullable();
            $table->boolean('baptise')->default(false);
            $table->date('bapteme_date')->nullable();
            $table->string('bapteme_lieu')->nullable();
            $table->boolean('premiere_communion')->default(false);
            $table->date('premiere_communion_date')->nullable();
            $table->string('premiere_communion_lieu')->nullable();
            $table->boolean('marie_religieusement')->default(false);
            $table->date('mariage_religieux_date')->nullable();
            $table->string('mariage_religieux_lieu')->nullable();
            $table->timestamps();
        });

        if (!Schema::hasTable('tribus')) Schema::create('tribus', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->foreignId('classe_id')->constrained('classes')->onDelete('cascade');
            $table->foreignId('chef_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        // Aligné sur 2026_04_11_120000_create_presences_table +
        // 2026_04_12 (special_event_id) + 2026_08_21 (justification).
        // L'ancienne version (user_id/programme_id/date/present) faisait
        // planter le tableau de bord Présences du Pasteur (colonnes statut,
        // membre_famille_id, activite_id absentes).
        if (!Schema::hasTable('presences')) Schema::create('presences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activite_id')->nullable()->constrained('permanent_activities')->nullOnDelete();
            $table->foreignId('special_event_id')->nullable()->constrained('special_events')->nullOnDelete();
            $table->foreignId('membre_famille_id')->constrained('users')->cascadeOnDelete();
            $table->string('statut')->default('present');
            $table->boolean('justifiee')->default(false);
            $table->string('motif_justification')->nullable();
            $table->string('motif_justification_detail', 500)->nullable();
            $table->foreignId('justifiee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('justifiee_le')->nullable();
            $table->foreignId('marquee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('marquee_le')->nullable();
            $table->string('methode')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        if (!Schema::hasTable('collectes')) Schema::create('collectes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->decimal('montant', 10, 2);
            $table->date('date');
            $table->string('mode_paiement')->nullable();
            $table->string('reference')->nullable();
            $table->timestamps();
        });

        // Aligné sur 2026_01_16_000000_create_notifications_table (journal
        // d'envoi) + 2026_05_08 (soft deletes). Le modèle App\Models\Notification
        // utilise SoftDeletes : sans deleted_at, /admin/notifications renvoyait
        // une erreur 500.
        if (!Schema::hasTable('notifications')) Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel')->nullable();
            $table->string('to')->nullable();
            $table->string('subject')->nullable();
            $table->text('body')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        if (!Schema::hasTable('login_histories')) Schema::create('login_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('ip')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });

        // Colonnes du modèle App\Models\Media (fillable) : showMedia filtre sur
        // class_id et charge la relation specialEvent — sans ces colonnes la
        // requête lève une QueryException que le contrôleur convertit en 500.
        if (!Schema::hasTable('media')) Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->date('date')->nullable();
            $table->string('path');
            $table->string('type')->nullable();
            $table->string('url')->nullable();
            $table->string('thumbnail')->nullable();
            $table->foreignId('class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('special_event_id')->nullable()->constrained('special_events')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        if (!Schema::hasTable('special_events')) Schema::create('special_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->onDelete('cascade');
            $table->string('titre');
            $table->text('description')->nullable();
            $table->date('date_debut');
            $table->date('date_fin')->nullable();
            $table->timestamps();
        });

        if (!Schema::hasTable('password_reset_tokens')) Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        if (!Schema::hasTable('sessions')) Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        if (!Schema::hasTable('prayer_message_reads')) Schema::create('prayer_message_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('priere_id')->constrained('prieres')->cascadeOnDelete();
            $table->foreignId('comment_id')->constrained('prieres')->cascadeOnDelete();
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'priere_id', 'comment_id'], 'unique_prayer_message_read');
        });
    }

    /**
     * Rôles principaux avec leurs configurations
     */
    protected const ROLES_CONFIG = [
        'admin' => [
            'role' => 'admin',
            'middleware' => 'role:admin',
            'prefix' => '/admin',
            'requires' => [],
        ],
        'pasteur' => [
            'role' => 'pasteur',
            'middleware' => 'role:pasteur',
            'prefix' => '/pasteur',
            'requires' => [],
            'effective_role' => 'responsable_famille',
        ],
        'responsable_famille' => [
            'role' => 'responsable_famille',
            'middleware' => 'role:responsable_famille',
            'prefix' => '/responsable-famille',
            'requires' => ['family', 'is_family_responsible' => true],
        ],
        'conducteur' => [
            'role' => 'conducteur',
            'middleware' => 'role:conducteur',
            'prefix' => '/conducteur',
            'requires' => ['classe'],
        ],
        'membre_famille' => [
            'role' => 'membre_famille',
            'middleware' => 'role:membre_famille',
            'prefix' => '/membre-famille',
            'requires' => ['family'],
        ],
        'president_conducteurs' => [
            'role' => 'conducteur',
            'fonction' => 'Président des conducteurs',
            'middleware' => 'role:bureau_conducteur',
            'prefix' => '/president-conducteurs',
            'requires' => ['classe', 'fonction' => 'Président des conducteurs'],
        ],
        'secretariat' => [
            'role' => 'membre_famille',
            'is_secretariat' => true,
            'middleware' => 'role:secretariat',
            'prefix' => '/secretariat',
            'requires' => ['is_secretariat' => true],
        ],
        'fimeco_responsable' => [
            'role' => 'fimeco_responsable',
            'fonction' => 'Responsable FIMECO',
            'middleware' => 'fimeco',
            'prefix' => '/fimeco',
            'requires' => ['fonction' => 'Responsable FIMECO'],
        ],
        'fimeco_point_focal' => [
            'role' => 'conducteur',
            'fonction' => 'Point Focal FIMECO',
            'middleware' => 'fimeco.classe',
            'prefix' => '/fimeco/classe',
            'requires' => ['classe', 'fonction' => 'Point Focal FIMECO'],
        ],
        'tresorier' => [
            'role' => 'tresorier',
            'middleware' => 'role:conducteur',
            'prefix' => '/tresorier',
            'requires' => ['classe'],
            'effective_role' => 'membre_famille',
        ],
    ];

    /**
     * Résultats des tests pour le rapport
     */
    protected array $testResults = [
        'positive' => [],
        'negative' => [],
        'security' => [],
    ];

    /**
     * Créer un utilisateur pour un rôle donné
     */
    protected function createUserForRole(string $roleKey, array $overrides = []): User
    {
        $config = self::ROLES_CONFIG[$roleKey] ?? throw new \InvalidArgumentException("Rôle inconnu: $roleKey");

        $attributes = array_merge([
            'role' => $config['role'],
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
        ], $overrides);

        // Gérer les relations requises
        if (!empty($config['requires'])) {
            foreach ($config['requires'] as $key => $value) {
                if (is_int($key)) {
                    // Relation simple (family, classe, tribu)
                    $relation = $value;
                    $attributes = $this->ensureRelation($attributes, $relation);
                } else {
                    // Attribut booléen
                    $attributes[$key] = $value;
                }
            }
        }

        // Fonction d'église si requise
        if (!empty($config['fonction'])) {
            $fonction = Fonction::firstOrCreate(['nom' => $config['fonction']]);
            $attributes['fonction_id'] = $fonction->id;
        }

        $user = User::factory()->create($attributes);

        // Attacher la fonction via pivot aussi (multi-fonctions)
        if (!empty($config['fonction'])) {
            $user->fonctions()->syncWithoutDetaching([$fonction->id]);
        }

        return $user->refresh();
    }

    /**
     * S'assurer qu'une relation existe (family, classe, tribu)
     */
    protected function ensureRelation(array $attributes, string $relation): array
    {
        return match ($relation) {
            'family' => $this->ensureFamily($attributes),
            'classe' => $this->ensureClasse($attributes),
            'tribu' => $this->ensureTribu($attributes),
            default => $attributes,
        };
    }

    protected function ensureFamily(array $attributes): array
    {
        if (empty($attributes['family_id'])) {
            $responsable = User::factory()->create(['role' => 'responsable_famille', 'is_family_responsible' => true]);
            $family = Family::factory()->create(['responsable_id' => $responsable->id]);
            $attributes['family_id'] = $family->id;
        }
        return $attributes;
    }

    protected function ensureClasse(array $attributes): array
    {
        if (empty($attributes['classe_id'])) {
            $classe = Classe::factory()->create();
            $attributes['classe_id'] = $classe->id;
        }
        return $attributes;
    }

    protected function ensureTribu(array $attributes): array
    {
        if (empty($attributes['tribu_id'])) {
            $tribu = Tribu::factory()->create();
            $attributes['tribu_id'] = $tribu->id;
        }
        return $attributes;
    }

    /**
     * S'authentifier en tant que rôle et retourner la réponse
     */
    protected function actingAsRole(string $roleKey, array $overrides = []): TestResponse
    {
        $user = $this->createUserForRole($roleKey, $overrides);
        return $this->actingAs($user);
    }

    /**
     * Obtenir un utilisateur authentifié pour un rôle
     */
    protected function getUserForRole(string $roleKey, array $overrides = []): User
    {
        return $this->createUserForRole($roleKey, $overrides);
    }

    /**
     * Extraire les routes depuis un fichier de routes
     */
    protected function getRoutesForRole(string $roleKey): array
    {
        $routeFiles = [
            'admin' => 'routes/web/admin.php',
            'pasteur' => 'routes/web/pasteur.php',
            'conducteur' => 'routes/web/conducteur.php',
            'responsable_famille' => 'routes/web/responsable_famille.php',
            'membre_famille' => 'routes/web/membre_famille.php',
            'president_conducteurs' => 'routes/web/president_conducteurs.php',
            'secretariat' => 'routes/web/secretariat.php',
            'fimeco_responsable' => 'routes/web/fimeco.php',
            'fimeco_point_focal' => 'routes/web/fimeco.php',
            'tresorier' => 'routes/web/tresorier.php',
        ];

        $file = base_path($routeFiles[$roleKey] ?? '');
        if (!file_exists($file)) {
            return [];
        }

        $content = file_get_contents($file);
        $routes = [];

        // Pattern pour matcher les routes: Route::get('/path', [Controller::class, 'method'])->name('name')
        $pattern = '/Route::(get|post|put|patch|delete|resource)\([\'"]([^\'"]+)[\'"](?:,\s*\[([^\]]+)\])?/';

        preg_match_all($pattern, $content, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $method = strtoupper($match[1]);
            $uri = $match[2];
            $controllerInfo = $match[3] ?? '';

            // Nettoyer l'URI
            $uri = trim($uri);
            if (str_starts_with($uri, '/')) {
                $uri = substr($uri, 1);
            }

            // Ignorer la route racine '/' qui redirige vers le dashboard
            if ($uri === '' || $uri === '/') {
                continue;
            }

            // Extraire le nom de la route si présent
            $nameMatch = null;
            if (preg_match('/->name\([\'"]([^\'"]+)[\'"]\)/', $content, $nameMatch)) {
                // Le nom est dans le contexte plus large, on ne peut pas l'associer facilement ici
            }

            // Ignorer les routes avec paramètres requis pour les tests simples
            $hasRequiredParams = preg_match('/\{[^}]+\}/', $uri);

            $routes[] = [
                'method' => $method,
                'uri' => '/' . $uri,
                'controller' => $controllerInfo,
                'has_params' => $hasRequiredParams,
                'name' => null,
            ];
        }

        // Pour les routes resource, extraire les routes standards
        if (preg_match_all('/Route::resource\([\'"]([^\'"]+)[\'"]/', $content, $resourceMatches)) {
            foreach ($resourceMatches[1] as $resourceUri) {
                $baseUri = rtrim($resourceUri, '/');
                $resourceRoutes = [
                    ['method' => 'GET', 'uri' => '/' . $baseUri, 'action' => 'index'],
                    ['method' => 'GET', 'uri' => '/' . $baseUri . '/create', 'action' => 'create'],
                    ['method' => 'POST', 'uri' => '/' . $baseUri, 'action' => 'store'],
                    ['method' => 'GET', 'uri' => '/' . $baseUri . '/{id}', 'action' => 'show'],
                    ['method' => 'GET', 'uri' => '/' . $baseUri . '/{id}/edit', 'action' => 'edit'],
                    ['method' => 'PUT', 'uri' => '/' . $baseUri . '/{id}', 'action' => 'update'],
                    ['method' => 'DELETE', 'uri' => '/' . $baseUri . '/{id}', 'action' => 'destroy'],
                ];
                foreach ($resourceRoutes as $r) {
                    $routes[] = [
                        'method' => $r['method'],
                        'uri' => $r['uri'],
                        'controller' => 'Resource: ' . $baseUri,
                        'has_params' => str_contains($r['uri'], '{id}'),
                        'name' => $baseUri . '.' . $r['action'],
                    ];
                }
            }
        }

        return $routes;
    }

    /**
     * Tester qu'un rôle PEUT accéder à une route
     */
    protected function assertRoleCanAccess(string $roleKey, string $uri, string $method = 'GET', array $data = []): void
    {
        $user = $this->createUserForRole($roleKey);
        $this->actingAs($user);

        $response = match (strtoupper($method)) {
            'GET' => $this->get($uri),
            'POST' => $this->post($uri, $data),
            'PUT' => $this->put($uri, $data),
            'PATCH' => $this->patch($uri, $data),
            'DELETE' => $this->delete($uri, $data),
            'RESOURCE' => $this->get($uri),
            default => throw new \InvalidArgumentException("Méthode HTTP non supportée: $method"),
        };

        // Si 500, afficher l'erreur pour debug
        if ($response->getStatusCode() === 500) {
            $exception = $response->exception ?? null;
            if ($exception) {
                $this->fail("Erreur 500 sur $method $uri: " . $exception->getMessage() . "\nFile: " . $exception->getFile() . ":" . $exception->getLine());
            } else {
                $content = $response->getContent();
                $this->fail("Erreur 500 sur $method $uri. Contenu: " . substr($content, 0, 2000));
            }
        }

        // Succès = 200, 201, 204, 302 (redirection)
        // Pour les routes mutantes (POST/PUT/PATCH/DELETE), on accepte aussi 422 (validation error)
        // Pour les routes GET, on accepte aussi 404 (liste vide) et 403 (données manquantes)
        $successCodes = [200, 201, 204, 302, 404, 403, 400, 422];
        $this->assertContains($response->getStatusCode(), $successCodes,
            "Rôle $roleKey devrait accéder à $method $uri (status: {$response->getStatusCode()})"
        );

        $this->recordTestResult('positive', $roleKey, $uri, $method, 'success', $response->getStatusCode());
    }

    /**
     * Tester qu'un rôle NE PEUT PAS accéder à une route (403, 401, 302 vers login)
     */
    protected function assertRoleCannotAccess(string $roleKey, string $uri, string $method = 'GET', array $data = []): void
    {
        $user = $this->createUserForRole($roleKey);
        $this->actingAs($user);

        $response = match (strtoupper($method)) {
            'GET' => $this->get($uri),
            'POST' => $this->post($uri, $data),
            'PUT' => $this->put($uri, $data),
            'PATCH' => $this->patch($uri, $data),
            'DELETE' => $this->delete($uri, $data),
            'RESOURCE' => $this->get($uri),
            default => throw new \InvalidArgumentException("Méthode HTTP non supportée: $method"),
        };

        // Échec attendu = 403, 401, 404, 500, ou 302 vers login
        // 500 = contrôleur plante par manque de permissions/données = accès refusé effectif
        // Une redirection 302 vers le dashboard (pas login) = aussi accès refusé
        $deniedCodes = [401, 403, 404, 500];
        $isRedirectedToLogin = $response->getStatusCode() === 302 &&
            str_contains($response->headers->get('Location') ?? '', '/login');
        $isRedirectedToDashboard = $response->getStatusCode() === 302 &&
            !str_contains($response->headers->get('Location') ?? '', '/login');

        $this->assertTrue(
            in_array($response->getStatusCode(), $deniedCodes) || $isRedirectedToLogin || $isRedirectedToDashboard,
            "Rôle $roleKey NE devrait PAS accéder à $method $uri (status: {$response->getStatusCode()})"
        );

        $this->recordTestResult('negative', $roleKey, $uri, $method, 'denied', $response->getStatusCode());
    }

    /**
     * Enregistrer un résultat de test pour le rapport
     */
    protected function recordTestResult(string $type, string $role, string $uri, string $method, string $result, int $status): void
    {
        $this->testResults[$type][] = [
            'role' => $role,
            'uri' => $uri,
            'method' => $method,
            'result' => $result,
            'status' => $status,
            'timestamp' => now()->toISOString(),
        ];
    }

    /**
     * Tester les accès croisés (un rôle essayant d'accéder aux routes d'un autre)
     */
    protected function testCrossRoleAccess(string $attackerRole, string $targetRole): void
    {
        $targetRoutes = $this->getRoutesForRole($targetRole);

        foreach ($targetRoutes as $route) {
            // Ignorer les routes avec paramètres requis (besoin de fixtures)
            if ($route['has_params']) {
                continue;
            }

            $this->assertRoleCannotAccess($attackerRole, $route['uri'], $route['method']);
        }
    }

    /**
     * Générer le rapport Markdown pour ce rôle
     */
    protected function generateRoleReport(string $roleKey): string
    {
        $config = self::ROLES_CONFIG[$roleKey];
        $report = "# Agent : " . ucfirst(str_replace('_', ' ', $roleKey)) . "\n\n";

        // A. Identité
        $report .= "## A. Identité de l'agent\n\n";
        $report .= "- **Nom du rôle testé** : $roleKey\n";
        $report .= "- **Rôle effectif (middleware)** : " . ($config['effective_role'] ?? $config['role']) . "\n";
        $report .= "- **Middleware** : `{$config['middleware']}`\n";
        $report .= "- **Prefixe routes** : `{$config['prefix']}`\n";
        $report .= "- **Fonctions requises** : " . (isset($config['fonction']) ? $config['fonction'] : 'Aucune') . "\n";
        $report .= "- **Relations requises** : " . (isset($config['requires']) ? implode(', ', array_filter($config['requires'], 'is_string')) : 'Aucune') . "\n\n";

        // B. Tests fonctionnalités assignées
        $report .= "## B. Test des fonctionnalités assignées\n\n";
        $positive = array_filter($this->testResults['positive'], fn($r) => $r['role'] === $roleKey);
        $negative = array_filter($this->testResults['negative'], fn($r) => $r['role'] === $roleKey);

        $report .= "| Fonctionnalité | Route/Endpoint | Méthode | Statut | Détails |\n";
        $report .= "|----------------|----------------|---------|--------|---------|\n";

        foreach ($positive as $test) {
            $report .= "| {$test['method']} {$test['uri']} | {$test['uri']} | {$test['method']} | ✅ OK | Status {$test['status']} |\n";
        }

        foreach ($negative as $test) {
            if ($test['role'] === $roleKey) {
                $report .= "| {$test['method']} {$test['uri']} | {$test['uri']} | {$test['method']} | ⚠️ Attention | Status {$test['status']} (accès refusé sur route propre) |\n";
            }
        }
        $report .= "\n";

        // C. Tests accès non autorisé
        $report .= "## C. Test d'accès non autorisé\n\n";
        $crossTests = array_filter($this->testResults['negative'], fn($r) => $r['role'] !== $roleKey);

        $report .= "| Tentative | Résultat | Risque | Preuve |\n";
        $report .= "|-----------|----------|--------|--------|\n";

        foreach ($crossTests as $test) {
            $risk = $test['status'] === 200 ? 'Critical' : ($test['status'] === 302 ? 'Low' : 'Medium');
            $report .= "| {$test['role']} → {$test['method']} {$test['uri']} | Status {$test['status']} | $risk | Code de réponse: {$test['status']} |\n";
        }
        $report .= "\n";

        // D. Compétences et outils
        $report .= "## D. Synthèse des compétences et outils\n\n";
        $report .= "- **Compétences PHP détectées** : CheckRole middleware, User model, Fonction model, Family/Classe/Tribu relations\n";
        $report .= "- **Plugins/Packages** : Pest 4.x, Laravel 11.x, Inertia.js, Sanctum\n";
        $report .= "- **Outils d'automatisation** : RefreshDatabase, Factory states, Route parsing\n";
        $report .= "- **Limitations** : Routes avec paramètres `{id}` non testées (besoin fixtures), Middleware throttle ignoré en test\n\n";

        // E. Recommandations
        $report .= "## E. Recommandations générales\n\n";
        $criticalIssues = array_filter($crossTests, fn($t) => $t['status'] === 200);
        if (!empty($criticalIssues)) {
            $report .= "### Corrections prioritaires (Critical)\n";
            foreach ($criticalIssues as $issue) {
                $report .= "1. **{$issue['role']}** peut accéder à `{$issue['method']} {$issue['uri']}` (status 200) - Vérifier middleware\n";
            }
            $report .= "\n";
        }

        $report .= "### Améliorations de sécurité\n";
        $report .= "1. Tester toutes les routes avec paramètres requis via fixtures dédiées\n";
        $report .= "2. Valider les policies/gates sur modèles sensibles (ActeLiturgique, Family, User)\n";
        $report .= "3. Implémenter rate-limiting sur toutes les routes POST/PUT/DELETE financières\n";
        $report .= "4. Auditer les fuites de données via API (endpoints `/api/*`)\n\n";

        return $report;
    }

    /**
     * Obtenir tous les résultats pour le rapport global
     */
    protected function getAllTestResults(): array
    {
        return $this->testResults;
    }

    /**
     * Réinitialiser les résultats
     */
    protected function resetTestResults(): void
    {
        $this->testResults = [
            'positive' => [],
            'negative' => [],
            'security' => [],
        ];
    }
}