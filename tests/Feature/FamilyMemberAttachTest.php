<?php

namespace Tests\Feature;

use App\Models\ClassTransferRequest;
use App\Models\Classe;
use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class FamilyMemberAttachTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Les rôles sont gérés via l'enum role sur le modèle User, pas besoin de seeder
    }

    /**
     * Test qu'un responsable de famille peut demander le rattachement d'un membre vers une famille existante
     */
    public function test_responsable_famille_peut_demander_rattachement(): void
    {
        $classe = Classe::factory()->create(['nom' => 'Classe Test']);

        // Famille source
        $responsableSource = User::factory()->create([
            'classe_id' => $classe->id,
            'role' => 'responsable_famille',
            'is_family_responsible' => true,
            'date_naissance' => now()->subYears(30),
        ]);

        $familleSource = Family::factory()->create([
            'classe_id' => $classe->id,
            'responsable_id' => $responsableSource->id,
            'nom' => 'Famille Source',
        ]);

        $responsableSource->update(['family_id' => $familleSource->id]);

        // Famille cible (existante)
        $responsableCible = User::factory()->create([
            'classe_id' => $classe->id,
            'role' => 'responsable_famille',
            'is_family_responsible' => true,
            'date_naissance' => now()->subYears(35),
        ]);

        $familleCible = Family::factory()->create([
            'classe_id' => $classe->id,
            'responsable_id' => $responsableCible->id,
            'nom' => 'Famille Cible',
        ]);

        $responsableCible->update(['family_id' => $familleCible->id]);

        // Membre à rattacher
        $membre = User::factory()->create([
            'classe_id' => $classe->id,
            'family_id' => $familleSource->id,
            'role' => 'membre_famille',
            'is_family_responsible' => false,
            'date_naissance' => now()->subYears(25),
        ]);

        Auth::login($responsableSource);

        $response = $this->post('/responsable-famille/transferts', [
            'type' => 'member_attach',
            'transfer_mode' => 'internal',
            'user_id' => $membre->id,
            'target_family_id' => $familleCible->id,
            'reason' => 'Mariage',
            'motif_type' => 'mariage',
        ]);

        $response->assertRedirect('/responsable-famille/transferts');
        $response->assertSessionHas('success');

        $transfer = ClassTransferRequest::where('type', 'member_attach')->first();
        $this->assertNotNull($transfer);
        $this->assertEquals('member_attach', $transfer->type);
        $this->assertEquals('EN_ATTENTE_SOURCE', $transfer->status);
        $this->assertEquals($membre->id, $transfer->membre_id);
        $this->assertEquals($familleSource->id, $transfer->famille_id);
        $this->assertEquals($familleCible->id, $transfer->target_family_id);
    }

    /**
     * Test que la famille cible doit être différente de la famille source
     */
    public function test_famille_cible_doit_etre_differente_source(): void
    {
        $classe = Classe::factory()->create();
        $responsable = User::factory()->create([
            'classe_id' => $classe->id,
            'role' => 'responsable_famille',
            'is_family_responsible' => true,
        ]);

        $famille = Family::factory()->create([
            'classe_id' => $classe->id,
            'responsable_id' => $responsable->id,
        ]);

        $responsable->update(['family_id' => $famille->id]);

        $membre = User::factory()->create([
            'classe_id' => $classe->id,
            'family_id' => $famille->id,
            'role' => 'membre_famille',
        ]);

        Auth::login($responsable);

        $response = $this->post('/responsable-famille/transferts', [
            'type' => 'member_attach',
            'transfer_mode' => 'internal',
            'user_id' => $membre->id,
            'target_family_id' => $famille->id, // même famille = erreur
            'reason' => 'Test',
        ]);

        $response->assertSessionHas('error');
        $this->assertStringContainsString('différente', $response->getSession()->get('error'));
    }

    /**
     * Test qu'un conducteur valide le rattachement même classe (exécution directe)
     */
    public function test_conducteur_valide_rattachement_meme_classe_execution_directe(): void
    {
        $classe = Classe::factory()->create(['nom' => 'Classe Test']);

        $conducteur = User::factory()->create([
            'classe_id' => $classe->id,
            'role' => 'conducteur',
        ]);

        // Famille source
        $responsableSource = User::factory()->create([
            'classe_id' => $classe->id,
            'role' => 'responsable_famille',
            'is_family_responsible' => true,
        ]);

        $familleSource = Family::factory()->create([
            'classe_id' => $classe->id,
            'responsable_id' => $responsableSource->id,
            'nom' => 'Famille Source',
        ]);

        $responsableSource->update(['family_id' => $familleSource->id]);

        // Famille cible
        $responsableCible = User::factory()->create([
            'classe_id' => $classe->id,
            'role' => 'responsable_famille',
            'is_family_responsible' => true,
        ]);

        $familleCible = Family::factory()->create([
            'classe_id' => $classe->id,
            'responsable_id' => $responsableCible->id,
            'nom' => 'Famille Cible',
        ]);

        $responsableCible->update(['family_id' => $familleCible->id]);

        $membre = User::factory()->create([
            'classe_id' => $classe->id,
            'family_id' => $familleSource->id,
            'role' => 'membre_famille',
            'is_family_responsible' => false,
        ]);

        $transfer = ClassTransferRequest::create([
            'famille_id' => $familleSource->id,
            'membre_id' => $membre->id,
            'source_class_id' => $classe->id,
            'target_class_id' => $classe->id, // même classe
            'target_family_id' => $familleCible->id,
            'type' => 'member_attach',
            'transfer_mode' => 'internal',
            'reason' => 'Mariage',
            'status' => 'EN_ATTENTE_SOURCE',
            'reference' => ClassTransferRequest::generateReference(),
            'created_by_id' => $responsableSource->id,
        ]);

        Auth::login($conducteur);

        $response = $this->post("/conducteur/transferts/{$transfer->id}/approve-source");

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $transfer->refresh();
        $this->assertEquals('TERMINEE', $transfer->status);

        // Vérifier que le membre est maintenant dans la famille cible
        $membre->refresh();
        $this->assertEquals($familleCible->id, $membre->family_id);
        $this->assertEquals('membre_famille', $membre->role);
        $this->assertFalse($membre->is_family_responsible);

        // Traçabilité sur les familles
        $familleSource->refresh();
        $familleCible->refresh();
        $this->assertEquals($familleCible->id, $familleSource->transferred_to_family_id);
        $this->assertEquals($familleSource->id, $familleCible->transfer_origin_family_id);
    }
}