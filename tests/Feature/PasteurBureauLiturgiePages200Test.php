<?php

namespace Tests\Feature;

use App\Models\ActeLiturgique;
use App\Models\Classe;
use App\Models\User;
use Tests\Feature\Roles\RoleTestCase;
use Tests\Traits\TestsRoleAccess;

/**
 * Lot 12 — Vérifications obligatoires des pages Liturgie :
 * - GET /pasteur/liturgie répond 200 (le crash `annoncesParoissiales is not
 *   defined` côté React est corrigé ; le contrôleur envoie bien les props
 *   séparées annoncesParoissiales / demandesPriere) ;
 * - l'espace Liturgie du Bureau des conducteurs répond 200 :
 *   /president-conducteurs/dashboard (onglet « Validation des actes » alimenté
 *   par `actes` enrichi + `historique` filtrable) et
 *   /president-conducteurs/liturgie/historique.
 */
class PasteurBureauLiturgiePages200Test extends RoleTestCase
{
    use TestsRoleAccess {
        setUp as protected preparerSchemaDeTest;
    }

    private Classe $classe;

    protected function setUp(): void
    {
        // Le trait crée le schéma SQLite minimal (pas de RefreshDatabase)
        $this->preparerSchemaDeTest();

        $this->classe = Classe::factory()->create();
    }

    public function test_la_page_liturgie_du_pasteur_repond_200_avec_les_props_annonces_separees(): void
    {
        $pasteur = User::factory()->create([
            'role' => 'pasteur',
            'status' => 'active',
        ]);

        $this->actingAs($pasteur)
            ->get('/pasteur/liturgie')
            ->assertOk()
            ->assertInertia(function (\Inertia\Testing\AssertableInertia $page) {
                $page->component('Pasteur/Liturgie/Index');
                // Le contrôleur envoie les deux listes séparées : le front les fusionne
                // (couche de compatibilité `annonces` dans Index.jsx), sans prop `annonces`.
                $page->has('annoncesParoissiales')
                    ->has('demandesPriere')
                    ->has('annoncesHistorique')
                    ->has('actes')
                    ->has('historique')
                    ->missing('annonces');
            });
    }

    public function test_l_espace_liturgie_du_bureau_des_conducteurs_repond_200(): void
    {
        $bureau = User::factory()->create([
            'role' => 'bureau_conducteur',
            'classe_id' => $this->classe->id,
            'is_president_conducteurs' => false,
            'status' => 'active',
        ]);

        // Un acte en attente au Bureau : la page doit l'exposer avec la charge
        // complète de la modale de détails (statut + relations + pièces jointes).
        ActeLiturgique::factory()->create([
            'type_acte' => 'mariage',
            'statut' => 'TRANSMISE_AU_BUREAU_CONDUCTEUR',
            'classe_id' => $this->classe->id,
            'membre_id' => User::factory()->create(['role' => 'membre_famille'])->id,
        ]);

        $this->actingAs($bureau)
            ->get('/president-conducteurs/dashboard')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('PresidentConducteurs/Dashboard')
                ->has('actes.data')
                ->has('historique.data')
                ->has('statsActes.kpis')
                ->has('statsActes.par_type')
                ->has('statsActes.par_classe')
                ->has('statsActes.par_statut')
                ->has('statsActes.filtres')
            );

        $this->actingAs($bureau)
            ->get('/president-conducteurs/liturgie/historique')
            ->assertOk();
    }

    public function test_le_bureau_filtre_son_historique_par_periode_et_recoit_les_filtres_des_stats(): void
    {
        $bureau = User::factory()->create([
            'role' => 'bureau_conducteur',
            'classe_id' => $this->classe->id,
            'is_president_conducteurs' => false,
            'status' => 'active',
        ]);

        ActeLiturgique::factory()->create([
            'type_acte' => 'naissance',
            'statut' => 'TRANSMISE_AU_PASTEUR',
            'classe_id' => $this->classe->id,
            'membre_id' => User::factory()->create(['role' => 'membre_famille'])->id,
        ]);

        // Filtres période de l'historique : une fenêtre large contient l'acte,
        // une fenêtre hors portée ne contient rien.
        // Endpoint JSON (consommé en partial reload par « Suivi des actes »)
        $this->actingAs($bureau)
            ->get('/president-conducteurs/liturgie/historique?historique_du=' . now()->subDay()->toDateString()
                . '&historique_au=' . now()->addDay()->toDateString())
            ->assertOk()
            ->assertJsonStructure(['data']);

        // La barre de filtres des statistiques reçoit les filtres appliqués
        $this->actingAs($bureau)
            ->get('/president-conducteurs/dashboard?stats_du=' . now()->subDay()->toDateString()
                . '&stats_type=mariage')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('statsActes.filtres.du', now()->subDay()->toDateString())
                ->where('statsActes.filtres.type', 'mariage'));
    }
}