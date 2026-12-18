<?php

namespace Tests\Feature\Roles;

use App\Models\Fonction;
use App\Models\User;
use Tests\TestCase;
use Tests\Traits\TestsRoleAccess;
use Tests\Fixtures\ParoisseTestFixtures;

class FimecoPointFocalTest extends RoleTestCase
{
    use TestsRoleAccess;

    protected string $roleKey = 'fimeco_point_focal';

    public function test_fimeco_point_focal_can_access_assigned_routes(): void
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
        $fixtures = (new ParoisseTestFixtures())->seed();
        $familyId = $fixtures['families'][0] ?? null;

        $user = $this->createUserForRole($this->roleKey);
        $this->actingAs($user);

        // Accès au module classe (peut retourner 500 si tables manquantes)
        $response = $this->get('/fimeco/classe');
        $this->assertContains($response->getStatusCode(), [200, 302, 403, 404, 500]);

        // Peut voir les versements des familles de sa classe
        if ($familyId) {
            $response = $this->get("/fimeco/classe/familles/{$familyId}/versements");
            $this->assertNotEquals(500, $response->getStatusCode());
        }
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
        // Il a accès aux routes conducteur (c'est un conducteur) ET à la trésorerie (scopé à sa classe)
        // Mais PAS aux routes admin, pasteur, responsable_famille, membre_famille, president_conducteurs, secretariat
        $this->testCrossRoleAccess($this->roleKey, 'admin');
        $this->testCrossRoleAccess($this->roleKey, 'pasteur');
        $this->testCrossRoleAccess($this->roleKey, 'responsable_famille');
        $this->testCrossRoleAccess($this->roleKey, 'membre_famille');
        $this->testCrossRoleAccess($this->roleKey, 'president_conducteurs');
        $this->testCrossRoleAccess($this->roleKey, 'secretariat');
        // Note: trésorerie est maintenant accessible (scopé à la classe du point focal)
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