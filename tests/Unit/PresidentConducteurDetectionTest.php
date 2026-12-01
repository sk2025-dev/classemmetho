<?php

namespace Tests\Unit;

use App\Models\User;
use App\Models\Fonction;
use App\Services\ActeLiturgiqueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PresidentConducteurDetectionTest extends TestCase
{
    use RefreshDatabase;

    private ActeLiturgiqueService $service;
    private Fonction $presidentFonction;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ActeLiturgiqueService::class);

        // Create the President des Conducteurs function
        $this->presidentFonction = Fonction::create([
            'nom' => 'Président des Conducteurs',
            'description' => 'Président du Bureau des Conducteurs',
        ]);
    }

    public function test_conducteur_with_president_fonction_via_primary_fonction()
    {
        $conducteur = User::factory()->create([
            'role' => 'conducteur',
            'fonction_id' => $this->presidentFonction->id,
        ]);

        $this->assertTrue($conducteur->hasFonction('président des conducteurs'));
    }

    public function test_conducteur_with_president_fonction_via_pivot()
    {
        $conducteur = User::factory()->create([
            'role' => 'conducteur',
        ]);

        $conducteur->fonctions()->attach($this->presidentFonction->id);

        $this->assertTrue($conducteur->hasFonction('président des conducteurs'));
    }

    public function test_conducteur_without_president_fonction()
    {
        $otherFonction = Fonction::create([
            'nom' => 'Vice-président',
            'description' => 'Vice-président',
        ]);

        $conducteur = User::factory()->create([
            'role' => 'conducteur',
            'fonction_id' => $otherFonction->id,
        ]);

        $this->assertFalse($conducteur->hasFonction('président des conducteurs'));
    }

    public function test_case_insensitive_detection()
    {
        $fonction = Fonction::create([
            'nom' => 'PRÉSIDENT DES CONDUCTEURS',
            'description' => 'Président',
        ]);

        $conducteur = User::factory()->create([
            'role' => 'conducteur',
            'fonction_id' => $fonction->id,
        ]);

        $this->assertTrue($conducteur->hasFonction('président des conducteurs'));
    }

    public function test_whitespace_handling()
    {
        $fonction = Fonction::create([
            'nom' => '  président des conducteurs  ',
            'description' => 'Président',
        ]);

        $conducteur = User::factory()->create([
            'role' => 'conducteur',
            'fonction_id' => $fonction->id,
        ]);

        $this->assertTrue($conducteur->hasFonction('président des conducteurs'));
    }
}