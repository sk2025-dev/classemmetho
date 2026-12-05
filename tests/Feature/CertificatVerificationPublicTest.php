<?php

namespace Tests\Feature;

use App\Models\ActeLiturgique;
use App\Models\User;
use App\Models\Family;
use App\Models\Classe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CertificatVerificationPublicTest extends TestCase
{
    use RefreshDatabase;

    private User $pasteur;
    private User $conducteur;
    private User $membre;
    private User $responsableFamille;
    private Family $family;
    private Classe $classe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->family = Family::factory()->create(['nom' => 'Famille Test']);
        $this->classe = Classe::factory()->create(['nom' => 'Classe Test']);

        $this->pasteur = User::factory()->create(['role' => 'pasteur']);
        $this->conducteur = User::factory()->create([
            'role' => 'conducteur',
            'classe_id' => $this->classe->id,
        ]);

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

    private function createActeBapteme(array $overrides = []): ActeLiturgique
    {
        return ActeLiturgique::create(array_merge([
            'type_acte' => 'bapteme',
            'statut' => 'VALIDEE',
            'membre_id' => $this->membre->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsableFamille->id,
            'pasteur_id' => $this->pasteur->id,
            'reference' => 'ACT-BAPTEME-TEST-' . uniqid(),
            'details' => ['fiche_bapteme_envoyee' => true],
        ], $overrides));
    }

    private function createActeMariage(array $overrides = []): ActeLiturgique
    {
        return ActeLiturgique::create(array_merge([
            'type_acte' => 'mariage',
            'statut' => 'VALIDEE',
            'membre_id' => $this->membre->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsableFamille->id,
            'pasteur_id' => $this->pasteur->id,
            'reference' => 'ACT-MARIAGE-TEST-' . uniqid(),
            'details' => [
                'ceremonie_statut' => 'CEREMONIE_VALIDEE_PAR_PASTEUR',
                'date_souhaitee' => '2026-06-15',
                'ceremonie_creneau' => 'matin',
                'lieu_ceremonie' => 'Église Saint-Pierre',
            ],
        ], $overrides));
    }

    public function test_reference_valide_bapteme_retourne_200_avec_donnees()
    {
        $acte = $this->createActeBapteme();

        $response = $this->get("/certificat/verification/{$acte->reference}");

        $response->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Public/CertificatVerification')
                ->where('found', true)
                ->where('verifiable', true)
                ->where('reference', $acte->reference)
                ->where('type_acte', 'bapteme')
                ->where('statut', 'VALIDEE')
            );
    }

    public function test_reference_valide_mariage_avec_ceremonie_validee_retourne_200()
    {
        $acte = $this->createActeMariage();

        $response = $this->get("/certificat/verification/{$acte->reference}");

        $response->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Public/CertificatVerification')
                ->where('found', true)
                ->where('verifiable', true)
                ->where('reference', $acte->reference)
                ->where('type_acte', 'mariage')
            );
    }

    public function test_reference_invalide_retourne_200_avec_found_false()
    {
        $response = $this->get('/certificat/verification/ACT-INEXISTANT-999');

        $response->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Public/CertificatVerification')
                ->where('found', false)
                ->where('reference', 'ACT-INEXISTANT-999')
            );
    }

    public function test_bapteme_sans_validation_pastorale_non_verifiable()
    {
        $acte = $this->createActeBapteme(['statut' => 'SOUMISE', 'pasteur_id' => null]);

        $response = $this->get("/certificat/verification/{$acte->reference}");

        $response->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Public/CertificatVerification')
                ->where('found', true)
                ->where('verifiable', false)
                ->where('not_verifiable_reason', 'Ce certificat n\'a pas encore été validé par le pasteur.')
            );
    }

    public function test_bapteme_valide_sans_fiche_envoyee_non_verifiable()
    {
        $acte = $this->createActeBapteme(['details' => ['fiche_bapteme_envoyee' => false]]);

        $response = $this->get("/certificat/verification/{$acte->reference}");

        $response->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Public/CertificatVerification')
                ->where('found', true)
                ->where('verifiable', false)
                ->where('not_verifiable_reason', "Le certificat de baptême est disponible uniquement après l'envoi de la fiche liste baptêmes.")
            );
    }

    public function test_mariage_sans_ceremonie_validee_non_verifiable()
    {
        $acte = $this->createActeMariage(['details' => [
            'ceremonie_statut' => 'CEREMONIE_SOUMISE_AU_CONDUCTEUR',
            'date_souhaitee' => '2026-06-15',
            'ceremonie_creneau' => 'matin',
            'lieu_ceremonie' => 'Église Saint-Pierre',
        ]]);

        $response = $this->get("/certificat/verification/{$acte->reference}");

        $response->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Public/CertificatVerification')
                ->where('found', true)
                ->where('verifiable', false)
                ->where('not_verifiable_reason', "La date de cérémonie n'a pas encore été validée par le pasteur.")
            );
    }

    public function test_type_acte_sans_certificat_non_verifiable()
    {
        $acte = ActeLiturgique::create([
            'type_acte' => 'naissance',
            'statut' => 'VALIDEE',
            'membre_id' => $this->membre->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsableFamille->id,
            'pasteur_id' => $this->pasteur->id,
            'reference' => 'ACT-NAISSANCE-TEST-' . uniqid(),
            'details' => [],
        ]);

        $response = $this->get("/certificat/verification/{$acte->reference}");

        $response->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Public/CertificatVerification')
                ->where('found', true)
                ->where('verifiable', false)
                ->where('not_verifiable_reason', "Seuls les actes de baptême et de mariage disposent d'un certificat vérifiable.")
            );
    }

    public function test_certificat_refuse_non_verifiable()
    {
        $acte = $this->createActeBapteme(['statut' => 'REFUSEE_PAR_PASTEUR']);

        $response = $this->get("/certificat/verification/{$acte->reference}");

        $response->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Public/CertificatVerification')
                ->where('found', true)
                ->where('verifiable', false)
            );
    }

    public function test_donnees_exposees_sont_publiques_seulement()
    {
        $acte = $this->createActeBapteme([
            'membre_id' => $this->membre->id,
            'details' => [
                'telephone' => '0102030405',
                'adresse' => '123 Rue Test',
            ],
        ]);

        $response = $this->get("/certificat/verification/{$acte->reference}");

        $response->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->has('membre', fn ($membre) => $membre
                    ->where('prenom', $this->membre->prenom)
                    ->where('nom', $this->membre->nom)
                    ->missing('telephone')
                    ->missing('adresse')
                    ->missing('email')
                )
            );
    }

    public function test_route_named_correctement()
    {
        $acte = $this->createActeBapteme();

        $response = $this->get(route('certificat.verification', ['reference' => $acte->reference]));

        $response->assertStatus(200);
    }
}