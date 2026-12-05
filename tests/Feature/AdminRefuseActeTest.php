<?php

namespace Tests\Feature;

use App\Models\ActeLiturgique;
use App\Models\User;
use App\Models\Family;
use App\Models\Classe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminRefuseActeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $responsableFamille;
    private User $membre;
    private Family $family;
    private Classe $classe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->family = Family::factory()->create(['nom' => 'Famille Test']);
        $this->classe = Classe::factory()->create(['nom' => 'Classe Test']);

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->responsableFamille = User::factory()->create([
            'role' => 'responsable_famille',
            'family_id' => $this->family->id,
            'classe_id' => $this->classe->id,
        ]);

        $this->membre = User::factory()->create([
            'role' => 'membre_famille',
            'family_id' => $this->family->id,
            'classe_id' => $this->classe->id,
        ]);
    }

    public function test_admin_peut_refuser_acte_avec_motif()
    {
        $acte = ActeLiturgique::create([
            'type_acte' => 'naissance',
            'statut' => 'VALIDEE',
            'membre_id' => $this->membre->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsableFamille->id,
            'pasteur_id' => User::factory()->create(['role' => 'pasteur'])->id,
            'reference' => 'ACT-ADMIN-REFUSE-001',
            'details' => [],
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/admin/liturgie/{$acte->id}/refuse", [
                'statut' => 'REFUSEE_PAR_ADMIN',
                'commentaire' => 'Dossier incomplet - pièces manquantes',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonPath('message', 'Acte refusé par l\'administrateur.');

        $acte->refresh();
        $this->assertEquals('REFUSEE_PAR_ADMIN', $acte->statut);
        $this->assertStringContainsString('Dossier incomplet', $acte->note_admin);
    }

    public function test_admin_refus_sans_motif_rejete()
    {
        $acte = ActeLiturgique::create([
            'type_acte' => 'naissance',
            'statut' => 'VALIDEE',
            'membre_id' => $this->membre->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsableFamille->id,
            'pasteur_id' => User::factory()->create(['role' => 'pasteur'])->id,
            'reference' => 'ACT-ADMIN-REFUSE-002',
            'details' => [],
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/admin/liturgie/{$acte->id}/refuse", [
                'statut' => 'REFUSEE_PAR_ADMIN',
                'commentaire' => '',
            ]);

        $response->assertStatus(422)
            ->assertJson(['success' => false])
            ->assertJsonPath('errors.commentaire.0', 'Le motif est obligatoire en cas de refus.');
    }

    public function test_admin_refus_envoie_email_au_createur()
    {
        $acte = ActeLiturgique::create([
            'type_acte' => 'naissance',
            'statut' => 'VALIDEE',
            'membre_id' => $this->membre->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsableFamille->id,
            'pasteur_id' => User::factory()->create(['role' => 'pasteur'])->id,
            'reference' => 'ACT-ADMIN-REFUSE-003',
            'details' => [],
        ]);

        $this->actingAs($this->admin)
            ->postJson("/admin/liturgie/{$acte->id}/refuse", [
                'statut' => 'REFUSEE_PAR_ADMIN',
                'commentaire' => 'Dossier incomplet',
            ]);

        // Vérifier que la notification a été créée
        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->responsableFamille->id,
            'subject' => 'Votre demande a été refusée',
        ]);
    }

    public function test_admin_refus_sur_acte_deja_refuse_echoue()
    {
        $acte = ActeLiturgique::create([
            'type_acte' => 'naissance',
            'statut' => 'REFUSEE_PAR_CONDUCTEUR',
            'membre_id' => $this->membre->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsableFamille->id,
            'reference' => 'ACT-ADMIN-REFUSE-004',
            'details' => [],
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/admin/liturgie/{$acte->id}/refuse", [
                'statut' => 'REFUSEE_PAR_ADMIN',
                'commentaire' => 'Test',
            ]);

        $response->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_non_admin_ne_peut_pas_refuser()
    {
        $acte = ActeLiturgique::create([
            'type_acte' => 'naissance',
            'statut' => 'VALIDEE',
            'membre_id' => $this->membre->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsableFamille->id,
            'pasteur_id' => User::factory()->create(['role' => 'pasteur'])->id,
            'reference' => 'ACT-ADMIN-REFUSE-005',
            'details' => [],
        ]);

        $conducteur = User::factory()->create(['role' => 'conducteur']);

        $response = $this->actingAs($conducteur)
            ->postJson("/admin/liturgie/{$acte->id}/refuse", [
                'statut' => 'REFUSEE_PAR_ADMIN',
                'commentaire' => 'Test',
            ]);

        $response->assertStatus(403);
    }
}