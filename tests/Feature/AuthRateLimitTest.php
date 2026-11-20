<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /** @test */
    public function api_login_blocks_after_3_failed_attempts_with_progressive_delay()
    {
        $payload = ['code_membre' => 'TEST_RATE_LIMIT', 'password' => 'wrong_password'];

        // Tentative 1 - pas de blocage
        $response = $this->postJson('/api/auth/login', $payload);
        $response->assertStatus(422);

        // Tentative 2 - pas de blocage
        $response = $this->postJson('/api/auth/login', $payload);
        $response->assertStatus(422);

        // Tentative 3 - BLOQUÉ 30s
        $response = $this->postJson('/api/auth/login', $payload);
        $response->assertStatus(429);
        $response->assertJsonStructure(['message', 'retry_after']);
        $this->assertGreaterThanOrEqual(25, $response->json('retry_after'));
        $this->assertLessThanOrEqual(35, $response->json('retry_after'));

        // Tentative 4 - BLOQUÉ 60s (doublement)
        $response = $this->postJson('/api/auth/login', $payload);
        $response->assertStatus(429);
        $this->assertGreaterThanOrEqual(55, $response->json('retry_after'));
        $this->assertLessThanOrEqual(65, $response->json('retry_after'));

        // Tentative 5 - BLOQUÉ 120s (doublement)
        $response = $this->postJson('/api/auth/login', $payload);
        $response->assertStatus(429);
        $this->assertGreaterThanOrEqual(115, $response->json('retry_after'));
        $this->assertLessThanOrEqual(125, $response->json('retry_after'));
    }

    /** @test */
    public function api_login_different_ip_not_blocked()
    {
        $payload = ['code_membre' => 'TEST_RATE_LIMIT_IP', 'password' => 'wrong_password'];

        // 3 échecs depuis IP 1
        $this->postJson('/api/auth/login', $payload)->assertStatus(422);
        $this->postJson('/api/auth/login', $payload)->assertStatus(422);
        $this->postJson('/api/auth/login', $payload)->assertStatus(429);

        // Même user, IP différente -> pas bloqué
        $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.100'])
            ->postJson('/api/auth/login', $payload)
            ->assertStatus(422); // pas 429
    }

    /** @test */
    public function api_login_success_resets_throttle()
    {
        // D'abord créer un utilisateur
        $user = \App\Models\User::factory()->create([
            'code_membre' => 'RESET_TEST',
            'password' => bcrypt('correct_password'),
            'role' => 'membre_famille',
            'is_active' => true,
        ]);

        // 2 échecs
        $this->postJson('/api/auth/login', ['code_membre' => 'RESET_TEST', 'password' => 'wrong'])->assertStatus(422);
        $this->postJson('/api/auth/login', ['code_membre' => 'RESET_TEST', 'password' => 'wrong'])->assertStatus(422);

        // Succès -> reset
        $response = $this->postJson('/api/auth/login', ['code_membre' => 'RESET_TEST', 'password' => 'correct_password']);
        $response->assertStatus(200);
        $response->assertJsonStructure(['token', 'user']);

        // Tentative suivante -> pas bloqué (compteur remis à 0)
        $this->postJson('/api/auth/login', ['code_membre' => 'RESET_TEST', 'password' => 'wrong'])->assertStatus(422);
    }

    /** @test */
    public function web_login_blocks_after_3_failed_attempts()
    {
        $payload = ['code_membre' => 'TEST_WEB_RATE', 'password' => 'wrong_password'];

        // Tentatives 1-2 : pas de blocage (ValidationException 422)
        $response = $this->post('/login', $payload);
        $response->assertStatus(302); // Redirect back with errors
        $this->assertSessionHasErrors('code_membre');

        $response = $this->post('/login', $payload);
        $response->assertStatus(302);
        $this->assertSessionHasErrors('code_membre');

        // Tentative 3 : ValidationException avec message de blocage
        $response = $this->post('/login', $payload);
        $response->assertStatus(302);
        $this->assertSessionHasErrors('code_membre');
        $errors = session('errors')->get('code_membre');
        $this->assertStringContainsString('patienter', $errors[0]);
    }

    /** @test */
    public function rate_limiter_api_named_limiter_exists()
    {
        $this->assertTrue(Route::hasNamedRateLimiter('api'));
        $this->assertTrue(Route::hasNamedRateLimiter('payments'));
    }

    /** @test */
    public function api_routes_use_throttle_api_middleware()
    {
        // Vérifier que les routes API publiques utilisent throttle:api
        $routes = Route::getRoutes();
        $apiRoutes = $routes->getRoutesByNamePrefix('api.');

        // Au moins une route API doit avoir le middleware throttle:api
        $found = false;
        foreach ($routes as $route) {
            if (str_starts_with($route->uri(), 'api/')) {
                $middleware = $route->gatherMiddleware();
                if (in_array('throttle:api', $middleware)) {
                    $found = true;
                    break;
                }
            }
        }
        $this->assertTrue($found, 'Aucune route API ne utilise throttle:api');
    }

    /** @test */
    public function payment_routes_use_throttle_payments_middleware()
    {
        $routes = Route::getRoutes();
        $found = false;

        foreach ($routes as $route) {
            if (str_contains($route->uri(), 'payment') || str_contains($route->uri(), 'tresorerie') || str_contains($route->uri(), 'cotisation')) {
                $middleware = $route->gatherMiddleware();
                if (in_array('throttle:payments', $middleware)) {
                    $found = true;
                    break;
                }
            }
        }
        $this->assertTrue($found, 'Aucune route paiement/tresorerie ne utilise throttle:payments');
    }
}