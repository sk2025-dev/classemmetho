<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\ActeLiturgique;
use App\Models\Family;
use App\Models\Classe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ActeLiturgiqueValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
    }

    public function test_conducteur_peut_transmettre_vers_bureau_sans_troncature_sql()
    {
        $classe = Classe::factory()->create();
        $conducteur = User::factory()->create([
            'role' => 'conducteur',
            'classe_id' => $classe->id,
        ]);

        // Utiliser un type non-gated (naissance) pour éviter le middleware SacrementLegacyGuard
        $acte = ActeLiturgique::factory()->create([
            'type_acte' => 'naissance',
            'statut' => 'EN_ATTENTE_CONDUCTEUR',
            'conducteur_id' => $conducteur->id,
            'classe_id' => $classe->id,
            'membre_id' => User::factory()->create(['role' => 'membre_famille'])->id,
        ]);

        $this->actingAs($conducteur)
            ->postJson("/conducteur/liturgie/{$acte->id}/transition", [
                'statut' => 'TRANSMISE_AU_BUREAU_CONDUCTEUR',
                'commentaire' => '',
            ])
            ->assertJson([
                'success' => true,
            ]);

        $acte->refresh();
        $this->assertEquals('TRANSMISE_AU_BUREAU_CONDUCTEUR', $acte->statut);
    }

    public function test_rejection_when_name_field_contains_digits()
    {
        $user = User::factory()->responsableFamille()->create();

        $response = $this->actingAs($user)
            ->postJson('/responsable-famille/liturgie', [
                'type_acte' => 'naissance', // Type non-gated
                'membre_id' => $user->id,
                'date_souhaitee' => now()->addDays(10)->format('Y-m-d'),
                'details' => [
                    'nom_enfant' => 'Jean123', // Contient des chiffres
                    'parents' => 'Marie et Pierre',
                    'date_naissance' => now()->subDays(100)->format('Y-m-d'),
                ],
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['details.nom_enfant']);
    }

    public function test_rejection_when_marriage_witness_contains_digits()
    {
        $user = User::factory()->responsableFamille()->create();

        // Créer un acte de mariage validé
        $acte = ActeLiturgique::factory()->create([
            'type_acte' => 'mariage',
            'statut' => 'VALIDEE',
            'membre_id' => $user->id,
        ]);

        // La route utilise PUT, pas POST
        $response = $this->actingAs($user)
            ->putJson("/responsable-famille/liturgie/{$acte->id}/ceremonie", [
                'date_souhaitee' => now()->addDays(30)->format('Y-m-d'),
                'ceremonie_creneau' => 'matin',
                'lieu_ceremonie' => 'Eglise St Pierre',
                'temoin_homme' => 'Jean123', // Contient des chiffres
                'temoin_femme' => 'Marie',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['temoin_homme']);
    }

    public function test_rejection_when_piece_jointe_exceeds_5mb()
    {
        $user = User::factory()->responsableFamille()->create();

        // Utiliser UploadedFile::fake() pour créer un fichier factice
        $largeFile = UploadedFile::fake()->create('large.pdf', 6144, 'application/pdf'); // 6 Mo

        $response = $this->actingAs($user)
            ->postJson('/responsable-famille/liturgie', [
                'type_acte' => 'naissance', // Type non-gated
                'membre_id' => $user->id,
                'date_souhaitee' => now()->addDays(10)->format('Y-m-d'),
                'details' => [
                    'nom_enfant' => 'Jean',
                    'parents' => 'Marie et Pierre',
                    'date_naissance' => now()->subDays(100)->format('Y-m-d'),
                ],
                'pieces_jointes' => [$largeFile],
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['pieces_jointes.0']);
    }

    public function test_rejection_when_piece_jointe_invalid_mime_type()
    {
        $user = User::factory()->responsableFamille()->create();

        // Utiliser UploadedFile::fake() pour créer un fichier .exe factice
        $exeFile = UploadedFile::fake()->create('test.exe', 100, 'application/x-msdownload');

        $response = $this->actingAs($user)
            ->postJson('/responsable-famille/liturgie', [
                'type_acte' => 'naissance', // Type non-gated
                'membre_id' => $user->id,
                'date_souhaitee' => now()->addDays(10)->format('Y-m-d'),
                'details' => [
                    'nom_enfant' => 'Jean',
                    'parents' => 'Marie et Pierre',
                    'date_naissance' => now()->subDays(100)->format('Y-m-d'),
                ],
                'pieces_jointes' => [$exeFile],
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['pieces_jointes.0']);
    }

    public function test_rejection_when_more_than_5_pieces_jointes()
    {
        $user = User::factory()->responsableFamille()->create();

        $files = [];
        for ($i = 0; $i < 6; $i++) {
            $files[] = UploadedFile::fake()->create("test{$i}.pdf", 100, 'application/pdf');
        }

        $response = $this->actingAs($user)
            ->postJson('/responsable-famille/liturgie', [
                'type_acte' => 'naissance', // Type non-gated
                'membre_id' => $user->id,
                'date_souhaitee' => now()->addDays(10)->format('Y-m-d'),
                'details' => [
                    'nom_enfant' => 'Jean',
                    'parents' => 'Marie et Pierre',
                    'date_naissance' => now()->subDays(100)->format('Y-m-d'),
                ],
                'pieces_jointes' => $files,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['pieces_jointes']);
    }

    public function test_success_with_valid_names_including_accents_hyphens_apostrophes()
    {
        $user = User::factory()->responsableFamille()->create();

        $response = $this->actingAs($user)
            ->postJson('/responsable-famille/liturgie', [
                'type_acte' => 'naissance', // Type non-gated
                'membre_id' => $user->id,
                'date_souhaitee' => now()->addDays(10)->format('Y-m-d'),
                'details' => [
                    'nom_enfant' => "Kouassi-N'Guessan Élodie",
                    'parents' => "Kouassi Jean-Pierre et Aya-Mélanie",
                    'nom_pere' => "Kouassi Jean-Pierre",
                    'nom_mere' => "Aya-Mélanie",
                    'date_naissance' => now()->subDays(100)->format('Y-m-d'),
                ],
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);
    }

    public function test_rejection_when_birth_date_in_future()
    {
        $user = User::factory()->responsableFamille()->create();

        $response = $this->actingAs($user)
            ->postJson('/responsable-famille/liturgie', [
                'type_acte' => 'naissance',
                'membre_id' => $user->id,
                'date_souhaitee' => now()->addDays(10)->format('Y-m-d'),
                'details' => [
                    'nom_enfant' => 'Jean',
                    'date_naissance' => now()->addDays(5)->format('Y-m-d'), // Date dans le futur
                    'parents' => 'Marie et Pierre',
                ],
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['details.date_naissance']);
    }

    public function test_rejection_when_death_date_in_future()
    {
        $user = User::factory()->responsableFamille()->create();

        $response = $this->actingAs($user)
            ->postJson('/responsable-famille/liturgie', [
                'type_acte' => 'deces',
                'membre_id' => $user->id,
                'date_souhaitee' => now()->addDays(10)->format('Y-m-d'),
                'details' => [
                    'nom_defunt' => 'Jean',
                    'date_deces' => now()->addDays(5)->format('Y-m-d'), // Date dans le futur
                ],
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['details.date_deces']);
    }

    public function test_rejection_when_marriage_ceremony_date_in_past()
    {
        $user = User::factory()->responsableFamille()->create();

        // Créer un acte de mariage validé
        $acte = ActeLiturgique::factory()->create([
            'type_acte' => 'mariage',
            'statut' => 'VALIDEE',
            'membre_id' => $user->id,
        ]);

        // La route utilise PUT, pas POST
        $response = $this->actingAs($user)
            ->putJson("/responsable-famille/liturgie/{$acte->id}/ceremonie", [
                'date_souhaitee' => now()->subDays(5)->format('Y-m-d'), // Date dans le passé
                'ceremonie_creneau' => 'matin',
                'lieu_ceremonie' => 'Eglise St Pierre',
                'temoin_homme' => 'Jean',
                'temoin_femme' => 'Marie',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['date_souhaitee']);
    }
}