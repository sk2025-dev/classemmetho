<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\User;
use Tests\Feature\Roles\RoleTestCase;
use Tests\Traits\TestsRoleAccess;

/**
 * Non-régression : une flash info soumise par le conducteur
 * (type_acte = 'annonce') doit rester visible après rechargement
 * de /conducteur/inscriptions (prop flashInfoAnnonces).
 */
class ConducteurFlashInfoReloadTest extends RoleTestCase
{
    use TestsRoleAccess;

    public function test_flash_info_soumise_reste_visible_apres_rechargement(): void
    {
        $classe = Classe::factory()->create();
        $conducteur = User::factory()->create([
            'role' => 'conducteur',
            'classe_id' => $classe->id,
            'status' => 'active',
        ]);

        $this->actingAs($conducteur)
            ->postJson('/conducteur/flash-info', [
                'titre' => 'Réunion de classe',
                'contenu' => 'Réunion mensuelle samedi à 16h.',
                'date_expiration' => now()->addDays(5)->format('Y-m-d'),
            ])
            ->assertSuccessful();

        $this->actingAs($conducteur)
            ->get('/conducteur/inscriptions')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Conducteur/Inscriptions')
                ->has('flashInfoAnnonces', 1)
                ->where('flashInfoAnnonces.0.details.titre', 'Réunion de classe')
            );

        // Même exigence dans l'onglet Flash Info de /conducteur/liturgie
        $this->actingAs($conducteur)
            ->get('/conducteur/liturgie')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Conducteur/Liturgie/Index')
                ->has('flashInfoPropres', 1)
                ->where('flashInfoPropres.0.details.titre', 'Réunion de classe')
            );
    }
}
