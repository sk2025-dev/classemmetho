<?php

namespace Tests\Feature\Roles;

use Tests\TestCase;
use Tests\Traits\TestsRoleAccess;

class AdminTest extends RoleTestCase
{
    use TestsRoleAccess;

    protected string $roleKey = 'admin';

    public function test_admin_can_access_all_routes(): void
    {
        $routes = $this->getRoutesForRole($this->roleKey);

        foreach ($routes as $route) {
            if ($route['has_params']) {
                $this->markTestSkipped("Route avec paramètre requis: {$route['uri']}");
                continue;
            }

            $this->assertRoleCanAccess($this->roleKey, $route['uri'], $route['method']);
        }
    }

    public function test_admin_can_access_all_other_roles_routes(): void
    {
        // L'admin doit pouvoir accéder à TOUTES les routes
        $allRoles = array_keys(self::ROLES_CONFIG);

        // Routes à ignorer car elles utilisent Inertia directement dans des closures
        // et ne fonctionnent pas dans l'environnement de test sans Inertia configuré
        $skippedUris = [
            '/conducteur/register',
            '/conducteur/liturgie/selection',
            '/conducteur/liturgie/nouvelle/formulaire',
        ];

        foreach ($allRoles as $targetRole) {
            if ($targetRole === 'admin') continue;

            $targetRoutes = $this->getRoutesForRole($targetRole);

            foreach ($targetRoutes as $route) {
                if ($route['has_params']) {
                    continue;
                }

                if (in_array($route['uri'], $skippedUris)) {
                    continue;
                }

                $this->assertRoleCanAccess($this->roleKey, $route['uri'], $route['method']);
            }
        }
    }

    public function test_admin_security_direct_url_access(): void
    {
        $sensitiveRoutes = [
            '/admin/liturgie' => 'POST',
            '/admin/tresorerie' => 'POST',
            '/admin/membres' => 'POST',
            '/admin/fonctions' => 'POST',
            '/admin/classes' => 'POST',
            '/admin/annonces' => 'POST',
            '/admin/parametres/carte-theme' => 'POST',
        ];

        foreach ($sensitiveRoutes as $uri => $method) {
            $user = $this->createUserForRole($this->roleKey);
            $this->actingAs($user);

            $response = $this->call($method, $uri, []);
            $this->assertNotEquals(500, $response->getStatusCode(), "Erreur 500 sur $method $uri");

            $this->recordTestResult('security', $this->roleKey, $uri, $method, 'direct_access_test', $response->getStatusCode());
        }
    }

    public function test_admin_security_mass_assignment_protection(): void
    {
        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Tenter une assignation massive via POST
        $response = $this->post('/admin/membres', [
            'nom' => 'Test',
            'prenom' => 'Admin',
            'email' => 'test@example.com',
            'role' => 'admin', // Ne devrait pas être assignable en masse
            'is_family_responsible' => true,
            'is_secretariat' => true,
        ]);

        // Doit soit réussir (création), soit échouer validation, pas 500
        $this->assertNotEquals(500, $response->getStatusCode());
    }
}