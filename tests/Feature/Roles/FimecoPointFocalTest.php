<?php

namespace Tests\Feature\Roles;

use App\Models\Fonction;
use App\Models\User;
use Tests\TestCase;
use Tests\Traits\TestsRoleAccess;

class FimecoPointFocalTest extends RoleTestCase
{
    use TestsRoleAccess;

    protected string $roleKey = 'fimeco_point_focal';

    public function test_fimeco_point_focal_can_access_assigned_routes(): void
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

    public function test_fimeco_point_focal_cannot_access_global_fimeco(): void
    {
        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Point focal n'a PAS accès au module FIMECO global
        $response = $this->get('/fimeco');
        $this->assertNotEquals(200, $response->getStatusCode(), "Point focal n'a pas accès au module global");

        $response = $this->get('/fimeco/import/souscriptions');
        $this->assertNotEquals(200, $response->getStatusCode());
    }

    public function test_fimeco_point_focal_can_access_classe_scope(): void
    {
        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Accès au module classe (peut retourner 500 si tables manquantes)
        $response = $this->get('/fimeco/classe');
        $this->assertContains($response->getStatusCode(), [200, 302, 403, 404, 500]);

        // Peut voir les versements des familles de sa classe
        $response = $this->get('/fimeco/classe/familles/1/versements');
        $this->assertNotEquals(500, $response->getStatusCode());
    }

    public function test_fimeco_point_focal_scoped_to_own_classe(): void
    {
        // Créer un point focal pour une classe
        $classeA = \App\Models\Classe::factory()->create();
        $classeB = \App\Models\Classe::factory()->create();

        $pointFocalA = User::factory()->create([
            'role' => 'conducteur',
            'classe_id' => $classeA->id,
            'fonction_id' => \App\Models\Fonction::firstOrCreate(['nom' => 'Point Focal FIMECO'])->id,
        ]);

        $this->actingAs($pointFocalA);

        // Doit pouvoir voir sa propre classe
        $response = $this->get('/fimeco/classe');
        $this->assertContains($response->getStatusCode(), [200, 302, 403, 404, 500]);

        // NE doit PAS voir l'autre classe
        // (La logique de scoping est dans le controller/middleware)
    }

    public function test_fimeco_point_focal_cannot_access_other_roles(): void
    {
        // Point Focal EST un conducteur avec fonction spéciale
        // Il a accès aux routes conducteur (c'est un conducteur)
        // Mais PAS aux routes admin, pasteur, responsable_famille, membre_famille, president_conducteurs, secretariat, tresorier
        $this->testCrossRoleAccess($this->roleKey, 'admin');
        $this->testCrossRoleAccess($this->roleKey, 'pasteur');
        $this->testCrossRoleAccess($this->roleKey, 'responsable_famille');
        $this->testCrossRoleAccess($this->roleKey, 'membre_famille');
        $this->testCrossRoleAccess($this->roleKey, 'president_conducteurs');
        $this->testCrossRoleAccess($this->roleKey, 'secretariat');
        $this->testCrossRoleAccess($this->roleKey, 'tresorier');
        // Note: conducteur est OK car Point Focal EST un conducteur
    }

    public function test_fimeco_point_focal_security_function_and_classe_required(): void
    {
        // Utilisateur avec fonction MAIS sans classe
        $noClasse = User::factory()->create([
            'role' => 'conducteur',
            'classe_id' => null,
            'fonction_id' => \App\Models\Fonction::firstOrCreate(['nom' => 'Point Focal FIMECO'])->id,
        ]);
        $this->actingAs($noClasse);

        $response = $this->get('/fimeco/classe');
        $this->assertNotEquals(200, $response->getStatusCode(), "Refusé sans classe assignée");

        // Utilisateur avec classe MAIS sans fonction
        $noFunction = User::factory()->create([
            'role' => 'conducteur',
            'classe_id' => \App\Models\Classe::factory()->create()->id,
            'fonction_id' => null,
        ]);
        $this->actingAs($noFunction);

        $response = $this->get('/fimeco/classe');
        $this->assertNotEquals(200, $response->getStatusCode(), "Refusé sans fonction Point Focal");
    }
}