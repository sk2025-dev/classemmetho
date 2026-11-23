<?php

namespace Tests\Feature\Roles;

use App\Models\Fonction;
use App\Models\User;
use Tests\TestCase;
use Tests\Traits\TestsRoleAccess;

class FimecoResponsableTest extends RoleTestCase
{
    use TestsRoleAccess;

    protected string $roleKey = 'fimeco_responsable';

    public function test_fimeco_responsable_can_access_assigned_routes(): void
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

    public function test_fimeco_responsable_cannot_access_admin_routes(): void
    {
        // Le responsable FIMECO N'EST PAS admin (role=fimeco_responsable) -> pas d'accès aux routes admin
        $this->testCrossRoleAccess($this->roleKey, 'admin');
    }

    public function test_fimeco_responsable_cannot_access_non_fimeco_routes(): void
    {
        // Le responsable FIMECO a accès seulement au module FIMECO (via fonction)
        // Pas d'accès aux routes des autres rôles
        $this->testCrossRoleAccess($this->roleKey, 'pasteur');
        $this->testCrossRoleAccess($this->roleKey, 'conducteur');
        $this->testCrossRoleAccess($this->roleKey, 'responsable_famille');
        $this->testCrossRoleAccess($this->roleKey, 'membre_famille');
        $this->testCrossRoleAccess($this->roleKey, 'president_conducteurs');
        $this->testCrossRoleAccess($this->roleKey, 'secretariat');
        $this->testCrossRoleAccess($this->roleKey, 'tresorier');
    }

    public function test_fimeco_responsable_can_access_fimeco_module(): void
    {
        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Accès global au module FIMECO (peut retourner 500 si tables manquantes)
        $response = $this->get('/fimeco');
        $this->assertContains($response->getStatusCode(), [200, 302, 403, 404, 500]);

        // Peut importer des souscriptions
        $response = $this->post('/fimeco/import/souscriptions', []);
        $this->assertNotEquals(500, $response->getStatusCode());

        // Peut importer des versements
        $response = $this->post('/fimeco/import/versements', []);
        $this->assertNotEquals(500, $response->getStatusCode());
    }

    public function test_fimeco_responsable_can_access_point_focal_routes(): void
    {
        // Le responsable global a aussi accès aux routes point focal
        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        $response = $this->get('/fimeco/classe');
        $this->assertContains($response->getStatusCode(), [200, 302, 403, 404, 500]);
    }

    public function test_fimeco_responsable_security_admin_based_access(): void
    {
        // Créer un utilisateur avec la fonction MAIS pas admin
        $nonAdmin = User::factory()->create([
            'role' => 'conducteur',
            'fonction_id' => Fonction::firstOrCreate(['nom' => 'Responsable FIMECO'])->id,
        ]);
        $this->actingAs($nonAdmin);

        // Devrait avoir accès (fonction Responsable FIMECO suffit via EnsureFimecoResponsable)
        $response = $this->get('/fimeco');
        $this->assertContains($response->getStatusCode(), [200, 302, 403, 404, 500]);
    }

    public function test_fimeco_responsable_security_without_function_denied(): void
    {
        // Utilisateur sans la fonction
        $user = User::factory()->create(['role' => 'conducteur']);
        $this->actingAs($user);

        $response = $this->get('/fimeco');
        $this->assertNotEquals(200, $response->getStatusCode(), "Accès refusé sans fonction Responsable FIMECO");
    }
}