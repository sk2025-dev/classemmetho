<?php

namespace Tests\Feature;

use App\Models\ActeLiturgique;
use App\Models\Classe;
use App\Models\Family;
use App\Models\User;
use Tests\Feature\Roles\RoleTestCase;
use Tests\Traits\TestsRoleAccess;

/**
 * Conducteur > Liturgie : flux unifiés paginés côté serveur des onglets
 * « À valider » (soumisesFlux), « Transmises » (transmisesFlux) et
 * « Mes demandes d'acte » (mesDemandesFlux).
 *
 * Contract :
 * - Fusion actes liturgiques ET demandes de prière des familles (family_id
 *   renseigné), en excluant STRICTEMENT les annonces paroissiales / Flash Info
 *   (type « annonce » sans family_id, ou type « annonce_liturgique »).
 * - 5 éléments par page, avec des paramètres de page distincts
 *   (soumises_page / transmises_page / mes_demandes_page) pour ne pas qu'un
 *   onglet écrase l'autre.
 * - Tri par dernière modification la plus récente (updated_at puis id).
 * - Filtres dédiés par onglet : {phase}_q, {phase}_type, {phase}_statut, {phase}_membre.
 * - « Mes demandes d'acte » : uniquement les actes et prières initiés par le
 *   conducteur connecté (created_by = conducteur), annonces strictement exclues.
 */
class ConducteurLiturgieFluxTest extends RoleTestCase
{
    use TestsRoleAccess {
        setUp as protected preparerSchemaDeTest;
    }

    private User $conducteur;
    private User $membre;
    private Classe $classe;
    private Family $famille;

    protected function setUp(): void
    {
        // Le trait crée le schéma SQLite minimal (pas de RefreshDatabase)
        $this->preparerSchemaDeTest();

        $this->classe = Classe::factory()->create();
        $this->famille = Family::factory()->create();
        $this->conducteur = User::factory()->create([
            'role' => 'conducteur',
            'classe_id' => $this->classe->id,
            'status' => 'active',
        ]);
        $this->membre = User::factory()->create([
            'role' => 'membre_famille',
            'classe_id' => $this->classe->id,
            'family_id' => $this->famille->id,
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

    /** Demande de prière créée par une famille (comme ResponsableFamille\AnnonceController). */
    private function priereFamille(array $attributes = []): ActeLiturgique
    {
        return $this->acte(array_merge([
            'type_acte' => 'priere',
            'est_annonce' => true,
            'statut' => 'SOUMISE',
            'family_id' => $this->famille->id,
            'created_by' => $this->membre->id,
        ], $attributes));
    }

    private function idsDans(\Inertia\Testing\AssertableInertia $page, string $propriete): array
    {
        return collect($page->toArray()['props'][$propriete]['data'])->pluck('id')->all();
    }

    public function test_les_deux_flux_sont_pagine_cote_serveur_5_par_page_avec_des_pages_distinctes(): void
    {
        // 12 actes « À valider » + 7 prières « Transmises » : si les paramètres
        // de page n'étaient pas distincts, un onglet écraserait l'offset de l'autre.
        foreach (range(1, 12) as $i) {
            $this->acte([
                'statut' => 'SOUMISE',
                'updated_at' => now()->subMinutes(60 - $i),
            ]);
        }
        foreach (range(1, 7) as $i) {
            $this->acte([
                'type_acte' => 'priere',
                'est_annonce' => true,
                'family_id' => $this->famille->id,
                'statut' => 'TRANSMISE_AU_BUREAU_CONDUCTEUR',
                'updated_at' => now()->subMinutes(30 - $i),
            ]);
        }

        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Conducteur/Liturgie/Index')
                ->has('soumisesFlux.data', 5)
                ->where('soumisesFlux.total', 12)
                ->where('soumisesFlux.per_page', 5)
                ->where('soumisesFlux.last_page', 3)
                ->has('transmisesFlux.data', 5)
                ->where('transmisesFlux.total', 7)
                ->where('transmisesFlux.per_page', 5)
                ->where('transmisesFlux.last_page', 2)
            );

        // Page 2 de « À valider » sans affecter « Transmises » (reste page 1, 5 éléments)
        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie?soumises_page=2')
            ->assertInertia(fn ($page) => $page
                ->where('soumisesFlux.current_page', 2)
                ->has('soumisesFlux.data', 5)
                ->where('transmisesFlux.current_page', 1)
                ->has('transmisesFlux.data', 5)
            );

        // Page 2 de « Transmises » sans affecter « À valider »
        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie?transmises_page=2')
            ->assertInertia(fn ($page) => $page
                ->where('transmisesFlux.current_page', 2)
                ->has('transmisesFlux.data', 2)
                ->where('soumisesFlux.current_page', 1)
                ->has('soumisesFlux.data', 5)
            );
    }

    public function test_le_flux_unifie_inclut_actes_et_prieres_mais_jamais_les_annonces(): void
    {
        $acteSoumis = $this->acte(['type_acte' => 'mariage', 'statut' => 'SOUMISE']);
        $priereSoumise = $this->priereFamille(['statut' => 'SOUMISE']);
        $acteTransmis = $this->acte(['type_acte' => 'naissance', 'statut' => 'TRANSMISE_AU_BUREAU_CONDUCTEUR']);
        $priereTransmise = $this->priereFamille(['type_acte' => 'grace', 'statut' => 'TRANSMISE_AU_PASTEUR']);

        // Exclus strictement : annonces paroissiales / Flash Info (family_id null)
        $flashInfo = $this->acte([
            'type_acte' => 'annonce',
            'est_annonce' => true,
            'membre_id' => null,
            'family_id' => null,
            'statut' => 'SOUMISE',
            'created_by' => $this->conducteur->id,
        ]);
        $annonceLiturgique = $this->acte(['type_acte' => 'annonce_liturgique', 'est_annonce' => true, 'statut' => 'SOUMISE']);
        // Exclu : demande de prière du conducteur lui-même (il ne se valide pas lui-même)
        $prierePropre = $this->acte([
            'type_acte' => 'priere',
            'est_annonce' => true,
            'family_id' => $this->famille->id,
            'statut' => 'TRANSMISE_AU_BUREAU_CONDUCTEUR',
            'created_by' => $this->conducteur->id,
        ]);
        // Exclu : acte déjà validé (hors des deux phases)
        $acteTraite = $this->acte(['type_acte' => 'mariage', 'statut' => 'VALIDEE']);

        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie')
            ->assertInertia(function (\Inertia\Testing\AssertableInertia $page) use (
                $acteSoumis, $priereSoumise, $acteTransmis, $priereTransmise,
                $flashInfo, $annonceLiturgique, $prierePropre, $acteTraite,
            ) {
                // « À valider » : actes + prières soumis
                $idsSoumises = $this->idsDans($page, 'soumisesFlux');
                $this->assertEqualsCanonicalizing([$acteSoumis->id, $priereSoumise->id], $idsSoumises);
                $this->assertNotContains($flashInfo->id, $idsSoumises);
                $this->assertNotContains($annonceLiturgique->id, $idsSoumises);
                $this->assertNotContains($acteTraite->id, $idsSoumises);

                // « Transmises » : actes + prières transmis, jamais les propres demandes
                $idsTransmises = $this->idsDans($page, 'transmisesFlux');
                $this->assertEqualsCanonicalizing([$acteTransmis->id, $priereTransmise->id], $idsTransmises);
                $this->assertNotContains($flashInfo->id, $idsTransmises);
                $this->assertNotContains($annonceLiturgique->id, $idsTransmises);
                $this->assertNotContains($prierePropre->id, $idsTransmises);
                $this->assertNotContains($acteSoumis->id, $idsTransmises);
            });
    }

    public function test_le_tri_est_par_derniere_modification_puis_identifiant(): void
    {
        $ancien = $this->acte(['statut' => 'SOUMISE', 'updated_at' => now()->subDays(5)]);
        $recent = $this->acte(['type_acte' => 'naissance', 'statut' => 'SOUMISE', 'updated_at' => now()->subDay()]);

        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie')
            ->assertInertia(fn ($page) => $page
                ->where('soumisesFlux.data.0.id', $recent->id)
                ->where('soumisesFlux.data.1.id', $ancien->id)
            );
    }

    public function test_les_filtres_sont_dedies_a_chaque_onglet(): void
    {
        $mariage = $this->acte(['type_acte' => 'mariage', 'statut' => 'SOUMISE']);
        $deces = $this->acte(['type_acte' => 'deces', 'statut' => 'SOUMISE']);
        $priereSoumise = $this->priereFamille(['statut' => 'SOUMISE']);
        $priereTransmise = $this->priereFamille(['type_acte' => 'grace', 'statut' => 'TRANSMISE_AU_BUREAU_CONDUCTEUR']);

        // Filtre type sur « À valider » : le mariage seul
        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie?soumises_type=mariage')
            ->assertInertia(fn ($page) => $page
                ->where('soumisesFilters.type', 'mariage')
                ->has('soumisesFlux.data', 1)
                ->where('soumisesFlux.data.0.id', $mariage->id)
            );

        // Filtre type sur « Transmises » : les prières uniquement
        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie?transmises_type=grace')
            ->assertInertia(fn ($page) => $page
                ->where('transmisesFilters.type', 'grace')
                ->has('transmisesFlux.data', 1)
                ->where('transmisesFlux.data.0.id', $priereTransmise->id)
            );

        // Filtre statut pertinent de l'onglet « À valider »
        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie?soumises_statut=EN_ATTENTE_CONDUCTEUR')
            ->assertInertia(fn ($page) => $page
                ->where('soumisesFilters.statut', 'EN_ATTENTE_CONDUCTEUR')
            );

        // Un statut hors périmètre de l'onglet est ignoré
        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie?soumises_statut=VALIDEE')
            ->assertInertia(fn ($page) => $page
                ->where('soumisesFilters.statut', '')
            );

        // Filtre membre
        $this->actingAs($this->conducteur)
            ->get("/conducteur/liturgie?soumises_membre={$this->membre->id}")
            ->assertInertia(fn ($page) => $page
                ->where('soumisesFilters.membre', $this->membre->id)
                ->where('soumisesFlux.total', 3)
            );

        // Recherche texte : référence, type, titre, contenu ou membre
        $recherchee = $this->acte([
            'type_acte' => 'naissance',
            'statut' => 'SOUMISE',
            'details' => ['titre' => 'Présentation Luc', 'contenu' => 'Action de grâce'],
        ]);

        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie?soumises_q=Luc')
            ->assertInertia(fn ($page) => $page
                ->where('soumisesFilters.q', 'Luc')
                ->has('soumisesFlux.data', 1)
                ->where('soumisesFlux.data.0.id', $recherchee->id)
            );

        // Une valeur de type inconnue est ignorée (aucun filtre appliqué)
        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie?soumises_type=inconnu')
            ->assertInertia(fn ($page) => $page
                ->where('soumisesFilters.type', '')
            );

        // Les filtres d'un onglet n'affectent pas l'autre
        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie?soumises_type=mariage')
            ->assertInertia(fn ($page) => $page
                ->where('transmisesFilters.type', '')
                ->has('transmisesFlux.data', 1)
                ->where('transmisesFlux.data.0.id', $priereTransmise->id)
            );

        // Le filtre membre n'existe que pour un identifiant positif
        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie?soumises_membre=-1')
            ->assertInertia(fn ($page) => $page
                ->where('soumisesFilters.membre', null)
            );
    }

    public function test_mes_demandes_flux_ne_contient_que_les_demandes_initiees_par_le_conducteur(): void
    {
        // Demandes PROPRES au conducteur : acte, dossier sacrement et sa propre prière
        $actePropre = $this->acte([
            'type_acte' => 'mariage',
            'statut' => 'TRANSMISE_AU_PASTEUR',
            'created_by' => $this->conducteur->id,
            'updated_at' => now()->subMinutes(2),
        ]);
        $sacrementPropre = $this->acte([
            'type_acte' => 'bapteme',
            'statut' => 'SOUMISE',
            'created_by' => $this->conducteur->id,
            'updated_at' => now()->subMinutes(3),
        ]);
        $prierePropre = $this->acte([
            'type_acte' => 'priere',
            'est_annonce' => true,
            'family_id' => $this->famille->id,
            'statut' => 'SOUMISE',
            'created_by' => $this->conducteur->id,
            'updated_at' => now()->subMinutes(4),
        ]);

        // Exclus strictement : demandes d'un membre et annonces / Flash Info
        // (même si l'annonce est créée par le conducteur lui-même)
        $acteAutrui = $this->acte(['type_acte' => 'naissance', 'statut' => 'SOUMISE']);
        $annoncePropre = $this->acte([
            'type_acte' => 'annonce',
            'est_annonce' => true,
            'membre_id' => null,
            'family_id' => null,
            'statut' => 'SOUMISE',
            'created_by' => $this->conducteur->id,
            'updated_at' => now()->subMinute(),
        ]);

        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie')
            ->assertInertia(function (\Inertia\Testing\AssertableInertia $page) use (
                $actePropre, $sacrementPropre, $prierePropre, $acteAutrui, $annoncePropre,
            ) {
                $ids = $this->idsDans($page, 'mesDemandesFlux');
                $this->assertEqualsCanonicalizing(
                    [$actePropre->id, $sacrementPropre->id, $prierePropre->id],
                    $ids,
                );
                $this->assertNotContains($acteAutrui->id, $ids);
                $this->assertNotContains($annoncePropre->id, $ids);
                // Tri par dernière modification décroissante
                $this->assertSame(
                    [$actePropre->id, $sacrementPropre->id, $prierePropre->id],
                    $ids,
                );

                $page->where('mesDemandesFlux.per_page', 5);
            });

        // Le paramètre mes_demandes_page est distinct des autres onglets
        foreach (range(1, 7) as $i) {
            $this->acte([
                'created_by' => $this->conducteur->id,
                'updated_at' => now()->subMinutes(20 - $i),
            ]);
        }
        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie?mes_demandes_page=2')
            ->assertInertia(fn ($page) => $page
                ->where('mesDemandesFlux.current_page', 2)
                ->where('mesDemandesFlux.total', 10)
                ->where('soumisesFlux.current_page', 1)
                ->where('transmisesFlux.current_page', 1)
            );

        // Filtre type dédié
        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie?mes_demandes_type=priere')
            ->assertInertia(fn ($page) => $page
                ->where('mesDemandesFilters.type', 'priere')
                ->where('mesDemandesFlux.total', 1)
                ->where('mesDemandesFlux.data.0.id', $prierePropre->id)
            );

        // Filtre statut : tout le cycle de vie est accepté…
        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie?mes_demandes_statut=VALIDEE')
            ->assertInertia(fn ($page) => $page
                ->where('mesDemandesFilters.statut', 'VALIDEE')
                ->where('mesDemandesFlux.total', 0)
            );
        // …mais un statut hors liste est ignoré
        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie?mes_demandes_statut=INCONNU')
            ->assertInertia(fn ($page) => $page
                ->where('mesDemandesFilters.statut', '')
            );

        // Filtre recherche texte dédié
        $this->acte([
            'type_acte' => 'deces',
            'statut' => 'CELEBRE',
            'created_by' => $this->conducteur->id,
            'details' => ['titre' => 'Obseques Marie'],
        ]);
        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie?mes_demandes_q=Obseques')
            ->assertInertia(fn ($page) => $page
                ->where('mesDemandesFilters.q', 'Obseques')
                ->has('mesDemandesFlux.data', 1)
            );
    }

    public function test_les_dossiers_sacrements_propres_restent_visibles_dans_a_valider(): void
    {
        // Le conducteur voit ses propres dossiers sacrements à valider
        $sacrementPropre = $this->acte([
            'type_acte' => 'bapteme',
            'statut' => 'SOUMISE',
            'created_by' => $this->conducteur->id,
        ]);
        // Mais pas ses demandes de prière
        $prierePropre = $this->acte([
            'type_acte' => 'priere',
            'est_annonce' => true,
            'family_id' => $this->famille->id,
            'statut' => 'SOUMISE',
            'created_by' => $this->conducteur->id,
        ]);

        $this->actingAs($this->conducteur)
            ->get('/conducteur/liturgie')
            ->assertInertia(function (\Inertia\Testing\AssertableInertia $page) use ($sacrementPropre, $prierePropre) {
                $ids = $this->idsDans($page, 'soumisesFlux');
                $this->assertContains($sacrementPropre->id, $ids);
                $this->assertNotContains($prierePropre->id, $ids);
            });
    }
}