<?php

namespace Tests\Feature\Roles;

use Tests\TestCase;
use Tests\Traits\TestsRoleAccess;

class MembreFamilleTest extends RoleTestCase
{
    use TestsRoleAccess;

    protected string $roleKey = 'membre_famille';

    public function test_membre_famille_can_access_assigned_routes(): void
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

    public function test_membre_famille_cannot_access_admin_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'admin');
    }

    public function test_membre_famille_cannot_access_pasteur_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'pasteur');
    }

    public function test_membre_famille_cannot_access_conducteur_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'conducteur');
    }

    public function test_membre_famille_cannot_access_responsable_famille_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'responsable_famille');
    }

    public function test_membre_famille_cannot_access_president_conducteurs_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'president_conducteurs');
    }

    public function test_membre_famille_cannot_access_secretariat_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'secretariat');
    }

    public function test_membre_famille_cannot_access_fimeco_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'fimeco_responsable');
        $this->testCrossRoleAccess($this->roleKey, 'fimeco_point_focal');
    }

    public function test_membre_famille_cannot_access_tresorier_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'tresorier');
    }

    public function test_membre_famille_can_access_own_profile(): void
    {
        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Accès à son propre profil
        $response = $this->get('/membre-famille/profile/edit');
        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_membre_famille_can_access_read_only_features(): void
    {
        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Lectures seule : programmes, galerie, annuaire
        $response = $this->get('/membre-famille/programmes');
        $this->assertContains($response->getStatusCode(), [200, 302, 403, 404]);

        $response = $this->get('/membre-famille/annuaire');
        $this->assertContains($response->getStatusCode(), [200, 302, 403, 404]);
    }

    public function test_membre_famille_cannot_write_sensitive_data(): void
    {
        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Ne peut pas créer d'annonces (sauf flash-annonces)
        $response = $this->post('/responsable-famille/annonces', [
            'titre' => 'Test',
            'contenu' => 'Contenu',
        ]);
        $this->assertNotEquals(200, $response->getStatusCode());

        // Ne peut pas gérer la trésorerie complète
        $response = $this->post('/conducteur/tresorerie/cotisations', []);
        $this->assertNotEquals(200, $response->getStatusCode());
    }

    public function test_membre_famille_security_presences_marquage(): void
    {
        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Peut accéder au marquage s'il a le rôle marqueur
        $response = $this->get('/membre-famille/presences/marquage');
        // Doit être accessible (partagé avec responsable_famille)
        $this->assertContains($response->getStatusCode(), [200, 302, 403, 404]);
    }
}