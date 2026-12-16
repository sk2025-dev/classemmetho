<?php

namespace Tests\Feature;

use App\Models\ActeLiturgique;
use App\Models\Classe;
use App\Models\User;
use Tests\Feature\Roles\RoleTestCase;
use Tests\Traits\TestsRoleAccess;

/**
 * Espace Membre de famille > Liturgie : page en LECTURE SEULE.
 *
 * Le membre voit un flux unifié « Mes actes » paginé côté serveur (5 par
 * page) limité aux actes qui le concernent (il les a créés ou sont faits
 * pour lui), prières et actions de grâce incluses, sans jamais voir les
 * annonces des autres membres. L'onglet « Mes annonces » ne liste que ses
 * propres annonces (auteur ou destinataire), prières et grâces exclues.
 */
class MembreFamilleLiturgieTest extends RoleTestCase
{
    use TestsRoleAccess {
        setUp as protected preparerSchemaDeTest;
    }

    private User $membre;
    private User $autreMembre;
    private Classe $classe;

    protected function setUp(): void
    {
        // Le trait crée le schéma SQLite minimal (pas de RefreshDatabase)
        $this->preparerSchemaDeTest();

        $this->classe = Classe::factory()->create();
        $this->membre = User::factory()->create([
            'role' => 'membre_famille',
            'classe_id' => $this->classe->id,
        ]);
        $this->autreMembre = User::factory()->create([
            'role' => 'membre_famille',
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
            'created_by' => $this->membre->id,
        ], $attributes));
    }

    public function test_le_membre_accede_a_sa_page_liturgie_en_lecture_seule(): void
    {
        $this->actingAs($this->membre)
            ->get('/membre-famille/liturgie')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('MembreFamille/Liturgie/Index')
                ->where('unifiedActes.per_page', 5)
                ->where('mesAnnonces.per_page', 5)
                // Les filtres « Mes annonces » sont renvoyés vides par défaut
                ->where('annoncesFilters.ann_q', '')
                ->where('annoncesFilters.ann_statut', '')
            );
    }

    public function test_le_flux_unifie_ne_contient_que_les_actes_du_membre(): void
    {
        $mariage = $this->acte(['type_acte' => 'mariage']);
        $priere = $this->acte([
            'type_acte' => 'priere',
            'est_annonce' => true,
            'created_by' => $this->autreMembre->id,
        ]);
        $grace = $this->acte(['type_acte' => 'grace']);

        // Exclus : annonce liturgique du membre, flash info du tiers, acte d'un autre membre
        $annonceLiturgique = $this->acte(['type_acte' => 'annonce_liturgique', 'est_annonce' => true]);
        $flashInfo = $this->acte(['type_acte' => 'annonce', 'est_annonce' => true, 'membre_id' => null, 'created_by' => $this->autreMembre->id]);
        $acteAutre = ActeLiturgique::factory()->create([
            'type_acte' => 'bapteme',
            'membre_id' => $this->autreMembre->id,
            'created_by' => $this->autreMembre->id,
        ]);

        $this->actingAs($this->membre)
            ->get('/membre-famille/liturgie')
            ->assertOk()
            ->assertInertia(function ($page) use ($mariage, $priere, $grace, $annonceLiturgique, $flashInfo, $acteAutre) {
                $page->component('MembreFamille/Liturgie/Index')
                    ->where('unifiedActes.total', 3);

                $ids = collect($page->toArray()['props']['unifiedActes']['data'])->pluck('id');
                $this->assertEqualsCanonicalizing([$mariage->id, $priere->id, $grace->id], $ids->all());
                $this->assertNotContains($annonceLiturgique->id, $ids);
                $this->assertNotContains($flashInfo->id, $ids);
                $this->assertNotContains($acteAutre->id, $ids);
            });
    }

    public function test_le_flux_unifie_est_pagine_cote_serveur_5_par_page(): void
    {
        foreach (range(1, 12) as $i) {
            $this->acte(['created_at' => now()->subDays(20 - $i)]);
        }
        $plusRecent = ActeLiturgique::query()->latest('created_at')->first();

        $this->actingAs($this->membre)
            ->get('/membre-famille/liturgie')
            ->assertInertia(fn ($page) => $page
                ->has('unifiedActes.data', 5)
                ->where('unifiedActes.total', 12)
                ->where('unifiedActes.per_page', 5)
                ->where('unifiedActes.last_page', 3)
                ->where('unifiedActes.data.0.id', $plusRecent->id)
            );

        $this->actingAs($this->membre)
            ->get('/membre-famille/liturgie?actes_page=3')
            ->assertInertia(fn ($page) => $page
                ->has('unifiedActes.data', 2)
                ->where('unifiedActes.current_page', 3)
            );
    }

    public function test_mes_annonces_ne_liste_que_les_annonces_du_membre(): void
    {
        // Destinataire : annonce écrite par un tiers pour le membre → visible
        $pourLeMembre = $this->acte(['type_acte' => 'generale', 'est_annonce' => true, 'created_by' => $this->autreMembre->id]);
        // Auteur : annonce écrite par le membre → visible
        $ecriteParLeMembre = $this->acte(['type_acte' => 'annonce', 'est_annonce' => true]);

        // Exclus : annonce d'un autre membre, prière du membre (suit dans « Mes actes »)
        $annonceAutre = ActeLiturgique::factory()->create([
            'type_acte' => 'generale',
            'est_annonce' => true,
            'membre_id' => $this->autreMembre->id,
            'created_by' => $this->autreMembre->id,
        ]);
        $priere = $this->acte(['type_acte' => 'priere', 'est_annonce' => true]);

        $this->actingAs($this->membre)
            ->get('/membre-famille/liturgie')
            ->assertOk()
            ->assertInertia(function ($page) use ($pourLeMembre, $ecriteParLeMembre, $annonceAutre, $priere) {
                $page->where('mesAnnonces.total', 2)
                    ->where('mesAnnonces.per_page', 5);

                $ids = collect($page->toArray()['props']['mesAnnonces']['data'])->pluck('id');
                $this->assertEqualsCanonicalizing([$pourLeMembre->id, $ecriteParLeMembre->id], $ids->all());
                $this->assertNotContains($annonceAutre->id, $ids);
                $this->assertNotContains($priere->id, $ids);
            });
    }

    public function test_mes_annonces_sont_paginees_cote_serveur_5_par_page(): void
    {
        foreach (range(1, 7) as $i) {
            $this->acte([
                'type_acte' => 'generale',
                'est_annonce' => true,
                'created_at' => now()->subDays(10 - $i),
            ]);
        }
        $plusRecente = ActeLiturgique::query()
            ->where('est_annonce', true)
            ->latest('created_at')
            ->first();

        $this->actingAs($this->membre)
            ->get('/membre-famille/liturgie')
            ->assertInertia(fn ($page) => $page
                ->has('mesAnnonces.data', 5)
                ->where('mesAnnonces.total', 7)
                ->where('mesAnnonces.per_page', 5)
                ->where('mesAnnonces.last_page', 2)
                ->where('mesAnnonces.data.0.id', $plusRecente->id)
            );

        $this->actingAs($this->membre)
            ->get('/membre-famille/liturgie?annonces_page=2')
            ->assertInertia(fn ($page) => $page
                ->has('mesAnnonces.data', 2)
                ->where('mesAnnonces.current_page', 2)
            );
    }

    public function test_le_filtre_statut_des_annonces_groupe_attente_publiee_archivee_refusee(): void
    {
        $publiee = $this->acte(['type_acte' => 'generale', 'est_annonce' => true, 'statut' => 'PUBLIEE']);
        $attendue = $this->acte(['type_acte' => 'generale', 'est_annonce' => true, 'statut' => 'SOUMISE']);
        $refusee = $this->acte(['type_acte' => 'generale', 'est_annonce' => true, 'statut' => 'REFUSEE_PAR_CONDUCTEUR']);
        $archivee = $this->acte(['type_acte' => 'generale', 'est_annonce' => true, 'statut' => 'ARCHIVEE']);

        // Un statut intermédiaire du circuit tombe dans le groupe « En attente »
        $this->acte(['type_acte' => 'generale', 'est_annonce' => true, 'statut' => 'EN_ATTENTE_CONDUCTEUR']);

        $this->actingAs($this->membre)
            ->get('/membre-famille/liturgie?ann_statut=publiee')
            ->assertInertia(fn ($page) => $page
                ->where('annoncesFilters.ann_statut', 'publiee')
                ->has('mesAnnonces.data', 1)
                ->where('mesAnnonces.data.0.id', $publiee->id)
            );

        // « En attente » regroupe SOUMISE et les statuts intermédiaires du circuit
        $this->actingAs($this->membre)
            ->get('/membre-famille/liturgie?ann_statut=attente')
            ->assertInertia(function ($page) use ($attendue) {
                $page->where('mesAnnonces.total', 2);
                $ids = collect($page->toArray()['props']['mesAnnonces']['data'])->pluck('id');
                $this->assertContains($attendue->id, $ids->all());
            });

        $this->actingAs($this->membre)
            ->get('/membre-famille/liturgie?ann_statut=refusee')
            ->assertInertia(fn ($page) => $page
                ->has('mesAnnonces.data', 1)
                ->where('mesAnnonces.data.0.id', $refusee->id)
            );

        $this->actingAs($this->membre)
            ->get('/membre-famille/liturgie?ann_statut=archivee')
            ->assertInertia(fn ($page) => $page
                ->has('mesAnnonces.data', 1)
                ->where('mesAnnonces.data.0.id', $archivee->id)
            );

        // Un statut inconnu est ignoré : tous les groupes remontent
        $this->actingAs($this->membre)
            ->get('/membre-famille/liturgie?ann_statut=invalide')
            ->assertInertia(fn ($page) => $page
                ->where('annoncesFilters.ann_statut', '')
                ->where('mesAnnonces.total', 5)
            );
    }

    public function test_la_recherche_texte_des_annonces_filtre_par_titre_contenu_ou_reference(): void
    {
        $concert = $this->acte([
            'type_acte' => 'generale',
            'est_annonce' => true,
            'details' => ['titre' => 'Concert de louange', 'contenu' => 'Venez nombreux'],
        ]);
        $this->acte([
            'type_acte' => 'generale',
            'est_annonce' => true,
            'details' => ['titre' => 'Repas de famille', 'contenu' => 'Salle paroissiale'],
        ]);

        $this->actingAs($this->membre)
            ->get('/membre-famille/liturgie?ann_q=louange')
            ->assertInertia(fn ($page) => $page
                ->where('annoncesFilters.ann_q', 'louange')
                ->has('mesAnnonces.data', 1)
                ->where('mesAnnonces.data.0.id', $concert->id)
            );

        // La recherche est insensible à la casse
        $this->actingAs($this->membre)
            ->get('/membre-famille/liturgie?ann_q=REPAS')
            ->assertInertia(fn ($page) => $page
                ->has('mesAnnonces.data', 1)
                ->where('mesAnnonces.total', 1)
            );
    }
}