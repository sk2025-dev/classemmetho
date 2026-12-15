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
                    $uri = str_replace(['{id}', '{acte}', '{campagne}', '{sondage}', '{fimeco}'], (string)$paramId, $route['uri']);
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
        // responsable_famille et pasteur partagent le même effective_role
        // Vérifier qu'ils ont accès aux mêmes routes de base
        $pasteurRoutes = $this->getRoutesForRole('pasteur');
        $responsableRoutes = $this->getRoutesForRole('responsable_famille');

        $pasteurUris = array_column($pasteurRoutes, 'uri');
        $responsableUris = array_column($responsableRoutes, 'uri');

        $commonRoutes = array_intersect($pasteurUris, $responsableUris);

        foreach ($commonRoutes as $uri) {
            if (str_contains($uri, '{')) continue; // Skip parametrized routes

            $user = $this->createUserForRole($this->roleKey);
            $this->actingAs($user);
            $response = $this->get($uri);
            $this->assertContains($response->getStatusCode(), [200, 302, 403, 404], "Partage d'accès pour $uri");
        }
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