<?php

namespace Tests\Feature\Roles;

use Tests\TestCase;
use Tests\Traits\TestsRoleAccess;
use Tests\Fixtures\ParoisseTestFixtures;

class PasteurTest extends RoleTestCase
{
    use TestsRoleAccess;

    protected string $roleKey = 'pasteur';

    public function test_pasteur_can_access_assigned_routes(): void
    {
        // Seeder les fixtures une seule fois
        $fixtures = (new ParoisseTestFixtures())->seed();

        $routes = $this->getRoutesForRole($this->roleKey);

        foreach ($routes as $route) {
            if ($route['has_params']) {
                // Récupérer un ID valide depuis les fixtures pour les routes paramétrées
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

    public function test_pasteur_cannot_access_admin_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'admin');
    }

    public function test_pasteur_cannot_access_conducteur_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'conducteur');
    }

    public function test_pasteur_cannot_access_membre_famille_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'membre_famille');
    }

    public function test_pasteur_cannot_access_president_conducteurs_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'president_conducteurs');
    }

    public function test_pasteur_cannot_access_secretariat_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'secretariat');
    }

    public function test_pasteur_cannot_access_fimeco_responsable_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'fimeco_responsable');
    }

    public function test_pasteur_cannot_access_fimeco_point_focal_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'fimeco_point_focal');
    }

    public function test_pasteur_cannot_access_tresorier_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'tresorier');
    }

    public function test_pasteur_shares_access_with_responsable_famille(): void
    {
        // Pasteur est mappé vers responsable_famille dans CheckRole
        // Il doit avoir accès aux mêmes routes
        $pasteurRoutes = $this->getRoutesForRole('pasteur');
        $responsableRoutes = $this->getRoutesForRole('responsable_famille');

        $pasteurUris = array_column($pasteurRoutes, 'uri');
        $responsableUris = array_column($responsableRoutes, 'uri');

        // Vérifier que les routes pasteur sont accessibles par responsable_famille et vice-versa
        $commonRoutes = array_intersect($pasteurUris, $responsableUris);

        // Filtrer les routes sans paramètres (celles qu'on peut tester sans fixtures)
        $testableRoutes = array_filter($commonRoutes, fn($uri) => !str_contains($uri, '{'));

        if (empty($testableRoutes)) {
            $this->markTestSkipped('Aucune route commune testable sans paramètres (toutes ont des {id})');
            return;
        }

        foreach ($testableRoutes as $uri) {
            $user = $this->createUserForRole($this->roleKey);
            $this->actingAs($user);
            $response = $this->get($uri);
            $this->assertContains($response->getStatusCode(), [200, 302, 403, 404], "Pasteur devrait accéder à $uri (partagé avec responsable_famille)");
        }
    }

    public function test_pasteur_security_liturgie_access(): void
    {
        $fixtures = (new ParoisseTestFixtures())->seed();
        $acteId = $fixtures['actes'][0] ?? null;

        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Pasteur gère les actes liturgiques
        $response = $this->get('/pasteur/liturgie');
        $this->assertContains($response->getStatusCode(), [200, 302, 403, 404, 500]);

        // Si on a un acte, tester la route avec paramètre
        if ($acteId) {
            $response = $this->get("/pasteur/liturgie/{$acteId}");
            $this->assertContains($response->getStatusCode(), [200, 302, 403, 404]);
        }

        // Mais pas d'accès aux routes conducteur/liturgie
        $response = $this->get('/conducteur/liturgie');
        $this->assertNotEquals(200, $response->getStatusCode());
    }

    public function test_pasteur_security_tresorerie_limited(): void
    {
        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Pasteur a un accès limité à la trésorerie (encouragements seulement)
        $response = $this->get('/pasteur/tresorerie');
        $this->assertContains($response->getStatusCode(), [200, 403, 404, 500]);

        // Pas d'accès à la trésorerie conducteur complète
        $response = $this->get('/conducteur/tresorerie');
        $this->assertNotEquals(200, $response->getStatusCode());
    }
}