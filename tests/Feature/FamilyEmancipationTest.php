<?php

namespace Tests\Feature;

use App\Models\ClassTransferRequest;
use App\Models\Classe;
use App\Models\Family;
use App\Models\User;
use App\Services\TransferWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class FamilyEmancipationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Les rôles sont gérés via l'enum role sur le modèle User, pas besoin de seeder
    }

    /**
     * Test qu'un responsable de famille peut demander l'émancipation d'un membre
     */
    public function test_responsable_famille_peut_demander_emancipation(): void
    {
        // Créer une classe
        $classe = Classe::factory()->create(['nom' => 'Classe Test']);

        // Créer le responsable de famille
        $responsable = User::factory()->create([
            'classe_id' => $classe->id,
            'role' => 'responsable_famille',
            'is_family_responsible' => true,
            'date_naissance' => now()->subYears(30),
        ]);

        // Créer la famille
        $famille = Family::factory()->create([
            'classe_id' => $classe->id,
            'responsable_id' => $responsable->id,
        ]);

        $responsable->update(['family_id' => $famille->id]);

        // Créer un membre majeur de la famille
        $membre = User::factory()->create([
            'classe_id' => $classe->id,
            'family_id' => $famille->id,
            'role' => 'membre_famille',
            'is_family_responsible' => false,
            'date_naissance' => now()->subYears(25),
        ]);

        // Authentifier le responsable
        Auth::login($responsable);

        // Faire la demande d'émancipation
        $response = $this->post('/responsable-famille/transferts', [
            'type' => 'member_emancipation',
            'transfer_mode' => 'internal',
            'user_id' => $membre->id,
            'target_class_id' => $classe->id, // même classe
            'reason' => 'Émancipation pour fonder sa famille',
        ]);

        $response->assertRedirect('/responsable-famille/transferts');
        $response->assertSessionHas('success');

        // Vérifier que la demande a été créée avec le bon statut
        $transfer = ClassTransferRequest::where('type', 'member_emancipation')->first();
        $this->assertNotNull($transfer);
        $this->assertEquals('member_emancipation', $transfer->type);
        $this->assertEquals('EN_ATTENTE_SOURCE', $transfer->status);
        $this->assertEquals($membre->id, $transfer->membre_id);
        $this->assertEquals($famille->id, $transfer->famille_id);
        $this->assertEquals($classe->id, $transfer->source_class_id);
        $this->assertEquals($classe->id, $transfer->target_class_id);
    }

    /**
     * Test qu'un membre mineur ne peut pas s'émanciper
     */
    public function test_membre_mineur_ne_peut_pas_s_emanciper(): void
    {
        $classe = Classe::factory()->create();
        $responsable = User::factory()->create([
            'classe_id' => $classe->id,
            'role' => 'responsable_famille',
            'is_family_responsible' => true,
            'date_naissance' => now()->subYears(30),
        ]);

        $famille = Family::factory()->create([
            'classe_id' => $classe->id,
            'responsable_id' => $responsable->id,
        ]);

        $responsable->update(['family_id' => $famille->id]);

        // Membre mineur (16 ans)
        $membreMineur = User::factory()->create([
            'classe_id' => $classe->id,
            'family_id' => $famille->id,
            'role' => 'membre_famille',
            'date_naissance' => now()->subYears(16),
        ]);

        Auth::login($responsable);

        $response = $this->post('/responsable-famille/transferts', [
            'type' => 'member_emancipation',
            'transfer_mode' => 'internal',
            'user_id' => $membreMineur->id,
            'target_class_id' => $classe->id,
            'reason' => 'Test mineur',
        ]);

        $response->assertSessionHas('error');
        $this->assertStringContainsString('majeur', $response->getSession()->get('error'));
    }

    /**
     * Test qu'un conducteur peut valider et exécuter l'émancipation (même classe = direct)
     */
    public function test_conducteur_valide_emancipation_meme_classe_execution_directe(): void
    {
        $classe = Classe::factory()->create(['nom' => 'Classe Source']);

        // Conducteur de la classe
        $conducteur = User::factory()->create([
            'classe_id' => $classe->id,
            'role' => 'conducteur',
            'date_naissance' => now()->subYears(30),
        ]);

        // Responsable famille
        $responsable = User::factory()->create([
            'classe_id' => $classe->id,
            'role' => 'responsable_famille',
            'is_family_responsible' => true,
            'date_naissance' => now()->subYears(35),
        ]);

        $famille = Family::factory()->create([
            'classe_id' => $classe->id,
            'responsable_id' => $responsable->id,
        ]);

        $responsable->update(['family_id' => $famille->id]);

        // Membre à émanciper
        $membre = User::factory()->create([
            'classe_id' => $classe->id,
            'family_id' => $famille->id,
            'role' => 'membre_famille',
            'is_family_responsible' => false,
            'date_naissance' => now()->subYears(25),
        ]);

        // Le responsable crée la demande
        $transfer = ClassTransferRequest::create([
            'famille_id' => $famille->id,
            'membre_id' => $membre->id,
            'source_class_id' => $classe->id,
            'target_class_id' => $classe->id, // même classe
            'type' => 'member_emancipation',
            'transfer_mode' => 'internal',
            'reason' => 'Émancipation test',
            'status' => 'EN_ATTENTE_SOURCE',
            'reference' => ClassTransferRequest::generateReference(),
            'created_by_id' => $responsable->id,
        ]);

        // Le conducteur valide (source)
        Auth::login($conducteur);

        $response = $this->post("/conducteur/transferts/{$transfer->id}/approve-source");

        $response->assertRedirect();
        $response->assertSessionHas('success');

        // Vérifier que le transfert est TERMINEE et exécuté
        $transfer->refresh();
        $this->assertEquals('TERMINEE', $transfer->status);
        $this->assertNotNull($transfer->validated_by_source_id);
        $this->assertEquals($conducteur->id, $transfer->validated_by_source_id);

        // Vérifier que le membre est maintenant responsable de sa nouvelle famille
        $membre->refresh();
        $this->assertTrue($membre->is_family_responsible);
        $this->assertEquals('responsable_famille', $membre->role);

        // Vérifier qu'une nouvelle famille a été créée
        $nouvelleFamille = Family::where('responsable_id', $membre->id)->first();
        $this->assertNotNull($nouvelleFamille);
        $this->assertEquals($membre->id, $nouvelleFamille->responsable_id);
        $this->assertStringStartsWith('Famille ', $nouvelleFamille->nom);
    }

    /**
     * Test qu'un conducteur peut valider l'émancipation avec changement de classe (→ EN_ATTENTE_ACCUEIL)
     */
    public function test_conducteur_valide_emancipation_changement_classe_en_attente_accueil(): void
    {
        $classeSource = Classe::factory()->create(['nom' => 'Classe Source']);
        $classeCible = Classe::factory()->create(['nom' => 'Classe Cible']);

        $conducteurSource = User::factory()->create([
            'classe_id' => $classeSource->id,
            'role' => 'conducteur',
        ]);

        $responsable = User::factory()->create([
            'classe_id' => $classeSource->id,
            'role' => 'responsable_famille',
            'is_family_responsible' => true,
        ]);

        $famille = Family::factory()->create([
            'classe_id' => $classeSource->id,
            'responsable_id' => $responsable->id,
        ]);

        $responsable->update(['family_id' => $famille->id]);

        $membre = User::factory()->create([
            'classe_id' => $classeSource->id,
            'family_id' => $famille->id,
            'role' => 'membre_famille',
            'date_naissance' => now()->subYears(25),
        ]);

        $transfer = ClassTransferRequest::create([
            'famille_id' => $famille->id,
            'membre_id' => $membre->id,
            'source_class_id' => $classeSource->id,
            'target_class_id' => $classeCible->id, // classe différente
            'type' => 'member_emancipation',
            'transfer_mode' => 'internal',
            'reason' => 'Émancipation avec changement classe',
            'status' => 'EN_ATTENTE_SOURCE',
            'reference' => ClassTransferRequest::generateReference(),
            'created_by_id' => $responsable->id,
        ]);

        Auth::login($conducteurSource);

        $response = $this->post("/conducteur/transferts/{$transfer->id}/approve-source");

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $transfer->refresh();
        // Changement de classe → EN_ATTENTE_ACCUEIL (pas TERMINEE direct)
        $this->assertEquals('EN_ATTENTE_ACCUEIL', $transfer->status);
    }
}