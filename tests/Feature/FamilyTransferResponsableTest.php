<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Mockery;
use Tests\Feature\Roles\RoleTestCase;
use Tests\Traits\TestsRoleAccess;

class FamilyTransferResponsableTest extends RoleTestCase
{
    use TestsRoleAccess;

    public function test_transfer_responsable_changes_roles_and_permissions(): void
    {
        $oldResponsable = User::factory()->responsableFamille()->create();
        $family = $oldResponsable->family;
        $family->update(['responsable_id' => $oldResponsable->id]);

        $newResponsable = User::factory()->membreFamille()->create([
            'family_id' => $family->id,
            'date_naissance' => now()->subYears(25),
        ]);

        User::factory()->membreFamille()->create([
            'family_id' => $family->id,
            'date_naissance' => now()->subYears(30),
        ]);

        Notification::fake();

        $response = $this->actingAs($oldResponsable)
            ->postJson('/responsable-famille/family/transfer-responsable', [
                'new_responsable_id' => $newResponsable->id,
            ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['message']);

        $this->assertEquals('membre_famille', $oldResponsable->fresh()->role);
        $this->assertFalse($oldResponsable->fresh()->is_family_responsible);

        $this->assertEquals('responsable_famille', $newResponsable->fresh()->role);
        $this->assertTrue($newResponsable->fresh()->is_family_responsible);

        $this->assertEquals($newResponsable->id, $family->fresh()->responsable_id);

        $this->actingAs($oldResponsable->fresh())
            ->get('/responsable-famille/members/create?family_id=' . $family->id)
            ->assertStatus(403);

        $this->actingAs($newResponsable->fresh())
            ->get('/responsable-famille/members/create?family_id=' . $family->id)
            ->assertStatus(200);

        Notification::assertSentTo($newResponsable, \App\Notifications\NewFamilyResponsableNotification::class);
    }

    public function test_transfer_responsable_blocked_when_no_other_adult_remains(): void
    {
        $oldResponsable = User::factory()->responsableFamille()->create();
        $family = $oldResponsable->family;
        $family->update(['responsable_id' => $oldResponsable->id]);

        User::factory()->membreFamille()->create([
            'family_id' => $family->id,
            'date_naissance' => now()->subYears(10),
        ]);

        $newResponsable = User::factory()->membreFamille()->create([
            'family_id' => $family->id,
            'date_naissance' => now()->subYears(25),
        ]);

        $response = $this->actingAs($oldResponsable)
            ->postJson('/responsable-famille/family/transfer-responsable', [
                'new_responsable_id' => $newResponsable->id,
            ]);

        $response->assertStatus(422)
            ->assertJson(['warning' => true]);

        $this->assertEquals('responsable_famille', $oldResponsable->fresh()->role);
        $this->assertEquals('membre_famille', $newResponsable->fresh()->role);
    }

    public function test_transfer_responsable_blocked_if_not_same_family(): void
    {
        $oldResponsable = User::factory()->responsableFamille()->create();
        $family = $oldResponsable->family;
        $family->update(['responsable_id' => $oldResponsable->id]);

        $otherFamily = Family::factory()->create();
        $outsider = User::factory()->membreFamille()->create([
            'family_id' => $otherFamily->id,
            'date_naissance' => now()->subYears(25),
        ]);

        $response = $this->actingAs($oldResponsable)
            ->postJson('/responsable-famille/family/transfer-responsable', [
                'new_responsable_id' => $outsider->id,
            ]);

        $response->assertStatus(422);
    }

    public function test_transfer_responsable_blocked_if_minor(): void
    {
        $oldResponsable = User::factory()->responsableFamille()->create();
        $family = $oldResponsable->family;
        $family->update(['responsable_id' => $oldResponsable->id]);

        User::factory()->membreFamille()->create([
            'family_id' => $family->id,
            'date_naissance' => now()->subYears(30),
        ]);

        $minor = User::factory()->membreFamille()->create([
            'family_id' => $family->id,
            'date_naissance' => now()->subYears(10),
        ]);

        $response = $this->actingAs($oldResponsable)
            ->postJson('/responsable-famille/family/transfer-responsable', [
                'new_responsable_id' => $minor->id,
            ]);

        $response->assertStatus(422);
    }

    public function test_transfer_responsable_blocked_if_transfer_locked(): void
    {
        $oldResponsable = User::factory()->responsableFamille()->create();
        $family = $oldResponsable->family;
        $family->update(['responsable_id' => $oldResponsable->id]);

        $this->mock(\App\Services\TransferWorkflowService::class, function ($mock) use ($family) {
            $mock->shouldReceive('isTransferLocked')
                ->with(Mockery::on(fn($f) => $f->id === $family->id))
                ->andReturn(true);
        });

        $newResponsable = User::factory()->membreFamille()->create([
            'family_id' => $family->id,
            'date_naissance' => now()->subYears(25),
        ]);

        User::factory()->membreFamille()->create([
            'family_id' => $family->id,
            'date_naissance' => now()->subYears(30),
        ]);

        $response = $this->actingAs($oldResponsable)
            ->postJson('/responsable-famille/family/transfer-responsable', [
                'new_responsable_id' => $newResponsable->id,
            ]);

        $response->assertStatus(422);
    }
}