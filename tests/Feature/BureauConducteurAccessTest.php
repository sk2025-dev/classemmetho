<?php

namespace Tests\Feature;

use App\Models\ActeLiturgique;
use App\Models\Classe;
use App\Models\User;
use Tests\Feature\Roles\RoleTestCase;
use Tests\Traits\TestsRoleAccess;

/**
 * Le Bureau des conducteurs reste conducteur de sa classe :
 * - il accède à tout l'espace /conducteur/* (middleware et contrôles internes) ;
 * - il accède à l'espace /president-conducteurs/* ;
 * - un conducteur simple n'accède pas à /president-conducteurs/*.
 */
class BureauConducteurAccessTest extends RoleTestCase
{
    use TestsRoleAccess;

    private const ESPACE_CONDUCTEUR = [
        '/conducteur/inscriptions',
        '/conducteur/liturgie',
        '/conducteur/tresorerie',
    ];

    private const ESPACE_BUREAU = [
        '/president-conducteurs/dashboard',
        '/president-conducteurs/liturgie/historique',
    ];

    private function creerUtilisateur(string $role, Classe $classe): User
    {
        return User::factory()->create([
            'role' => $role,
            'classe_id' => $classe->id,
            'is_president_conducteurs' => false,
            'status' => 'active',
        ]);
    }

    public function test_bureau_conducteur_accede_a_l_espace_conducteur(): void
    {
        $bureau = $this->creerUtilisateur('bureau_conducteur', Classe::factory()->create());

        foreach (self::ESPACE_CONDUCTEUR as $uri) {
            $this->actingAs($bureau)->get($uri)->assertOk();
        }
    }

    public function test_bureau_conducteur_accede_a_l_espace_bureau(): void
    {
        $bureau = $this->creerUtilisateur('bureau_conducteur', Classe::factory()->create());

        foreach (self::ESPACE_BUREAU as $uri) {
            $this->actingAs($bureau)->get($uri)->assertOk();
        }
    }

    public function test_conducteur_simple_n_accede_pas_a_l_espace_bureau(): void
    {
        $conducteur = $this->creerUtilisateur('conducteur', Classe::factory()->create());

        $this->actingAs($conducteur)->get('/conducteur/liturgie')->assertOk();

        foreach (self::ESPACE_BUREAU as $uri) {
            $this->actingAs($conducteur)->get($uri)->assertForbidden();
        }
    }

    public function test_bureau_conducteur_transmet_un_acte_de_sa_classe_comme_conducteur(): void
    {
        $classe = Classe::factory()->create();
        $bureau = $this->creerUtilisateur('bureau_conducteur', $classe);

        $acte = ActeLiturgique::factory()->create([
            'type_acte' => 'naissance',
            'statut' => 'SOUMISE',
            'classe_id' => $classe->id,
            'membre_id' => User::factory()->create(['role' => 'membre_famille'])->id,
        ]);

        $this->actingAs($bureau)
            ->postJson("/conducteur/liturgie/{$acte->id}/transition", [
                'statut' => 'TRANSMISE_AU_BUREAU_CONDUCTEUR',
                'commentaire' => 'Dossier complet',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $acte->refresh();
        $this->assertSame('TRANSMISE_AU_BUREAU_CONDUCTEUR', $acte->statut);
        $this->assertSame($bureau->id, (int) $acte->conducteur_id);
    }
}
