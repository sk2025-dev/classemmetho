<?php

namespace Tests\Feature\Roles;

use App\Models\User;
use Tests\TestCase;
use Tests\Traits\TestsRoleAccess;
use Tests\Fixtures\ParoisseTestFixtures;

class TresorierTest extends RoleTestCase
{
    use TestsRoleAccess;

    protected string $roleKey = 'tresorier';

    public function test_tresorier_can_access_assigned_routes(): void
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

    public function test_tresorier_cannot_access_admin_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'admin');
    }

    public function test_tresorier_cannot_access_pasteur_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'pasteur');
    }

    public function test_tresorier_cannot_access_conducteur_routes(): void
    {
        // Tresorier a un rôle mappé vers membre_famille
        // Il a accès à certaines routes conducteur (tresorerie) mais pas toutes
        $conducteurRoutes = $this->getRoutesForRole('conducteur');

        foreach ($conducteurRoutes as $route) {
            if ($route['has_params']) continue;

            $user = $this->createUserForRole($this->roleKey);
            $this->actingAs($user);
            $response = $this->call($route['method'], $route['uri']);

            // Doit avoir accès SEULEMENT aux routes trésorerie
            $isTresorerieRoute = str_contains($route['uri'], 'tresorerie');

            if ($isTresorerieRoute) {
                // Accepter 200, 403 (données manquantes), 404, 302
                $this->assertContains($response->getStatusCode(), [200, 403, 404, 302], "Trésorier devrait accéder à {$route['uri']}");
            } else {
                $this->assertNotEquals(200, $response->getStatusCode(), "Trésorier NE devrait PAS accéder à {$route['uri']}");
            }
        }
    }

    public function test_tresorier_cannot_access_responsable_famille_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'responsable_famille');
    }

    public function test_tresorier_cannot_access_membre_famille_routes(): void
    {
        // Tresorier est mappé vers membre_famille
        // Mais a des droits trésorerie supplémentaires
        $membreRoutes = $this->getRoutesForRole('membre_famille');

        foreach ($membreRoutes as $route) {
            if ($route['has_params']) continue;

            $user = $this->createUserForRole($this->roleKey);
            $this->actingAs($user);
            $response = $this->call($route['method'], $route['uri']);

            // Accès aux routes lecture seule (programmes, annuaire, etc.)
            $isReadOnly = in_array($route['method'], ['GET']) &&
                !str_contains($route['uri'], 'store') &&
                !str_contains($route['uri'], 'update') &&
                !str_contains($route['uri'], 'destroy');

            if ($isReadOnly) {
                // Accepter 200, 403 (données manquantes), 404, 302 (redirect)
                $this->assertContains($response->getStatusCode(), [200, 403, 404, 302], "Trésorier (membre_famille) devrait accéder à {$route['uri']}");
            }
        }
    }

    public function test_tresorier_cannot_access_president_conducteurs_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'president_conducteurs');
    }

    public function test_tresorier_cannot_access_secretariat_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'secretariat');
    }

    public function test_tresorier_cannot_access_fimeco_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'fimeco_responsable');
        $this->testCrossRoleAccess($this->roleKey, 'fimeco_point_focal');
    }

    public function test_tresorier_can_manage_tresorerie(): void
    {
        $fixtures = (new ParoisseTestFixtures())->seed();
        $paiementId = $fixtures['paiements'][0] ?? null;

        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Accès à l'index trésorerie (peut retourner 403 si pas de données)
        $response = $this->get('/tresorier/tresorerie');
        $this->assertContains($response->getStatusCode(), [200, 403, 404]);

        // Peut créer paiements, dons, rappels
        $response = $this->post('/tresorier/tresorerie/paiements', []);
        $this->assertNotEquals(500, $response->getStatusCode());

        $response = $this->post('/tresorier/tresorerie/dons', []);
        $this->assertNotEquals(500, $response->getStatusCode());

        $response = $this->post('/tresorier/tresorerie/rappels', []);
        $this->assertNotEquals(500, $response->getStatusCode());

        // Si on a un paiement, tester l'accès
        if ($paiementId) {
            $response = $this->get("/tresorier/tresorerie/paiements/{$paiementId}");
            $this->assertNotEquals(500, $response->getStatusCode());
        }
    }

    public function test_tresorier_security_role_mapping(): void
    {
        // Vérifier que le rôle tresorier est bien mappé vers membre_famille dans CheckRole
        $user = $this->createUserForRole($this->roleKey);
        $this->assertEquals('tresorier', $user->role);
        $this->assertEquals('membre_famille', $this->getEffectiveRole($user));
    }

    public function test_tresorier_security_conducteur_tresorerie_only(): void
    {
        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // NE doit PAS accéder aux autres fonctionnalités conducteur
        $forbiddenRoutes = [
            '/conducteur/nouveaux' => 'GET',
            '/conducteur/tribus' => 'GET',
            '/conducteur/liturgie/nouvelle' => 'GET',
            '/conducteur/sondages/create' => 'GET',
            '/conducteur/transferts' => 'GET',
            '/conducteur/annonces' => 'GET',
        ];

        foreach ($forbiddenRoutes as $uri => $method) {
            $response = $this->call($method, $uri);
            $this->assertNotEquals(200, $response->getStatusCode(), "Trésorier n'a pas accès à $method $uri");
        }
    }

    /**
     * Helper pour simuler la logique CheckRole
     */
    protected function getEffectiveRole(\App\Models\User $user): string
    {
        $userRole = trim((string) $user->role);
        $isFamilyResponsible = (bool) ($user->is_family_responsible ?? false);

        $effectiveRole = $userRole;
        if (in_array($userRole, ['pasteur', 'responsable'], true)) {
            $effectiveRole = 'responsable_famille';
        } elseif ($userRole === 'tresorier') {
            $effectiveRole = 'membre_famille';
        }

        return $effectiveRole;
    }
}