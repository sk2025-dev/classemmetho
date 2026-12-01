<?php

namespace Tests\Unit;

use App\Models\ActeLiturgique;
use App\Models\User;
use App\Models\Family;
use App\Models\Classe;
use App\Services\ActeLiturgiqueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActeLiturgiquePermissionTest extends TestCase
{
    use RefreshDatabase;

    private ActeLiturgiqueService $service;
    private User $membreFamille;
    private User $responsableFamille;
    private User $conducteur;
    private User $bureauConducteur;
    private User $pasteur;
    private User $admin;
    private Family $family;
    private Classe $classe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ActeLiturgiqueService::class);

        // Create family
        $this->family = Family::factory()->create(['nom' => 'Famille Test']);

        // Create classe
        $this->classe = Classe::factory()->create(['nom' => 'Classe Test']);

        // Create users with different roles
        $this->membreFamille = User::factory()->create([
            'role' => 'membre_famille',
            'family_id' => $this->family->id,
            'classe_id' => $this->classe->id,
        ]);

        $this->responsableFamille = User::factory()->create([
            'role' => 'responsable_famille',
            'family_id' => $this->family->id,
            'classe_id' => $this->classe->id,
        ]);

        $this->conducteur = User::factory()->create([
            'role' => 'conducteur',
            'classe_id' => $this->classe->id,
        ]);

        $this->bureauConducteur = User::factory()->create([
            'role' => 'bureau_conducteur',
        ]);

        $this->pasteur = User::factory()->create([
            'role' => 'pasteur',
        ]);

        $this->admin = User::factory()->create([
            'role' => 'admin',
        ]);
    }

    private function createActe(array $attributes = []): ActeLiturgique
    {
        $defaults = [
            'type_acte' => 'bapteme',
            'statut' => 'VALIDEE',
            'membre_id' => $this->membreFamille->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsableFamille->id,
            'pasteur_id' => $this->pasteur->id,
            'reference' => 'ACT-TEST-001',
            'details' => [],
        ];

        return ActeLiturgique::create(array_merge($defaults, $attributes));
    }

    public function test_admin_can_download_certificate_for_any_acte()
    {
        $acte = $this->createActe(['type_acte' => 'bapteme', 'statut' => 'SOUMISE']);

        $result = $this->service->canDownloadCertificate($this->admin, $acte);

        $this->assertTrue($result['allowed']);
        $this->assertNull($result['reason']);
    }

    /** @test */
    public function admin_can_download_fiche_for_any_acte()
    {
        $acte = $this->createActe(['type_acte' => 'naissance', 'statut' => 'SOUMISE']);

        $result = $this->service->canDownloadFiche($this->admin, $acte);

        $this->assertTrue($result['allowed']);
        $this->assertNull($result['reason']);
    }

    /** @test */
    public function responsable_famille_can_download_certificate_after_validation()
    {
        $acte = $this->createActe([
            'type_acte' => 'bapteme',
            'statut' => 'VALIDEE',
            'created_by' => $this->responsableFamille->id,
            'pasteur_id' => $this->pasteur->id,
        ]);

        $result = $this->service->canDownloadCertificate($this->responsableFamille, $acte);

        $this->assertTrue($result['allowed']);
        $this->assertNull($result['reason']);
    }

    /** @test */
    public function responsable_famille_cannot_download_certificate_before_validation()
    {
        $acte = $this->createActe([
            'type_acte' => 'bapteme',
            'statut' => 'SOUMISE',
            'created_by' => $this->responsableFamille->id,
        ]);

        $result = $this->service->canDownloadCertificate($this->responsableFamille, $acte);

        $this->assertFalse($result['allowed']);
        $this->assertStringContainsString('validation du pasteur', $result['reason']);
    }

    /** @test */
    public function membre_famille_can_download_certificate_for_own_acte()
    {
        $acte = $this->createActe([
            'type_acte' => 'bapteme',
            'statut' => 'VALIDEE',
            'membre_id' => $this->membreFamille->id,
            'pasteur_id' => $this->pasteur->id,
        ]);

        $result = $this->service->canDownloadCertificate($this->membreFamille, $acte);

        $this->assertTrue($result['allowed']);
        $this->assertNull($result['reason']);
    }

    /** @test */
    public function pasteur_cannot_download_certificate_for_own_family()
    {
        // Pasteur and membre in same family
        $pasteur = User::factory()->create([
            'role' => 'pasteur',
            'family_id' => $this->family->id,
        ]);

        $membre = User::factory()->create([
            'role' => 'membre_famille',
            'family_id' => $this->family->id,
        ]);

        $acte = ActeLiturgique::create([
            'type_acte' => 'bapteme',
            'statut' => 'VALIDEE',
            'membre_id' => $membre->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsableFamille->id,
            'pasteur_id' => $pasteur->id,
            'reference' => 'ACT-TEST-002',
            'details' => [],
        ]);

        $result = $this->service->canDownloadCertificate($pasteur, $acte);

        $this->assertFalse($result['allowed']);
        $this->assertStringContainsString('votre famille', $result['reason']);
    }

    /** @test */
    public function pasteur_cannot_download_bapteme_certificate_without_fiche_sent()
    {
        $acte = $this->createActe([
            'type_acte' => 'bapteme',
            'statut' => 'VALIDEE',
            'pasteur_id' => $this->pasteur->id,
            'details' => ['fiche_bapteme_envoyee' => false],
        ]);

        $result = $this->service->canDownloadCertificate($this->pasteur, $acte);

        $this->assertFalse($result['allowed']);
        $this->assertStringContainsString('fiche liste baptêmes', $result['reason']);
    }

    /** @test */
    public function pasteur_can_download_bapteme_certificate_after_fiche_sent()
    {
        $acte = $this->createActe([
            'type_acte' => 'bapteme',
            'statut' => 'VALIDEE',
            'pasteur_id' => $this->pasteur->id,
            'details' => ['fiche_bapteme_envoyee' => true],
        ]);

        $result = $this->service->canDownloadCertificate($this->pasteur, $acte);

        $this->assertTrue($result['allowed']);
        $this->assertNull($result['reason']);
    }

    /** @test */
    public function pasteur_cannot_download_mariage_certificate_without_ceremony_validation()
    {
        $acte = $this->createActe([
            'type_acte' => 'mariage',
            'statut' => 'VALIDEE',
            'pasteur_id' => $this->pasteur->id,
            'details' => ['ceremonie_statut' => 'CEREMONIE_SOUMISE_AU_CONDUCTEUR'],
        ]);

        $result = $this->service->canDownloadCertificate($this->pasteur, $acte);

        $this->assertFalse($result['allowed']);
        $this->assertStringContainsString('date de cérémonie', $result['reason']);
    }

    /** @test */
    public function pasteur_can_download_mariage_certificate_after_ceremony_validation()
    {
        $acte = $this->createActe([
            'type_acte' => 'mariage',
            'statut' => 'VALIDEE',
            'pasteur_id' => $this->pasteur->id,
            'details' => ['ceremonie_statut' => 'CEREMONIE_VALIDEE_PAR_PASTEUR'],
        ]);

        $result = $this->service->canDownloadCertificate($this->pasteur, $acte);

        $this->assertTrue($result['allowed']);
        $this->assertNull($result['reason']);
    }

    /** @test */
    public function conducteur_can_download_bapteme_certificate_after_validation()
    {
        $acte = $this->createActe([
            'type_acte' => 'bapteme',
            'statut' => 'VALIDEE',
            'classe_id' => $this->classe->id,
            'pasteur_id' => $this->pasteur->id,
        ]);

        $result = $this->service->canDownloadCertificate($this->conducteur, $acte);

        $this->assertTrue($result['allowed']);
        $this->assertNull($result['reason']);
    }

    /** @test */
    public function conducteur_cannot_download_bapteme_certificate_before_validation()
    {
        $acte = $this->createActe([
            'type_acte' => 'bapteme',
            'statut' => 'SOUMISE',
            'classe_id' => $this->classe->id,
        ]);

        $result = $this->service->canDownloadCertificate($this->conducteur, $acte);

        $this->assertFalse($result['allowed']);
        $this->assertStringContainsString('validation du pasteur', $result['reason']);
    }

    /** @test */
    public function conducteur_cannot_download_certificate_for_other_class()
    {
        $otherClasse = Classe::factory()->create(['nom' => 'Autre Classe']);
        $acte = $this->createActe([
            'type_acte' => 'bapteme',
            'statut' => 'VALIDEE',
            'classe_id' => $otherClasse->id,
            'pasteur_id' => $this->pasteur->id,
        ]);

        $result = $this->service->canDownloadCertificate($this->conducteur, $acte);

        $this->assertFalse($result['allowed']);
        $this->assertStringContainsString('non autorisé', $result['reason']);
    }

    /** @test */
    public function responsable_famille_can_download_naissance_fiche_after_validation()
    {
        $acte = $this->createActe([
            'type_acte' => 'naissance',
            'statut' => 'VALIDEE',
            'created_by' => $this->responsableFamille->id,
            'pasteur_id' => $this->pasteur->id,
        ]);

        $result = $this->service->canDownloadFiche($this->responsableFamille, $acte);

        $this->assertTrue($result['allowed']);
        $this->assertNull($result['reason']);
    }

    /** @test */
    public function responsable_famille_cannot_download_naissance_fiche_before_validation()
    {
        $acte = $this->createActe([
            'type_acte' => 'naissance',
            'statut' => 'SOUMISE',
            'created_by' => $this->responsableFamille->id,
        ]);

        $result = $this->service->canDownloadFiche($this->responsableFamille, $acte);

        $this->assertFalse($result['allowed']);
        $this->assertStringContainsString('validation du pasteur', $result['reason']);
    }

    /** @test */
    public function conducteur_can_download_naissance_fiche_early()
    {
        $acte = $this->createActe([
            'type_acte' => 'naissance',
            'statut' => 'TRANSMISE_AU_PASTEUR',
            'classe_id' => $this->classe->id,
            'pasteur_id' => $this->pasteur->id,
        ]);

        $result = $this->service->canDownloadFiche($this->conducteur, $acte);

        $this->assertTrue($result['allowed']);
        $this->assertNull($result['reason']);
    }

    /** @test */
    public function pasteur_can_download_naissance_fiche_after_validation()
    {
        $acte = $this->createActe([
            'type_acte' => 'naissance',
            'statut' => 'VALIDEE',
            'pasteur_id' => $this->pasteur->id,
        ]);

        $result = $this->service->canDownloadFiche($this->pasteur, $acte);

        $this->assertTrue($result['allowed']);
        $this->assertNull($result['reason']);
    }

    /** @test */
    public function pasteur_cannot_download_fiche_for_own_family()
    {
        $pasteur = User::factory()->create([
            'role' => 'pasteur',
            'family_id' => $this->family->id,
        ]);

        $membre = User::factory()->create([
            'role' => 'membre_famille',
            'family_id' => $this->family->id,
        ]);

        $acte = ActeLiturgique::create([
            'type_acte' => 'naissance',
            'statut' => 'VALIDEE',
            'membre_id' => $membre->id,
            'classe_id' => $this->classe->id,
            'created_by' => $this->responsableFamille->id,
            'pasteur_id' => $pasteur->id,
            'reference' => 'ACT-TEST-003',
            'details' => [],
        ]);

        $result = $this->service->canDownloadFiche($pasteur, $acte);

        $this->assertFalse($result['allowed']);
        $this->assertStringContainsString('votre famille', $result['reason']);
    }

    /** @test */
    public function certificate_not_available_for_wrong_type()
    {
        $acte = $this->createActe(['type_acte' => 'naissance']);

        $result = $this->service->canDownloadCertificate($this->admin, $acte);

        $this->assertFalse($result['allowed']);
        $this->assertStringContainsString('baptême et mariage', $result['reason']);
    }

    /** @test */
    public function fiche_not_available_for_wrong_type()
    {
        $acte = $this->createActe(['type_acte' => 'bapteme']);

        $result = $this->service->canDownloadFiche($this->admin, $acte);

        $this->assertFalse($result['allowed']);
        $this->assertStringContainsString('naissance et décès', $result['reason']);
    }
}