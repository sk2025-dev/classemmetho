<?php

namespace Tests\Feature;

use App\Models\ActeLiturgique;
use App\Models\User;
use App\Models\Family;
use App\Models\Classe;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MariageCeremonyTest extends TestCase
{
    use RefreshDatabase;

    private User $responsableFamille;
    private User $membre;
    private User $conducteur;
    private User $pasteur;
    private Family $family;
    private Classe $classe;
    private ActeLiturgique $acteMariage;
    private string $futureDate;

    protected function setUp(): void
    {
        parent::setUp();

        // Date future dynamique pour éviter les erreurs "date dans le passé"
        $this->futureDate = Carbon::now()->addMonths(2)->format('Y-m-d');

        $this->family = Family::factory()->create(['nom' => 'Famille Mariage']);
        $this->classe = Classe::factory()->create(['nom' => 'Classe Test']);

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

        $this->conducteur = User::factory()->create([
            'role' => 'conducteur',
            'classe_id' => $this->classe->id,
        ]);

        $this->pasteur = User::factory()->create([
            'role' => 'pasteur',
        ]);

        $this->acteMariage = ActeLiturgique::create([
            'type_acte' => 'mariage',
            'statut' => 'VALIDEE',
            'membre_id' => $this->membre->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsableFamille->id,
            'pasteur_id' => $this->pasteur->id,
            'reference' => 'ACT-MARIAGE-TEST-001',
            'details' => [
                'conjoint_1' => 'Jean Dupont',
                'conjoint_2' => 'Marie Martin',
                'conjoint_prenom' => 'Jean',
                'conjoint_nom' => 'Dupont',
                'epoux_prenom' => 'Jean',
                'epoux_nom' => 'Dupont',
                'fiancee_baptisee' => 'oui',
                'fiancee_date_bapteme' => '2000-01-01',
                'fiancee_lieu_bapteme' => 'Église Saint-Pierre',
            ],
        ]);
    }

    public function test_responsable_peut_choisir_date_apres_validation_pastorale()
    {
        $this->assertEquals('VALIDEE', $this->acteMariage->statut);
        $this->assertNotNull($this->acteMariage->pasteur_id);

        $response = $this->actingAs($this->responsableFamille)
            ->putJson("/responsable-famille/liturgie/{$this->acteMariage->id}/ceremonie", [
                'date_souhaitee' => $this->futureDate,
                'ceremonie_creneau' => 'matin',
                'lieu_ceremonie' => 'Église Saint-Pierre',
                'temoin_homme' => 'Pierre Durand',
                'temoin_femme' => 'Sophie Bernard',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->acteMariage->refresh();
        $details = $this->acteMariage->details;

        $this->assertEquals($this->futureDate, $details['date_souhaitee']);
        $this->assertEquals('matin', $details['ceremonie_creneau']);
        $this->assertEquals('Église Saint-Pierre', $details['lieu_ceremonie']);
        $this->assertEquals('CEREMONIE_SOUMISE_AU_CONDUCTEUR', $details['ceremonie_statut']);
    }

    public function test_responsable_ne_peut_pas_choisir_date_avant_validation()
    {
        $acteEnAttente = \App\Models\ActeLiturgique::create([
            'type_acte' => 'mariage',
            'statut' => 'SOUMISE',
            'membre_id' => $this->membre->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsableFamille->id,
            'reference' => 'ACT-MARIAGE-ATTENTE-001',
            'details' => [],
        ]);

        $response = $this->actingAs($this->responsableFamille)
            ->putJson("/responsable-famille/liturgie/{$acteEnAttente->id}/ceremonie", [
                'date_souhaitee' => $this->futureDate,
                'ceremonie_creneau' => 'matin',
                'lieu_ceremonie' => 'Église Saint-Pierre',
                'temoin_homme' => 'Pierre Durand',
                'temoin_femme' => 'Sophie Bernard',
            ]);

        $response->assertStatus(422)
            ->assertJson(['success' => false])
            ->assertJsonPath('message', 'La date de cérémonie ne peut être choisie qu\'après validation pastorale du dossier.');
    }

    public function test_conflit_creneau_meme_date_meme_creneau_rejete()
    {
        $acte1 = ActeLiturgique::create([
            'type_acte' => 'mariage',
            'statut' => 'VALIDEE',
            'membre_id' => $this->membre->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsableFamille->id,
            'pasteur_id' => $this->pasteur->id,
            'reference' => 'ACT-MARIAGE-001',
            'date_souhaitee' => $this->futureDate,
            'details' => [
                'ceremonie_creneau' => 'matin',
                'lieu_ceremonie' => 'Église Saint-Pierre',
                'ceremonie_statut' => 'CEREMONIE_SOUMISE_AU_CONDUCTEUR',
            ],
        ]);

        $membre2 = User::factory()->create([
            'role' => 'membre_famille',
            'family_id' => $this->family->id,
            'classe_id' => $this->classe->id,
        ]);

        $acte2 = ActeLiturgique::create([
            'type_acte' => 'mariage',
            'statut' => 'VALIDEE',
            'membre_id' => $membre2->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsableFamille->id,
            'pasteur_id' => $this->pasteur->id,
            'reference' => 'ACT-MARIAGE-002',
            'details' => [],
        ]);

        $response = $this->actingAs($this->responsableFamille)
            ->putJson("/responsable-famille/liturgie/{$acte2->id}/ceremonie", [
                'date_souhaitee' => $this->futureDate,
                'ceremonie_creneau' => 'matin',
                'lieu_ceremonie' => 'Église Saint-Paul',
                'temoin_homme' => 'Paul Martin',
                'temoin_femme' => 'Julie Petit',
            ]);

        $response->assertStatus(422)
            ->assertJson(['success' => false])
            ->assertJsonPath('message', 'Ce créneau est déjà réservé pour cette date. Choisissez un autre créneau.');
    }

    public function test_meme_date_different_creneau_autorise()
    {
        $acte1 = ActeLiturgique::create([
            'type_acte' => 'mariage',
            'statut' => 'VALIDEE',
            'membre_id' => $this->membre->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsableFamille->id,
            'pasteur_id' => $this->pasteur->id,
            'reference' => 'ACT-MARIAGE-003',
            'date_souhaitee' => $this->futureDate,
            'details' => [
                'ceremonie_creneau' => 'matin',
                'lieu_ceremonie' => 'Église Saint-Pierre',
                'ceremonie_statut' => 'CEREMONIE_SOUMISE_AU_CONDUCTEUR',
            ],
        ]);

        $membre2 = User::factory()->create([
            'role' => 'membre_famille',
            'family_id' => $this->family->id,
            'classe_id' => $this->classe->id,
        ]);

        $acte2 = ActeLiturgique::create([
            'type_acte' => 'mariage',
            'statut' => 'VALIDEE',
            'membre_id' => $membre2->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsableFamille->id,
            'pasteur_id' => $this->pasteur->id,
            'reference' => 'ACT-MARIAGE-004',
            'details' => [],
        ]);

        $response = $this->actingAs($this->responsableFamille)
            ->putJson("/responsable-famille/liturgie/{$acte2->id}/ceremonie", [
                'date_souhaitee' => $this->futureDate,
                'ceremonie_creneau' => 'apres_midi',
                'lieu_ceremonie' => 'Église Saint-Paul',
                'temoin_homme' => 'Paul Martin',
                'temoin_femme' => 'Julie Petit',
            ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $acte2->refresh();
        $this->assertEquals('apres_midi', $acte2->details['ceremonie_creneau']);
    }

    public function test_temoins_obligatoires_pour_choix_date()
    {
        $response = $this->actingAs($this->responsableFamille)
            ->putJson("/responsable-famille/liturgie/{$this->acteMariage->id}/ceremonie", [
                'date_souhaitee' => $this->futureDate,
                'ceremonie_creneau' => 'matin',
                'lieu_ceremonie' => 'Église Saint-Pierre',
            ]);

        $response->assertStatus(422)
            ->assertJson(['success' => false])
            ->assertJsonPath('message', 'Renseignez la date, le créneau, le lieu de la cérémonie ainsi que les deux témoins.');
    }

    public function test_lieu_ceremonie_obligatoire()
    {
        $response = $this->actingAs($this->responsableFamille)
            ->putJson("/responsable-famille/liturgie/{$this->acteMariage->id}/ceremonie", [
                'date_souhaitee' => $this->futureDate,
                'ceremonie_creneau' => 'matin',
                'temoin_homme' => 'Pierre Durand',
                'temoin_femme' => 'Sophie Bernard',
            ]);

        $response->assertStatus(422)
            ->assertJson(['success' => false]);
    }
}