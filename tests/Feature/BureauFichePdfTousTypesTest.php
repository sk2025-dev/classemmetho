<?php

namespace Tests\Feature;

use App\Models\ActeLiturgique;
use App\Models\Classe;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Roles\RoleTestCase;
use Tests\Traits\TestsRoleAccess;

/**
 * Bureau des conducteurs : la fiche PDF (aperçu ?preview=1) doit être
 * générée pour tous les types, sans erreur 422 :
 * baptême, communion, mariage, naissance, décès (fiche-conducteur)
 * et prière / action de grâce / annonce (fiche-priere).
 */
class BureauFichePdfTousTypesTest extends RoleTestCase
{
    use TestsRoleAccess;

    private function bureau(): User
    {
        return User::factory()->create([
            'role' => 'bureau_conducteur',
            'classe_id' => Classe::factory()->create()->id,
            'is_president_conducteurs' => false,
            'status' => 'active',
        ]);
    }

    private function acte(string $type, bool $estAnnonce): ActeLiturgique
    {
        $classe = Classe::factory()->create();

        return ActeLiturgique::factory()->create([
            'type_acte' => $type,
            'statut' => 'TRANSMISE_AU_BUREAU_CONDUCTEUR',
            'classe_id' => $classe->id,
            'est_annonce' => $estAnnonce,
            'membre_id' => User::factory()->create(['role' => 'membre_famille', 'classe_id' => $classe->id])->id,
            'details' => ['titre' => 'Demande', 'contenu' => 'Contenu de la demande', 'heure_culte' => '09h30'],
        ]);
    }

    public static function typesActes(): array
    {
        return [
            'baptême' => ['bapteme'],
            'première communion' => ['premiere_communion'],
            'baptême + communion' => ['bapteme_premiere_communion'],
            'mariage' => ['mariage'],
            'naissance' => ['naissance'],
            'décès' => ['deces'],
        ];
    }

    public static function typesDemandes(): array
    {
        return [
            'prière' => ['priere'],
            'action de grâce' => ['grace'],
            'annonce' => ['annonce'],
        ];
    }

    #[DataProvider('typesActes')]
    public function test_fiche_conducteur_generee_pour_chaque_acte(string $type): void
    {
        $acte = $this->acte($type, false);

        $response = $this->actingAs($this->bureau())
            ->get("/president-conducteurs/liturgie/{$acte->id}/fiche-conducteur?preview=1");

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('Content-Type'));
    }

    #[DataProvider('typesDemandes')]
    public function test_fiche_priere_generee_pour_chaque_demande(string $type): void
    {
        $acte = $this->acte($type, true);

        $response = $this->actingAs($this->bureau())
            ->get("/president-conducteurs/liturgie/{$acte->id}/fiche-priere?preview=1");

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('Content-Type'));
    }
}
