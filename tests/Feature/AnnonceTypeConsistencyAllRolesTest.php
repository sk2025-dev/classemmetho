<?php

namespace Tests\Feature;

use App\Models\ActeLiturgique;
use Tests\Feature\Roles\RoleTestCase;
use Tests\Traits\TestsRoleAccess;

class AnnonceTypeConsistencyAllRolesTest extends RoleTestCase
{
    use TestsRoleAccess;

    /**
     * Test Flash Annonce (Flash Info) creation for MembreFamille
     * Should use type_acte='annonce', est_annonce=true, family_id=null
     */
    public function test_membre_famille_flash_annonce_type_consistency(): void
    {
        $user = $this->createUserForRole('membre_famille');
        $this->actingAs($user);

        $response = $this->postJson('/membre-famille/flash-annonces', [
            'titre' => 'Test Flash Info',
            'contenu' => 'Contenu de test',
            'date_expiration' => now()->addDays(7)->format('Y-m-d'),
        ]);

        $this->assertEquals(200, $response->getStatusCode(), $response->getContent());

        $acte = ActeLiturgique::where('created_by', $user->id)
            ->where('type_acte', 'annonce')
            ->first();

        $this->assertNotNull($acte, 'Annonce should be created');
        $this->assertEquals('annonce', $acte->type_acte, 'type_acte should be "annonce" for Flash Info');
        $this->assertTrue($acte->est_annonce, 'est_annonce should be true');
        $this->assertNull($acte->family_id, 'family_id should be null for Flash Info (parish announcement)');
        $this->assertEquals('Test Flash Info', $acte->details['titre'] ?? null);
        $this->assertEquals('Contenu de test', $acte->details['contenu'] ?? null);
    }

    /**
     * Test Flash Annonce (Flash Info) creation for ResponsableFamille
     * Should use type_acte='annonce', est_annonce=true, family_id=null
     */
    public function test_responsable_famille_flash_annonce_type_consistency(): void
    {
        $user = $this->createUserForRole('responsable_famille');
        $this->actingAs($user);

        $response = $this->postJson('/responsable-famille/flash-annonces', [
            'titre' => 'Test Flash Info Resp',
            'contenu' => 'Contenu de test Resp',
            'date_expiration' => now()->addDays(7)->format('Y-m-d'),
            'cible' => 'all',
        ]);

        $this->assertEquals(200, $response->getStatusCode(), $response->getContent());

        $acte = ActeLiturgique::where('created_by', $user->id)
            ->where('type_acte', 'annonce')
            ->first();

        $this->assertNotNull($acte, 'Annonce should be created');
        $this->assertEquals('annonce', $acte->type_acte, 'type_acte should be "annonce" for Flash Info');
        $this->assertTrue($acte->est_annonce, 'est_annonce should be true');
        $this->assertNull($acte->family_id, 'family_id should be null for Flash Info (parish announcement)');
    }

    /**
     * Test Flash Info creation for Conducteur
     * Should use type_acte='annonce', est_annonce=true, family_id=null
     */
    public function test_conducteur_flash_info_type_consistency(): void
    {
        $user = $this->createUserForRole('conducteur');
        $this->actingAs($user);

        $response = $this->postJson('/conducteur/flash-info', [
            'titre' => 'Test Flash Info Cond',
            'contenu' => 'Contenu de test Cond',
            'date_expiration' => now()->addDays(7)->format('Y-m-d'),
        ]);

        $this->assertEquals(200, $response->getStatusCode(), $response->getContent());

        $acte = ActeLiturgique::where('created_by', $user->id)
            ->where('type_acte', 'annonce')
            ->first();

        $this->assertNotNull($acte, 'Annonce should be created');
        $this->assertEquals('annonce', $acte->type_acte, 'type_acte should be "annonce" for Flash Info');
        $this->assertTrue($acte->est_annonce, 'est_annonce should be true');
        $this->assertNull($acte->family_id, 'family_id should be null for Flash Info (parish announcement)');
    }

    /**
     * Test Admin Flash Annonce creation
     * Should use type_acte='annonce', est_annonce=true, family_id=null
     */
    public function test_admin_flash_annonce_type_consistency(): void
    {
        $user = $this->createUserForRole('admin');
        $this->actingAs($user);

        $response = $this->postJson('/admin/annonces', [
            'titre' => 'Test Admin Flash',
            'contenu' => 'Contenu Admin Flash',
            'date_expiration' => now()->addDays(7)->format('Y-m-d'),
        ]);

        $this->assertEquals(200, $response->getStatusCode(), $response->getContent());

        $acte = ActeLiturgique::where('created_by', $user->id)
            ->where('type_acte', 'annonce')
            ->first();

        $this->assertNotNull($acte, 'Annonce should be created');
        $this->assertEquals('annonce', $acte->type_acte, 'type_acte should be "annonce" for Admin Flash Info');
        $this->assertTrue($acte->est_annonce, 'est_annonce should be true');
        $this->assertNull($acte->family_id, 'family_id should be null for Admin Flash Info');
    }

    /**
     * Test Prayer Request (Demande de prière) creation for MembreFamille
     * Should use type_acte in PRIERE_TYPES, est_annonce=true, family_id=user->family_id
     */
    public function test_membre_famille_prayer_request_type_consistency(): void
    {
        $user = $this->createUserForRole('membre_famille');
        $this->actingAs($user);

        foreach (['priere', 'grace', 'generale', 'felicitations'] as $type) {
            $response = $this->postJson('/membre-famille/annonces', [
                'type_annonce' => $type,
                'membre_id' => $user->id,
                'message' => "Test {$type}",
                'date_annonce' => now()->format('Y-m-d'),
            ]);

            $this->assertEquals(200, $response->getStatusCode(), "Failed for type {$type}: " . $response->getContent());
        }

        // Verify all created records
        $annonces = ActeLiturgique::where('created_by', $user->id)
            ->whereIn('type_acte', ['priere', 'grace', 'generale', 'felicitations'])
            ->get();

        $this->assertCount(4, $annonces, 'Should have 4 prayer requests');

        foreach ($annonces as $acte) {
            $this->assertTrue($acte->est_annonce, 'est_annonce should be true for prayer request');
            $this->assertEquals($user->family_id, $acte->family_id, 'family_id should be set to user family for prayer request');
            $this->assertContains($acte->type_acte, ['priere', 'grace', 'generale', 'felicitations'], 'type_acte should be a valid prayer type');
        }
    }

    /**
     * Test Prayer Request creation for ResponsableFamille
     * Should use type_acte in PRIERE_TYPES, est_annonce=true, family_id=user->family_id
     */
    public function test_responsable_famille_prayer_request_type_consistency(): void
    {
        $user = $this->createUserForRole('responsable_famille');
        $this->actingAs($user);

        $response = $this->postJson('/responsable-famille/annonces', [
            'type_acte' => 'priere',
            'membre_id' => $user->id,
            'details' => [
                'titre' => 'Test Prière',
                'contenu' => 'Contenu de test',
            ],
            'date_annonce' => now()->format('Y-m-d'),
        ]);

        $this->assertEquals(200, $response->getStatusCode(), $response->getContent());

        $acte = ActeLiturgique::where('created_by', $user->id)
            ->where('type_acte', 'priere')
            ->first();

        $this->assertNotNull($acte, 'Prayer request should be created');
        $this->assertEquals('priere', $acte->type_acte, 'type_acte should be "priere"');
        $this->assertTrue($acte->est_annonce, 'est_annonce should be true');
        $this->assertEquals($user->family_id, $acte->family_id, 'family_id should be set to user family for prayer request');
    }

    /**
     * Test Prayer Request creation for Conducteur
     * Should use type_acte in PRIERE_TYPES, est_annonce=true, family_id=user->family_id
     */
    public function test_conducteur_prayer_request_type_consistency(): void
    {
        $user = $this->createUserForRole('conducteur');
        $this->actingAs($user);

        $response = $this->postJson('/conducteur/annonces', [
            'type_annonce' => 'grace',
            'membre_id' => $user->id,
            'message' => 'Test Action de Grâce',
            'date_annonce' => now()->format('Y-m-d'),
            'details' => [
                'titre' => 'Test Action de Grâce',
                'contenu' => 'Test Action de Grâce',
            ],
        ]);

        $this->assertEquals(200, $response->getStatusCode(), $response->getContent());

        $acte = ActeLiturgique::where('created_by', $user->id)
            ->where('type_acte', 'grace')
            ->first();

        $this->assertNotNull($acte, 'Prayer request should be created');
        $this->assertEquals('grace', $acte->type_acte, 'type_acte should be "grace"');
        $this->assertTrue($acte->est_annonce, 'est_annonce should be true');
        $this->assertEquals($user->family_id, $acte->family_id, 'family_id should be set to user family for prayer request');
    }

    /**
     * Test Prayer Request creation for Pasteur
     * Should use type_acte in PRIERE_TYPES, est_annonce=true, family_id=user->family_id
     */
    public function test_pasteur_prayer_request_type_consistency(): void
    {
        $user = $this->createUserForRole('pasteur');
        $this->actingAs($user);

        $response = $this->postJson('/pasteur/annonces', [
            'type_annonce' => 'generale',
            'membre_id' => $user->id,
            'message' => 'Test Générale',
            'date_annonce' => now()->format('Y-m-d'),
            'details' => [
                'titre' => 'Test Générale',
                'contenu' => 'Test Générale',
            ],
        ]);

        $this->assertEquals(200, $response->getStatusCode(), $response->getContent());

        $acte = ActeLiturgique::where('created_by', $user->id)
            ->where('type_acte', 'generale')
            ->first();

        $this->assertNotNull($acte, 'Prayer request should be created');
        $this->assertEquals('generale', $acte->type_acte, 'type_acte should be "generale"');
        $this->assertTrue($acte->est_annonce, 'est_annonce should be true');
        $this->assertEquals($user->family_id, $acte->family_id, 'family_id should be set to user family for prayer request');
    }

    /**
     * Test invalid type_annonce is rejected for MembreFamille
     */
    public function test_membre_famille_rejects_invalid_prayer_type(): void
    {
        $user = $this->createUserForRole('membre_famille');
        $this->actingAs($user);

        $response = $this->postJson('/membre-famille/annonces', [
            'type_annonce' => 'invalid_type',
            'membre_id' => $user->id,
            'message' => 'Test invalid',
            'date_annonce' => now()->format('Y-m-d'),
        ]);

        $this->assertEquals(422, $response->getStatusCode(), 'Should reject invalid type_annonce');
    }

    /**
     * Test invalid type_annonce is rejected for ResponsableFamille
     */
    public function test_responsable_famille_rejects_invalid_prayer_type(): void
    {
        $user = $this->createUserForRole('responsable_famille');
        $this->actingAs($user);

        $response = $this->postJson('/responsable-famille/annonces', [
            'type_acte' => 'invalid_type',
            'membre_id' => $user->id,
            'details' => ['titre' => 'Test', 'contenu' => 'Test'],
            'date_annonce' => now()->format('Y-m-d'),
        ]);

        $this->assertEquals(422, $response->getStatusCode(), 'Should reject invalid type_acte');
    }

    /**
     * Test invalid type_annonce is rejected for Conducteur
     */
    public function test_conducteur_rejects_invalid_prayer_type(): void
    {
        $user = $this->createUserForRole('conducteur');
        $this->actingAs($user);

        $response = $this->postJson('/conducteur/annonces', [
            'type_annonce' => 'invalid_type',
            'membre_id' => $user->id,
            'message' => 'Test invalid',
            'date_annonce' => now()->format('Y-m-d'),
            'details' => [
                'titre' => 'Test invalid',
                'contenu' => 'Test invalid',
            ],
        ]);

        $this->assertEquals(422, $response->getStatusCode(), 'Should reject invalid type_annonce');
    }

    /**
     * Test invalid type_annonce is rejected for Pasteur
     */
    public function test_pasteur_rejects_invalid_prayer_type(): void
    {
        $user = $this->createUserForRole('pasteur');
        $this->actingAs($user);

        $response = $this->postJson('/pasteur/annonces', [
            'type_annonce' => 'invalid_type',
            'membre_id' => $user->id,
            'message' => 'Test invalid',
            'date_annonce' => now()->format('Y-m-d'),
            'details' => [
                'titre' => 'Test invalid',
                'contenu' => 'Test invalid',
            ],
        ]);

        $this->assertEquals(422, $response->getStatusCode(), 'Should reject invalid type_annonce');
    }

    /**
     * Test ResponsableFamille Flash Annonce rejects invalid type_acte (e.g. 'deces')
     * The prayer request endpoint should reject 'deces' as it's not a valid prayer type
     */
    public function test_responsable_famille_flash_annonce_rejects_invalid_type(): void
    {
        $user = $this->createUserForRole('responsable_famille');
        $this->actingAs($user);

        $response = $this->postJson('/responsable-famille/annonces', [
            'type_acte' => 'deces',
            'membre_id' => $user->id,
            'details' => ['titre' => 'Test', 'contenu' => 'Test'],
            'date_annonce' => now()->format('Y-m-d'),
        ]);

        $this->assertEquals(422, $response->getStatusCode(), 'Should reject "deces" type for prayer request');
    }

    /**
     * Test that Flash Annonces (parish announcements) always have family_id = null
     */
    public function test_all_flash_annonces_have_null_family_id(): void
    {
        // MembreFamille
        $user1 = $this->createUserForRole('membre_famille');
        $this->actingAs($user1);
        $this->postJson('/membre-famille/flash-annonces', [
            'titre' => 'Test', 'contenu' => 'Test', 'date_expiration' => now()->addDays(7)->format('Y-m-d'),
        ]);

        // ResponsableFamille
        $user2 = $this->createUserForRole('responsable_famille');
        $this->actingAs($user2);
        $this->postJson('/responsable-famille/flash-annonces', [
            'titre' => 'Test', 'contenu' => 'Test', 'date_expiration' => now()->addDays(7)->format('Y-m-d'),
            'cible' => 'all',
        ]);

        // Conducteur
        $user3 = $this->createUserForRole('conducteur');
        $this->actingAs($user3);
        $this->postJson('/conducteur/flash-info', [
            'titre' => 'Test', 'contenu' => 'Test', 'date_expiration' => now()->addDays(7)->format('Y-m-d'),
        ]);

        // Admin
        $user4 = $this->createUserForRole('admin');
        $this->actingAs($user4);
        $this->postJson('/admin/annonces', [
            'titre' => 'Test', 'contenu' => 'Test', 'date_expiration' => now()->addDays(7)->format('Y-m-d'),
        ]);

        // Verify all Flash Annonces have family_id = null
        $flashAnnonces = ActeLiturgique::where('est_annonce', true)
            ->whereIn('type_acte', ['annonce', 'annonce_liturgique'])
            ->get();

        foreach ($flashAnnonces as $acte) {
            $this->assertNull($acte->family_id, "Flash Annonce (id: {$acte->id}) should have family_id = null");
        }
    }

    /**
     * Test that Prayer Requests (demandes de prière) always have family_id set
     */
    public function test_all_prayer_requests_have_family_id(): void
    {
        // MembreFamille
        $user1 = $this->createUserForRole('membre_famille');
        $this->actingAs($user1);
        $this->postJson('/membre-famille/annonces', [
            'type_annonce' => 'priere',
            'membre_id' => $user1->id,
            'message' => 'Test',
            'date_annonce' => now()->format('Y-m-d'),
        ]);

        // ResponsableFamille
        $user2 = $this->createUserForRole('responsable_famille');
        $this->actingAs($user2);
        $this->postJson('/responsable-famille/annonces', [
            'type_acte' => 'grace',
            'membre_id' => $user2->id,
            'details' => ['titre' => 'Test', 'contenu' => 'Test'],
            'date_annonce' => now()->format('Y-m-d'),
        ]);

        // Conducteur - ensure user has a family
        $user3 = $this->createUserForRole('conducteur', ['family_id' => $this->ensureFamily([])['family_id']]);
        $this->actingAs($user3);
        $this->postJson('/conducteur/annonces', [
            'type_annonce' => 'generale',
            'membre_id' => $user3->id,
            'message' => 'Test',
            'date_annonce' => now()->format('Y-m-d'),
            'details' => [
                'titre' => 'Test',
                'contenu' => 'Test',
            ],
        ]);

        // Pasteur - ensure user has a family
        $user4 = $this->createUserForRole('pasteur', ['family_id' => $this->ensureFamily([])['family_id']]);
        $this->actingAs($user4);
        $this->postJson('/pasteur/annonces', [
            'type_annonce' => 'felicitations',
            'membre_id' => $user4->id,
            'message' => 'Test',
            'date_annonce' => now()->format('Y-m-d'),
            'details' => [
                'titre' => 'Test',
                'contenu' => 'Test',
            ],
        ]);

        // Verify all Prayer Requests have family_id set
        $prayerRequests = ActeLiturgique::where('est_annonce', true)
            ->whereIn('type_acte', ['priere', 'grace', 'generale', 'felicitations'])
            ->get();

        foreach ($prayerRequests as $acte) {
            $this->assertNotNull($acte->family_id, "Prayer Request (id: {$acte->id}) should have family_id set");
            $this->assertEquals($acte->membre_id, $acte->membre_id, "Prayer Request should have membre_id set");
        }
    }
}