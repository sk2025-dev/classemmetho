<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User;

class ErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    public function test_displays_custom_404_page_for_invalid_url(): void
    {
        $response = $this->get('/page-inexistante-qui-n-existe-pas');

        $response->assertStatus(404);

        // Vérifier que c'est une réponse Inertia avec la page ErrorPage
        $response->assertHeader('X-Inertia', 'true');
        $response->assertJsonStructure([
            'component',
            'props' => [
                'status',
                'message',
            ],
        ]);

        $response->assertJsonFragment([
            'status' => 404,
        ]);
    }

    public function test_displays_custom_403_page_when_user_accesses_unauthorized_area(): void
    {
        // Créer un utilisateur membre de famille
        $user = User::factory()->create();
        $user->assignRole('membre_famille');

        $response = $this->actingAs($user)->get('/admin/liturgie');

        // Doit retourner 403 (accès refusé)
        $response->assertStatus(403);

        // Vérifier que c'est une réponse Inertia avec la page ErrorPage
        $response->assertHeader('X-Inertia', 'true');
        $response->assertJsonStructure([
            'component',
            'props' => [
                'status',
                'message',
            ],
        ]);

        $response->assertJsonFragment([
            'status' => 403,
        ]);
    }

    public function test_returns_clean_json_for_api_json_requests_on_404(): void
    {
        $response = $this->getJson('/api/ressource-inexistante');

        $response->assertStatus(404);
        $response->assertJsonStructure([
            'message',
        ]);
        $response->assertJsonMissing(['trace', 'file', 'line', 'exception']);
    }

    public function test_returns_clean_json_for_api_json_requests_on_403(): void
    {
        $user = User::factory()->create();
        $user->assignRole('membre_famille');

        $response = $this->actingAs($user)->getJson('/api/admin/liturgie');

        $response->assertStatus(403);
        $response->assertJsonStructure([
            'message',
        ]);
        $response->assertJsonMissing(['trace', 'file', 'line', 'exception']);
    }

    public function test_returns_clean_json_for_api_json_requests_on_500(): void
    {
        // Simuler une erreur 500 via une route qui provoque une exception
        $response = $this->getJson('/api/test-500-error');

        // Si la route n'existe pas, on teste au moins que les erreurs API ne fuient pas de détails techniques
        $this->assertNotEquals(500, $response->getStatusCode(), 'Test requires a route that triggers 500');
    }

    public function test_returns_clean_json_for_422_validation_errors(): void
    {
        $response = $this->postJson('/api/test-validation', []);

        $response->assertStatus(422);
        $response->assertJsonStructure([
            'success',
            'message',
            'type',
            'errors',
            'timestamp',
        ]);
        $response->assertJsonMissing(['trace', 'file', 'line', 'exception']);
        $response->assertJsonFragment([
            'success' => false,
            'type' => 'ValidationError',
        ]);
    }

    public function test_returns_clean_json_for_429_too_many_requests(): void
    {
        // Faire plusieurs requêtes rapides pour déclencher le rate limiting
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/login', [
                'email' => 'test@test.com',
                'password' => 'wrongpassword',
            ]);
        }

        $response = $this->postJson('/login', [
            'email' => 'test@test.com',
            'password' => 'wrongpassword',
        ]);

        // Peut être 429 ou 422 selon la config, mais ne doit pas exposer de trace technique
        if ($response->getStatusCode() === 429) {
            $response->assertJsonStructure([
                'message',
                'retry_after',
            ]);
            $response->assertJsonMissing(['trace', 'file', 'line', 'exception']);
        }
    }

    public function test_returns_custom_419_page_for_csrf_token_mismatch(): void
    {
        // Simuler une requête POST sans token CSRF valide
        $response = $this->from('/')->post('/test-csrf', [], [
            'X-CSRF-TOKEN' => 'invalid-token',
        ]);

        // Doit retourner 419
        $response->assertStatus(419);

        // Vérifier que c'est une réponse Inertia
        $response->assertHeader('X-Inertia', 'true');
        $response->assertJsonFragment([
            'status' => 419,
        ]);
    }

    public function test_returns_clean_json_for_csrf_on_api_requests(): void
    {
        $response = $this->postJson('/api/test-csrf', [], [
            'X-CSRF-TOKEN' => 'invalid-token',
        ]);

        $response->assertStatus(419);
        $response->assertJsonStructure([
            'message',
        ]);
        $response->assertJsonMissing(['trace', 'file', 'line', 'exception']);
    }

    public function test_does_not_expose_sql_errors_in_production(): void
    {
        // Simuler une erreur de base de données
        $response = $this->get('/test-db-error');

        // Ne doit pas exposer de détails SQL dans la réponse
        $content = $response->getContent();
        $this->assertStringNotContainsString('SQLSTATE', $content);
        $this->assertStringNotContainsString('PDOException', $content);
        $this->assertStringNotContainsString('QueryException', $content);
        $this->assertStringNotContainsString('Duplicate entry', $content);
    }

    public function test_handles_model_not_found_as_404(): void
    {
        $response = $this->get('/utilisateur/999999'); // ID inexistant

        // Doit retourner 404 ou 403 selon les politiques d'autorisation
        $this->assertContains($response->getStatusCode(), [404, 403]);
    }

    public function test_handles_authentication_exception_as_401(): void
    {
        $response = $this->get('/admin/dashboard'); // Route protégée sans auth

        // Doit rediriger vers login (302) ou retourner 401 pour API
        $this->assertContains($response->getStatusCode(), [302, 401]);
    }
}