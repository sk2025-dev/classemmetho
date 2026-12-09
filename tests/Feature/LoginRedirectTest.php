<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureDataConsentValidated;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Classe;
use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Inertia\Inertia;

class LoginRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // These checks exercise session authentication and routing without database fixtures.
        $this->withoutMiddleware([HandleInertiaRequests::class, EnsureDataConsentValidated::class]);
        Inertia::version('login-redirect-test');
    }

    protected function createUserWithRelations(string $role, array $overrides = []): User
    {
        $attributes = array_merge([
            'role' => $role,
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
        ], $overrides);

        // Gérer les relations requises selon le rôle
        if (in_array($role, ['conducteur', 'bureau_conducteur'], true)) {
            if (empty($attributes['classe_id'])) {
                $classe = Classe::factory()->create();
                $attributes['classe_id'] = $classe->id;
            }
        }

        if (in_array($role, ['responsable_famille', 'membre_famille'], true)) {
            if (empty($attributes['family_id'])) {
                $responsable = User::factory()->create(['role' => 'responsable_famille', 'is_family_responsible' => true]);
                $family = Family::factory()->create(['responsable_id' => $responsable->id]);
                $attributes['family_id'] = $family->id;
                if ($role === 'responsable_famille') {
                    $attributes['is_family_responsible'] = true;
                }
            }
        }

        return User::factory()->create($attributes);
    }

    public function test_authenticated_profiles_leave_login_for_their_dashboard(): void
    {
        foreach ([
            'admin' => 'admin.dashboard',
            'conducteur' => 'conducteur.dashboard',
            'bureau_conducteur' => 'conducteur.dashboard',
            'pasteur' => 'pasteur.dashboard',
            'responsable_famille' => 'responsable_famille.dashboard',
            'membre_famille' => 'membre_famille.dashboard',
        ] as $role => $destination) {
            $user = $this->createUserWithRelations($role);
            $this->actingAs($user)->get('/login')->assertRedirectToRoute('dashboard');
            $this->get('/dashboard')->assertRedirectToRoute($destination);
            $this->assertAuthenticatedAs($user);
        }
    }

    public function test_authenticated_user_cannot_restart_login_from_an_old_form(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user)->post('/login', [])->assertRedirectToRoute('dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_guest_still_sees_login_form(): void
    {
        $this->get('/login', ['X-Inertia' => 'true'])
            ->assertOk()->assertJsonPath('component', 'login');
        $this->assertGuest();
    }
}
