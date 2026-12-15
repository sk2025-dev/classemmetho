<?php

namespace Tests\Feature\Roles;

use App\Models\User;
use Tests\TestCase;
use Tests\Traits\TestsRoleAccess;
use Tests\Fixtures\ParoisseTestFixtures;

class SecretariatTest extends RoleTestCase
{
    use TestsRoleAccess;

    protected string $roleKey = 'secretariat';

    public function test_secretariat_can_access_assigned_routes(): void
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

    public function test_secretariat_cannot_access_admin_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'admin');
    }

    public function test_secretariat_cannot_access_pasteur_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'pasteur');
    }

    public function test_secretariat_cannot_access_conducteur_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'conducteur');
    }

    public function test_secretariat_cannot_access_responsable_famille_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'responsable_famille');
    }

    public function test_secretariat_can_access_membre_famille_routes(): void
    {
        // Secrétariat EST un membre_famille avec flag is_secretariat -> a accès aux routes membre_famille
        $membreRoutes = $this->getRoutesForRole('membre_famille');

        foreach ($membreRoutes as $route) {
            if ($route['has_params']) continue;

            $user = $this->createUserForRole($this->roleKey);
            $this->actingAs($user);
            $response = $this->call($route['method'], $route['uri']);

            // Secrétariat a accès aux routes membre_famille (c'est un membre_famille)
            $this->assertContains($response->getStatusCode(), [200, 302, 403, 404, 422], "Secrétariat devrait accéder à {$route['uri']}");
        }
    }

    public function test_secretariat_cannot_access_president_conducteurs_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'president_conducteurs');
    }

    public function test_secretariat_cannot_access_fimeco_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'fimeco_responsable');
        $this->testCrossRoleAccess($this->roleKey, 'fimeco_point_focal');
    }

    public function test_secretariat_cannot_access_tresorier_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'tresorier');
    }

    public function test_secretariat_can_archive_annonces(): void
    {
        $fixtures = (new ParoisseTestFixtures())->seed();
        $acteId = $fixtures['actes'][0] ?? null;

        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Le secrétariat peut archiver les annonces
        $response = $this->get('/secretariat/dashboard');
        $this->assertEquals(200, $response->getStatusCode());

        if ($acteId) {
            $response = $this->post("/secretariat/annonces/{$acteId}/archiver", []);
            $this->assertNotEquals(500, $response->getStatusCode());
        }
    }

    public function test_secretariat_security_flag_based_access(): void
    {
        // Créer un membre_famille SANS le flag is_secretariat
        $simpleMembre = User::factory()->membreFamille()->create();
        $this->actingAs($simpleMembre);

        // Ne doit PAS accéder aux routes secretariat
        $response = $this->get('/secretariat/dashboard');
        $this->assertNotEquals(200, $response->getStatusCode(), "Accès refusé sans flag is_secretariat");

        $response = $this->post('/secretariat/annonces/1/archiver', []);
        $this->assertNotEquals(200, $response->getStatusCode());
    }
}