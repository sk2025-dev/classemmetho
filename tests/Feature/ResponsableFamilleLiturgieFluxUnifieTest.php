<?php

namespace Tests\Feature;

use App\Models\ActeLiturgique;
use App\Models\Classe;
use App\Models\User;
use Tests\Feature\Roles\RoleTestCase;
use Tests\Traits\TestsRoleAccess;

/**
 * Espace Responsable de famille > Liturgie > onglet « Mes actes » :
 * un flux unique, paginé côté serveur (5 par page, triés par dernière mise à
 * jour décroissante avec l'identifiant en départage), qui réunit actes
 * liturgiques, dossiers sacrements et demandes de prière familiales, sans
 * jamais inclure les annonces paroissiales / flash info.
 */
class ResponsableFamilleLiturgieFluxUnifieTest extends RoleTestCase
{
    use TestsRoleAccess {
        setUp as protected preparerSchemaDeTest;
    }

    private User $responsable;
    private User $membre;
    private Classe $classe;

    protected function setUp(): void
    {
        // Le trait crée le schéma SQLite minimal (pas de RefreshDatabase)
        $this->preparerSchemaDeTest();

        $this->classe = Classe::factory()->create();
        $this->responsable = $this->createUserForRole('responsable_famille', ['classe_id' => $this->classe->id]);
        $this->membre = User::factory()->create([
            'role' => 'membre_famille',
            'family_id' => $this->responsable->family_id,
            'classe_id' => $this->classe->id,
        ]);
    }

    private function acte(array $attributes = []): ActeLiturgique
    {
        return ActeLiturgique::factory()->create(array_merge([
            'type_acte' => 'mariage',
            'statut' => 'SOUMISE',
            'membre_id' => $this->membre->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsable->id,
        ], $attributes));
    }

    public function test_le_flux_reunit_actes_sacrements_et_prieres_mais_exclut_les_annonces(): void
    {
        $mariage = $this->acte(['type_acte' => 'mariage']);
        $sacrement = $this->acte([
            'type_acte' => 'bapteme',
            'family_id' => $this->responsable->family_id,
            'created_by' => User::factory()->create(['role' => 'conducteur'])->id,
        ]);
        $priere = $this->acte([
            'type_acte' => 'priere',
            'est_annonce' => true,
            'family_id' => $this->responsable->family_id,
        ]);

        // Exclus : flash info du responsable, annonce paroissiale, acte d'une autre famille
        $flashInfo = $this->acte(['type_acte' => 'annonce', 'est_annonce' => true, 'family_id' => null, 'membre_id' => null]);
        $annonceLiturgique = $this->acte(['type_acte' => 'annonce_liturgique', 'est_annonce' => true, 'membre_id' => null]);
        $autreFamille = ActeLiturgique::factory()->create(['type_acte' => 'deces']);

        $this->actingAs($this->responsable)
            ->get('/responsable-famille/liturgie')
            ->assertOk()
            ->assertInertia(function ($page) use ($mariage, $sacrement, $priere, $flashInfo, $annonceLiturgique, $autreFamille) {
                $page->component('ResponsableFamille/Liturgie/Index')
                    ->where('unifiedActes.total', 3)
                    ->where('actesStats.total', 3)
                    // « Mes annonces » : paginator 5/page — les 2 annonces du responsable
                    // (flash info + annonce liturgique), la prière familiale exclue.
                    ->where('flashAnnonces.per_page', 5)
                    ->where('flashAnnonces.total', 2);

                $ids = collect($page->toArray()['props']['unifiedActes']['data'])->pluck('id');
                $this->assertEqualsCanonicalizing([$mariage->id, $sacrement->id, $priere->id], $ids->all());
                $this->assertNotContains($annonceLiturgique->id, $ids);
                $this->assertNotContains($autreFamille->id, $ids);

                $annonces = collect($page->toArray()['props']['flashAnnonces']['data'])->pluck('id');
                $this->assertEqualsCanonicalizing([$flashInfo->id, $annonceLiturgique->id], $annonces->all());
                $this->assertNotContains($priere->id, $annonces);
            });
    }

    public function test_mes_annonces_sont_paginees_et_filtrees_cote_serveur(): void
    {
        // 7 annonces du responsable (5/page → 2 pages), plus une prière familiale exclue
        foreach (range(1, 7) as $i) {
            $this->acte([
                'type_acte' => 'generale',
                'est_annonce' => true,
                'created_at' => now()->subDays(10 - $i),
            ]);
        }
        $this->acte(['type_acte' => 'priere', 'est_annonce' => true, 'family_id' => $this->responsable->family_id]);

        // La prière familiale (family_id renseigné) est exclue : seule la plus
        // récente des 7 annonces paroissiales compte.
        $plusRecente = ActeLiturgique::query()
            ->whereNull('family_id')
            ->latest('created_at')
            ->first();

        $this->actingAs($this->responsable)
            ->get('/responsable-famille/liturgie')
            ->assertInertia(fn ($page) => $page
                ->has('flashAnnonces.data', 5)
                ->where('flashAnnonces.total', 7)
                ->where('flashAnnonces.per_page', 5)
                ->where('flashAnnonces.data.0.id', $plusRecente->id)
                // Filtres dédiés vides par défaut
                ->where('annoncesFilters.ann_q', '')
                ->where('annoncesFilters.ann_statut', '')
            );

        $this->actingAs($this->responsable)
            ->get('/responsable-famille/liturgie?annonces_page=2')
            ->assertInertia(fn ($page) => $page
                ->has('flashAnnonces.data', 2)
                ->where('flashAnnonces.current_page', 2)
            );

        // Filtre statut regroupé « publiee »
        $publiee = $this->acte(['type_acte' => 'generale', 'est_annonce' => true, 'statut' => 'PUBLIEE']);
        $this->actingAs($this->responsable)
            ->get('/responsable-famille/liturgie?ann_statut=publiee')
            ->assertInertia(fn ($page) => $page
                ->where('annoncesFilters.ann_statut', 'publiee')
                ->has('flashAnnonces.data', 1)
                ->where('flashAnnonces.data.0.id', $publiee->id)
            );

        // Recherche texte sur le titre
        $concert = $this->acte([
            'type_acte' => 'generale',
            'est_annonce' => true,
            'details' => ['titre' => 'Concert de louange', 'contenu' => 'Venez nombreux'],
        ]);
        $this->actingAs($this->responsable)
            ->get('/responsable-famille/liturgie?ann_q=louange')
            ->assertInertia(fn ($page) => $page
                ->where('annoncesFilters.ann_q', 'louange')
                ->has('flashAnnonces.data', 1)
                ->where('flashAnnonces.data.0.id', $concert->id)
            );
    }

    public function test_pagination_serveur_de_5_actes_par_page(): void
    {
        foreach (range(1, 12) as $i) {
            $this->acte(['created_at' => now()->subDays(20 - $i)]);
        }
        $plusRecent = ActeLiturgique::query()->latest('created_at')->first();

        $this->actingAs($this->responsable)
            ->get('/responsable-famille/liturgie')
            ->assertInertia(fn ($page) => $page
                ->has('unifiedActes.data', 5)
                ->where('unifiedActes.total', 12)
                ->where('unifiedActes.per_page', 5)
                ->where('unifiedActes.last_page', 3)
                ->where('unifiedActes.data.0.id', $plusRecent->id)
            );

        $this->actingAs($this->responsable)
            ->get('/responsable-famille/liturgie?actes_page=3')
            ->assertInertia(fn ($page) => $page
                ->has('unifiedActes.data', 2)
                ->where('unifiedActes.current_page', 3)
            );
    }

    public function test_le_flux_est_trie_par_mise_a_jour_decroissante_avec_id_en_departage(): void
    {
        $maintenant = now();

        // Deux actes avec la même mise à jour : l'identifiant le plus élevé passe premier.
        $tie1 = $this->acte(['type_acte' => 'deces']);
        $tie2 = $this->acte(['type_acte' => 'confirmation']);
        $tie1->forceFill(['updated_at' => $maintenant])->save();
        $tie2->forceFill(['updated_at' => $maintenant])->save();

        // Ancien par sa création mais tout juste mis à jour : il doit passer premier.
        $rafraichi = $this->acte(['created_at' => now()->subDays(10)]);
        $rafraichi->forceFill(['updated_at' => $maintenant->copy()->addSeconds(10)])->save();

        // Créé récemment mais modifié avant : il doit passer après.
        $recentMaisFige = $this->acte(['created_at' => now()]);
        $recentMaisFige->forceFill(['updated_at' => $maintenant->copy()->subDay()])->save();

        $ids = collect($this->actingAs($this->responsable)
            ->get('/responsable-famille/liturgie')
            ->viewData('page')['props']['unifiedActes']['data'])
            ->pluck('id')
            ->all();

        $this->assertSame($rafraichi->id, $ids[0], 'L\'acte le plus récemment mis à jour ouvre le flux.');
        $this->assertGreaterThan(0, array_search($recentMaisFige->id, $ids), 'Un acte figé depuis plus longtemps passe plus bas.');
        $this->assertLessThan(
            array_search($tie1->id, $ids),
            array_search($tie2->id, $ids),
            'À mise à jour égale, l\'identifiant le plus élevé passe avant.'
        );
    }

    public function test_les_filtres_sont_appliques_cote_serveur_et_les_kpi_restent_globaux(): void
    {
        $autreMembre = User::factory()->create([
            'role' => 'membre_famille',
            'family_id' => $this->responsable->family_id,
            'classe_id' => $this->classe->id,
        ]);

        $bapteme = $this->acte(['type_acte' => 'bapteme']);
        $combine = $this->acte(['type_acte' => 'bapteme_premiere_communion']);
        $refuse = $this->acte(['type_acte' => 'mariage', 'statut' => 'REFUSEE_PAR_PASTEUR', 'membre_id' => $autreMembre->id]);
        $this->acte(['type_acte' => 'naissance', 'statut' => 'VALIDEE', 'reference' => 'NAIS-ZX42']);

        $props = fn (string $url) => $this->actingAs($this->responsable)->get($url)->assertOk()
            ->viewData('page')['props'];

        // Type « Baptême » inclusif du dossier combiné
        $parType = $props('/responsable-famille/liturgie?filtre_type=bapteme');
        $this->assertEqualsCanonicalizing(
            [$bapteme->id, $combine->id],
            collect($parType['unifiedActes']['data'])->pluck('id')->all()
        );
        $this->assertSame('bapteme', $parType['filters']['type']);

        // Statut (catégorie KPI) + membre
        $parStatut = $props('/responsable-famille/liturgie?statut=echec');
        $this->assertSame([$refuse->id], collect($parStatut['unifiedActes']['data'])->pluck('id')->all());

        $parMembre = $props("/responsable-famille/liturgie?membre={$autreMembre->id}");
        $this->assertSame([$refuse->id], collect($parMembre['unifiedActes']['data'])->pluck('id')->all());

        // Recherche par référence
        $parRecherche = $props('/responsable-famille/liturgie?q=ZX42');
        $this->assertSame(1, $parRecherche['unifiedActes']['total']);

        // Les KPI portent sur tous les actes de la famille, quels que soient les filtres
        $this->assertSame(['en_cours' => 2, 'succes' => 1, 'echec' => 1, 'total' => 4], $parType['actesStats']);
        $this->assertSame(1, $parType['actesParMembre'][$autreMembre->id]);

        // Valeurs inconnues ou membre hors famille : ignorées
        $intrus = User::factory()->create();
        $ignores = $props("/responsable-famille/liturgie?filtre_type=annonce&statut=nimporte&membre={$intrus->id}");
        $this->assertSame(4, $ignores['unifiedActes']['total']);
        $this->assertSame(['type' => '', 'statut' => '', 'membre' => null, 'q' => ''], $ignores['filters']);
    }

    public function test_la_page_de_selection_bloque_les_types_ayant_une_demande_en_cours(): void
    {
        $this->acte(['type_acte' => 'mariage', 'statut' => 'EN_ATTENTE_CONDUCTEUR']);
        $this->acte(['type_acte' => 'deces', 'statut' => 'VALIDEE']);
        $this->acte(['type_acte' => 'priere', 'est_annonce' => true, 'family_id' => $this->responsable->family_id]);

        $this->actingAs($this->responsable)
            ->get('/responsable-famille/liturgie/nouvelle')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('ResponsableFamille/Liturgie/Selection')
                ->where('actesEnCours', ['mariage'])
            );
    }

    /**
     * Soumission d'une « présentation d'enfant » (type naissance) avec des noms
     * composés : espaces, accents, apostrophes, tirets, « et » — aucun de ces
     * cas légitimes ne doit être rejeté par la validation des noms.
     */
    private function soumettrePresentationsEnfant(array $details): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->responsable)->postJson('/responsable-famille/liturgie', [
            'type_acte' => 'naissance',
            'membre_id' => $this->membre->id,
            'classe_id' => $this->classe->id,
            'date_souhaitee' => now()->addDays(15)->toDateString(),
            'details' => $details,
        ]);
    }

    public function test_la_soumission_d_un_enfant_avec_des_noms_composes_est_acceptee(): void
    {
        $reponse = $this->soumettrePresentationsEnfant([
            'nom_enfant' => 'Kouassi Åwé Blossacé',
            'date_naissance' => '2020-05-10',
            'nom_pere' => "N'Guessan-Koffi",
            'nom_mere' => 'Yao Aya',
            'parents' => 'Kouassi Jean et Yao Aya',
            'heure_culte' => '07h30',
        ]);

        $reponse->assertOk()->assertJson(['success' => true]);

        $acte = ActeLiturgique::query()->where('type_acte', 'naissance')->latest('id')->firstOrFail();
        $this->assertSame('Kouassi Jean et Yao Aya', $acte->details['parents']);
        $this->assertSame("N'Guessan-Koffi", $acte->details['nom_pere']);
        $this->assertSame('07h30', $acte->details['heure_culte']);
    }

    public function test_un_nom_invalide_avec_des_chiffres_est_rejete(): void
    {
        $this->soumettrePresentationsEnfant([
            'nom_enfant' => 'Enfant 2020',
            'date_naissance' => '2020-05-10',
            'parents' => 'Kouassi Jean et Yao Aya',
        ])->assertStatus(422)->assertJsonValidationErrors('details.nom_enfant');

        // Contre-épreuve : le même dossier avec un nom valide passe.
        $this->soumettrePresentationsEnfant([
            'nom_enfant' => 'Kouassi Blossace',
            'date_naissance' => '2020-05-10',
            'parents' => 'Kouassi Jean et Yao Aya',
        ])->assertOk()->assertJson(['success' => true]);
    }

    public function test_l_heure_du_culte_autre_exige_une_heure_libre_puis_est_persistee(): void
    {
        $details = [
            'nom_enfant' => 'Kouassi Blossace',
            'date_naissance' => '2020-05-10',
            'parents' => 'Kouassi Jean et Yao Aya',
            'heure_culte' => 'Autre',
        ];

        // « Autre » sans heure précise : erreur explicite sur details.heure_culte_libre
        $this->soumettrePresentationsEnfant($details)
            ->assertStatus(422)
            ->assertJsonValidationErrors('details.heure_culte_libre');

        // Format invalide (le champ est désormais un <input type="time"> → HH:MM)
        foreach (['25:00', 'abc', '11h00'] as $horaireInvalide) {
            $this->soumettrePresentationsEnfant($details + ['heure_culte_libre' => $horaireInvalide])
                ->assertStatus(422)
                ->assertJsonValidationErrors('details.heure_culte_libre');
        }

        // « Autre » avec une heure au format HH:MM : accepté et persisté
        $this->soumettrePresentationsEnfant($details + ['heure_culte_libre' => '11:00'])
            ->assertOk()
            ->assertJson(['success' => true]);

        $acte = ActeLiturgique::query()->where('type_acte', 'naissance')->latest('id')->firstOrFail();
        $this->assertSame('Autre', $acte->details['heure_culte']);
        $this->assertSame('11:00', $acte->details['heure_culte_libre']);
    }

    /**
     * Formulaire « Demandes de prière / Action de grâce » : quand le motif
     * « Autre(s) bienfait(s) » ou « Autre(s) problème(s) » est choisi, la
     * précision saisie est obligatoire, enregistrée dans details et la date
     * du culte peut être future.
     */
    private function soumettrePriere(array $payload): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->responsable)->postJson('/responsable-famille/annonces', array_merge([
            'type_acte' => 'grace',
            'membre_id' => $this->membre->id,
            'message' => 'Prière pour ma famille',
        ], $payload));
    }

    public function test_la_precision_du_motif_autre_est_obligatoire_puis_est_persistee(): void
    {
        // « Autre(s) bienfait(s) » sans précision : refusé avec un message explicite
        $this->soumettrePriere(['motif' => 'autres_bienfaits'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['motif_autre' => 'Veuillez préciser le motif sélectionné (« Autre »).']);

        // « Autre(s) problème(s) » sans précision : idem
        $this->soumettrePriere(['type_acte' => 'priere', 'motif' => 'autre_probleme'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('motif_autre');

        // Motif « Autre » avec précision : accepté, motif_autre persisté dans details
        $this->soumettrePriere([
            'motif' => 'autres_bienfaits',
            'motif_autre' => '  Guérison de ma mère  ',
            'date_annonce' => now()->addDays(30)->toDateString(),
        ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $acte = ActeLiturgique::query()->where('type_acte', 'grace')->latest('id')->firstOrFail();
        $this->assertSame('autres_bienfaits', $acte->details['motif']);
        $this->assertSame('Guérison de ma mère', $acte->details['motif_autre'], 'La précision est persistée et taillée.');

        // Date du culte future acceptée (min = aujourd'hui, pas de plafond)
        $this->assertSame(
            now()->addDays(30)->toDateString(),
            $acte->date_souhaitee?->toDateString()
        );

        // Motif ordinaire : motif_autre reste facultatif
        $this->soumettrePriere(['motif' => 'action_de_grace'])
            ->assertOk()
            ->assertJson(['success' => true]);
        $acteOrdinaire = ActeLiturgique::query()->where('type_acte', 'grace')->latest('id')->firstOrFail();
        $this->assertNull($acteOrdinaire->details['motif_autre']);
    }

    public function test_le_filtre_priere_ne_rend_que_les_demandes_de_priere(): void
    {
        $priere = $this->acte(['type_acte' => 'priere', 'est_annonce' => true, 'family_id' => $this->responsable->family_id]);
        $grace = $this->acte(['type_acte' => 'grace', 'est_annonce' => true, 'family_id' => $this->responsable->family_id]);
        $this->acte(['type_acte' => 'mariage']);

        $props = $this->actingAs($this->responsable)
            ->get('/responsable-famille/liturgie?filtre_type=priere')
            ->assertOk()
            ->viewData('page')['props'];

        $this->assertSame([$priere->id], collect($props['unifiedActes']['data'])->pluck('id')->all());
        $this->assertSame('priere', $props['filters']['type']);
        $this->assertNotContains($grace->id, collect($props['unifiedActes']['data'])->pluck('id')->all());
    }
}
