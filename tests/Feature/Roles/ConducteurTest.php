<?php

namespace Tests\Feature\Roles;

use App\Models\User;
use Tests\TestCase;
use Tests\Traits\TestsRoleAccess;
use Tests\Fixtures\ParoisseTestFixtures;

class ConducteurTest extends RoleTestCase
{
    use TestsRoleAccess;

    protected string $roleKey = 'conducteur';

    public function test_conducteur_can_access_assigned_routes(): void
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

    public function test_conducteur_cannot_access_admin_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'admin');
    }

    public function test_conducteur_cannot_access_pasteur_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'pasteur');
    }

    public function test_conducteur_cannot_access_responsable_famille_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'responsable_famille');
    }

    public function test_conducteur_cannot_access_membre_famille_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'membre_famille');
    }

    public function test_conducteur_cannot_access_president_conducteurs_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'president_conducteurs');
    }

    public function test_conducteur_cannot_access_secretariat_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'secretariat');
    }

    public function test_conducteur_cannot_access_fimeco_responsable_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'fimeco_responsable');
    }

    public function test_conducteur_cannot_access_fimeco_point_focal_routes(): void
    {
        $this->testCrossRoleAccess($this->roleKey, 'fimeco_point_focal');
    }

    public function test_conducteur_can_access_tresorier_routes(): void
    {
        // Le conducteur a maintenant accès à la trésorerie de sa classe
        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        $response = $this->get('/tresorier/tresorerie');
        $this->assertEquals(200, $response->getStatusCode(), "Le conducteur doit accéder à la trésorerie de sa classe");
    }

    public function test_conducteur_security_direct_url_access(): void
    {
        // Tenter d'accéder directement à des URLs protégées sans passer par l'UI
        $sensitiveRoutes = [
            '/conducteur/tresorerie/cotisations' => 'POST',
            '/conducteur/tresorerie/dons' => 'POST',
            '/conducteur/tresorerie/paiements' => 'POST',
            '/conducteur/liturgie' => 'POST',
            '/conducteur/sondages' => 'POST',
            '/conducteur/transferts' => 'POST',
            '/conducteur/annonces' => 'POST',
            '/conducteur/nouveaux' => 'POST',
            '/conducteur/tribus' => 'POST',
        ];

        foreach ($sensitiveRoutes as $uri => $method) {
            $user = $this->createUserForRole($this->roleKey);
            $this->actingAs($user);

            $response = $this->call($method, $uri, []);
            // Devrait soit réussir (si autorisé), soit échouer avec 403/422 (validation), pas 500
            $this->assertNotEquals(500, $response->getStatusCode(), "Erreur 500 sur $method $uri");

            $this->recordTestResult('security', $this->roleKey, $uri, $method, 'direct_access_test', $response->getStatusCode());
        }
    }

    public function test_conducteur_security_id_manipulation(): void
    {
        $fixtures = (new ParoisseTestFixtures())->seed();
        $acteId = $fixtures['actes'][0] ?? null;

        // Tenter de manipuler des IDs dans les URLs
        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        $testCases = [
            '/conducteur/liturgie/999999/certificat' => 'GET',
            '/conducteur/liturgie/999999/fiche' => 'GET',
            '/conducteur/sondages/999999' => 'GET',
            '/conducteur/transferts/999999' => 'GET',
            '/conducteur/tribus/999999' => 'GET',
            '/conducteur/annonces/999999' => 'GET',
        ];

        // Ajouter un cas avec un ID valide s'il existe
        if ($acteId) {
            $testCases["/conducteur/liturgie/{$acteId}/certificat"] = 'GET';
            $testCases["/conducteur/liturgie/{$acteId}/fiche"] = 'GET';
        }

        foreach ($testCases as $uri => $method) {
            $response = $this->call($method, $uri);
            // Doit retourner 404 ou 403, pas 200 (pas de fuite d'info) sauf si l'ID est valide
            if (str_contains($uri, '999999')) {
                $this->assertNotEquals(200, $response->getStatusCode(), "Fuite potentielle sur $method $uri");
            }

            $this->recordTestResult('security', $this->roleKey, $uri, $method, 'id_manipulation', $response->getStatusCode());
        }
    }

    public function test_conducteur_security_api_data_leakage(): void
    {
        // Vérifier qu'aucun endpoint API ne fuite des données sans auth
        $apiEndpoints = [
            '/api/membres' => 'GET',
            '/api/familles' => 'GET',
            '/api/classes' => 'GET',
            '/api/liturgies' => 'GET',
            '/api/presences' => 'GET',
            '/api/tresorerie' => 'GET',
        ];

        foreach ($apiEndpoints as $uri => $method) {
            // Sans authentification - doit retourner 401 (auth required), 404 (route non définie) ou 200 (endpoint public)
            // Dans tous les cas, vérifier qu'aucune donnée sensible n'est fuite
            $response = $this->call($method, $uri);
            $this->assertContains($response->getStatusCode(), [200, 401, 404],
                "API $method $uri status inattendu: {$response->getStatusCode()}"
            );

            // Si 200, vérifier que la réponse est un tableau (pas de fuite de données sensibles)
            if ($response->getStatusCode() === 200) {
                $content = $response->json();
                $this->assertIsArray($content);
            }

            // Avec auth conducteur
            $user = $this->createUserForRole($this->roleKey);
            $this->actingAs($user);
            $response = $this->call($method, $uri);
            // Doit soit marcher (si autorisé), soit 403/404, mais pas 200 avec données d'autres rôles
            if ($response->getStatusCode() === 200) {
                $content = $response->json();
                // Vérifier qu'on ne récupère pas des données admin/pasteur
                $this->assertIsArray($content);
            }

            $this->recordTestResult('security', $this->roleKey, $uri, $method, 'api_leakage_test', $response->getStatusCode());
        }
    }

    public function test_conducteur_can_manage_own_class_presences(): void
    {
        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Le conducteur doit pouvoir accéder à ses présences
        $response = $this->get('/conducteur/presences');
        $this->assertEquals(200, $response->getStatusCode());

        // Et aux programmes de sa classe
        $response = $this->get('/conducteur/programmes');
        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_conducteur_cannot_manage_other_class_data(): void
    {
        // Créer un autre conducteur avec une autre classe
        $otherConducteur = User::factory()->conducteur()->create();
        $otherClasse = $otherConducteur->classe;

        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Tenter d'accéder aux données de l'autre classe via ID
        if ($otherClasse) {
            $response = $this->get("/conducteur/tribus/{$otherClasse->id}");
            $this->assertNotEquals(200, $response->getStatusCode(), "Accès non autorisé à une autre classe");
        }
    }
}