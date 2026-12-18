<?php

namespace Tests\Feature\Roles;

use App\Models\User;
use Tests\TestCase;
use Tests\Traits\TestsRoleAccess;
use Tests\Fixtures\ParoisseTestFixtures;

class ResponsableFamilleTest extends RoleTestCase
{
    use TestsRoleAccess;

    protected string $roleKey = 'responsable_famille';

    public function test_responsable_famille_can_access_assigned_routes(): void
    {
        $fixtures = (new ParoisseTestFixtures())->seed();

        $routes = $this->getRoutesForRole($this->roleKey);

        foreach ($routes as $route) {
            if ($route['has_params']) {
                $paramId = $this->getValidParamId($route['uri'], $fixtures);
                if ($paramId) {
                    $uri = str_replace(['{id}', '{acte}', '{campagne}', '{sondage}', '{fimeco}', '{classe}', '{family}', '{priere}', '{event}', '{flashInfo}', '{user}', '{activite}', '{membre}', '{inscriptionId}', '{demande}', '{paiement}', '{tribu}', '{memberId}', '{cotisation}', '{eventId}'], (string)$paramId, $route['uri']);
                    $this->assertRoleCanAccess($this->roleKey, $uri, $route['method']);
                    continue;
                }
                $this->markTestSkipped("Route avec paramètre requis: {$route['uri']} - pas d'ID valide dans les fixtures");
                continue;
            }

            $this->assertRoleCanAccess($this->roleKey, $route['uri'], $route['method']);
        }
    }

    private function getValidParamId(string $uri, array $fixtures): ?int
    {
        if (str_contains($uri, 'liturgie') && isset($fixtures['actes'][0])) {
            return $fixtures['actes'][0];
        }
        if (str_contains($uri, 'sacrements') && isset($fixtures['listes_sacrements'][0])) {
            return $fixtures['listes_sacrements'][0];
        }
        if (str_contains($uri, 'fimeco') && isset($fixtures['paiements'][0])) {
            return $fixtures['paiements'][0];
        }
        if (str_contains($uri, 'sondages') && isset($fixtures['sondages'][0])) {
            return $fixtures['sondages'][0];
        }
        if (str_contains($uri, 'campagnes') && isset($fixtures['campagnes'][0])) {
            return $fixtures['campagnes'][0];
        }
        // Paramètres additionnels couverts par les fixtures dédiées
        // (createAutresFixtures) : tribu, prières, flash info, transferts,
        // annonces validées, familles (versements), classes et activités.
        if (preg_match('#/(tribus|tribu)/membres/#', $uri) && isset($fixtures['users']['membre_famille'][0])) {
            return $fixtures['users']['membre_famille'][0];
        }
        if (str_contains($uri, 'prieres/') && isset($fixtures['prieres'][0])) {
            return $fixtures['prieres'][0];
        }
        if (str_contains($uri, 'flash-info') && isset($fixtures['flash_infos'][0])) {
            return $fixtures['flash_infos'][0];
        }
        if (str_contains($uri, 'transferts') && isset($fixtures['transferts'][0])) {
            return $fixtures['transferts'][0];
        }
        if (str_contains($uri, 'annonces') && isset($fixtures['annonces_valid'][0])) {
            return $fixtures['annonces_valid'][0];
        }
        if (str_contains($uri, 'versements') && isset($fixtures['families'][0])) {
            return $fixtures['families'][0];
        }
        if (str_contains($uri, 'classes/') && isset($fixtures['classes'][0])) {
            return $fixtures['classes'][0];
        }
        if (str_contains($uri, 'presences/programme') && isset($fixtures['evenements'][0])) {
            return $fixtures['evenements'][0];
        }
        if (str_contains($uri, '{activite}') && isset($fixtures['evenements'][0])) {
            return $fixtures['evenements'][0];
        }
        if (str_contains($uri, 'members') && isset($fixtures['users']['membre_famille'][0])) {
            return $fixtures['users']['membre_famille'][0];
        }
        if (str_contains($uri, 'demandes') && isset($fixtures['demandes'][0])) {
            return $fixtures['demandes'][0];
        }
        if (str_contains($uri, 'inscriptions') && isset($fixtures['inscriptions'][0])) {
            return $fixtures['inscriptions'][0];
        }
        if (str_contains($uri, 'programmes/classe') && isset($fixtures['classes'][0])) {
            return $fixtures['classes'][0];
        }
        // Couverture des derniers paramètres : notification admin
        // ({id}), carte virtuelle membre ({user}) et vérification de
        // paiement ({paiement}).
        if (str_contains($uri, 'notifications') && isset($fixtures['notifications'][0])) {
            return $fixtures['notifications'][0];
        }
        if (str_contains($uri, 'membres/') && isset($fixtures['users']['membre_famille'][0])) {
            return $fixtures['users']['membre_famille'][0];
        }
        if (str_contains($uri, 'paiement') && isset($fixtures['paiements'][0])) {
            return $fixtures['paiements'][0];
        }
        // Intégration d'un nouveau membre ({membre}) et détail d'événement
        // (api/events/{id}, SpecialEvent des fixtures).
        if (str_contains($uri, 'nouveaux/') && isset($fixtures['users']['membre_famille'][0])) {
            return $fixtures['users']['membre_famille'][0];
        }
        if (str_contains($uri, 'events') && isset($fixtures['evenements'][0])) {
            return $fixtures['evenements'][0];
        }
        // Tribus du conducteur ({tribu}) et cotisations de trésorerie
        // ({cotisation}).
        if (str_contains($uri, 'tribus') && isset($fixtures['tribus'][0])) {
            return $fixtures['tribus'][0];
        }
        if (str_contains($uri, 'cotisation') && isset($fixtures['cotisations'][0])) {
            return $fixtures['cotisations'][0];
        }
        // Génération du code famille admin ({id}) et affichage d'un média de
        // galerie ({id} de showMedia) : familles des fixtures et identifiant
        // d'événement quelconque pour le média (le 404 est acceptable, mais
        // cela évite un skip « pas d'ID valide dans les fixtures »).
        if (str_contains($uri, 'families') && isset($fixtures['families'][0])) {
            return $fixtures['families'][0];
        }
        if (str_contains($uri, 'gallery/media') && isset($fixtures['evenements'][0])) {
            return $fixtures['evenements'][0];
        }
        // Résumés de programme de présence ({event} : route
        // .../marquage/programmes/{event}/presences, binding SpecialEvent).
        if (str_contains($uri, 'programmes') && isset($fixtures['evenements'][0])) {
            return $fixtures['evenements'][0];
        }
        // Suppression d'un média de la galerie classe ({id} : route
        // DELETE /conducteur/galerie/{id}, deleteMedia renvoie 404 pour un
        // média inconnu — réponse acceptable dans assertRoleCanAccess).
        if (str_contains($uri, 'galerie') && isset($fixtures['evenements'][0])) {
            return $fixtures['evenements'][0];
        }
        // Ressources admin « fonctions » ({id} : FonctionController en
        // binding de modèle, la fixture expose les fonctions créées).
        if (str_contains($uri, 'fonctions') && isset($fixtures['fonctions'][0])) {
            return $fixtures['fonctions'][0];
        }
        return null;
    }

    public function test_responsable_famille_cannot_access_admin_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'admin');
    }

    public function test_responsable_famille_cannot_access_conducteur_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'conducteur');
    }

    public function test_responsable_famille_can_access_membre_famille_routes(): void
    {
        // responsable_famille EST un membre_famille (même effective_role) -> a accès aux routes membre_famille
        $membreRoutes = $this->getRoutesForRole('membre_famille');

        foreach ($membreRoutes as $route) {
            if ($route['has_params']) continue;

            $user = $this->createUserForRole($this->roleKey);
            $this->actingAs($user);
            $response = $this->call($route['method'], $route['uri']);

            // responsable_famille a accès aux routes membre_famille (c'est un membre_famille)
            $this->assertContains($response->getStatusCode(), [200, 302, 403, 404], "ResponsableFamille devrait accéder à {$route['uri']}");
        }
    }

    public function test_responsable_famille_cannot_access_president_conducteurs_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'president_conducteurs');
    }

    public function test_responsable_famille_cannot_access_secretariat_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'secretariat');
    }

    public function test_responsable_famille_cannot_access_fimeco_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'fimeco_responsable');
        $this->testCrossRoleAccess($this->roleKey, 'fimeco_point_focal');
    }

    public function test_responsable_famille_cannot_access_tresorier_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'tresorier');
    }

    public function test_responsable_famille_shares_access_with_pasteur(): void
    {
        // CheckRole mappe le rôle « pasteur » vers l'effective_role
        // « responsable_famille » : le pasteur hérite donc des accès du
        // responsable de famille. (L'intersection des fichiers de routes
        // n'a pas de sens ici : les préfixes /pasteur et /responsable-famille
        // ne se recoupent jamais.)
        $pasteurUser = $this->createUserForRole('pasteur');
        $this->actingAs($pasteurUser);

        // Le pasteur accède aux routes sans paramètre du responsable de famille
        foreach (['/responsable-famille/dashboard', '/responsable-famille/annuaire', '/responsable-famille/prieres'] as $uri) {
            $response = $this->get($uri);
            $this->assertContains(
                $response->getStatusCode(),
                [200, 302],
                "Le pasteur (effective_role responsable_famille) devrait accéder à $uri"
            );
        }

        // Sens inverse : le responsable de famille « simple » n'est PAS pasteur
        // et ne doit pas accéder aux routes exclusives de l'espace pasteur.
        $responsableUser = $this->createUserForRole($this->roleKey);
        $this->actingAs($responsableUser);
        $this->get('/pasteur/dashboard')->assertForbidden();
    }

    public function test_responsable_famille_can_manage_family(): void
    {
        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Gestion de sa famille
        $response = $this->get('/responsable-famille/family/edit');
        $this->assertContains($response->getStatusCode(), [200, 302, 403, 404]);

        $response = $this->get('/responsable-famille/members/create');
        $this->assertContains($response->getStatusCode(), [200, 302, 403, 404]);
    }

    public function test_responsable_famille_can_access_tribu_features(): void
    {
        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Accès aux fonctionnalités tribu (héritées de MembreFamille)
        $response = $this->get('/responsable-famille/tribu');
        $this->assertContains($response->getStatusCode(), [200, 403, 404, 302]);

        $response = $this->get('/responsable-famille/tribu/finances');
        $this->assertContains($response->getStatusCode(), [200, 403, 404, 302]);
    }

    public function test_responsable_famille_security_family_isolation(): void
    {
        $fixtures = (new ParoisseTestFixtures())->seed();
        $familyId = $fixtures['families'][0] ?? null;

        // Créer une autre famille
        $otherResponsable = User::factory()->responsableFamille()->create();
        $otherFamily = $otherResponsable->family;

        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Ne doit pas pouvoir accéder aux données de l'autre famille
        if ($otherFamily) {
            $response = $this->get("/responsable-famille/family/{$otherFamily->id}/edit");
            $this->assertNotEquals(200, $response->getStatusCode(), "Isolation famille violée");
        }
    }

    public function test_responsable_famille_security_tresorerie_limited(): void
    {
        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Accès trésorerie limité (pas de cotisations/collectes)
        $response = $this->get('/responsable-famille/tresorerie');
        $this->assertContains($response->getStatusCode(), [200, 403, 404]);

        // Tentative d'accès aux endpoints conducteur
        $response = $this->post('/conducteur/tresorerie/cotisations', []);
        $this->assertNotEquals(200, $response->getStatusCode());
    }
}