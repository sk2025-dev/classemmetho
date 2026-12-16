<?php

namespace Tests\Feature;

use Tests\Feature\Roles\RoleTestCase;
use Tests\Traits\TestsRoleAccess;

/**
 * Soumission d'annonces côté Conducteur de classe et Président / Bureau des
 * Conducteurs : la précision « motif_autre » est obligatoire quand le motif
 * « Autre » (Autre(s) bienfait(s) / Autre(s) problème(s)) est choisi, et le
 * créneau « Autre » pour l'heure du culte exige une heure valide au format
 * HH:MM (heure_culte_libre).
 */
class ConducteurAnnonceValidationTest extends RoleTestCase
{
    use TestsRoleAccess {
        setUp as protected preparerSchemaDeTest;
    }

    // ====================================================================
    // Conducteur de classe
    // ====================================================================

    public function test_motif_autre_obligatoire_quand_le_motif_est_autre_pour_conducteur(): void
    {
        $user = $this->createUserForRole('conducteur');

        foreach (['autres_bienfaits', 'autre_probleme'] as $motif) {
            // Sans précision : refusé
            $this->actingAs($user)
                ->postJson('/conducteur/annonces', [
                    'type_annonce' => 'priere',
                    'motif' => $motif,
                    'message' => 'Sujet de la demande',
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors('motif_autre');

            // Avec précision : accepté et persistée dans details
            $this->actingAs($user)
                ->postJson('/conducteur/annonces', [
                    'type_annonce' => 'priere',
                    'motif' => $motif,
                    'motif_autre' => 'Précision saisie',
                    'message' => 'Sujet de la demande',
                ])
                ->assertOk()
                ->assertJsonPath('annonce.details.motif_autre', 'Précision saisie');
        }
    }

    public function test_motif_autre_inutile_quand_le_motif_n_est_pas_autre_pour_conducteur(): void
    {
        $user = $this->createUserForRole('conducteur');

        $this->actingAs($user)
            ->postJson('/conducteur/annonces', [
                'type_annonce' => 'grace',
                'motif' => 'guérison',
                'message' => 'Sujet de la demande',
            ])
            ->assertOk();
    }

    public function test_creneau_autre_exige_une_heure_du_culte_valide_au_format_hh_mm_pour_conducteur(): void
    {
        $user = $this->createUserForRole('conducteur');

        // « Autre » sans heure : refusé
        $this->actingAs($user)
            ->postJson('/conducteur/annonces', [
                'type_annonce' => 'priere',
                'heure_culte' => 'Autre',
                'message' => 'Sujet de la demande',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('heure_culte_libre');

        // « Autre » avec une heure mal formatée : refusé
        $this->actingAs($user)
            ->postJson('/conducteur/annonces', [
                'type_annonce' => 'priere',
                'heure_culte' => 'Autre',
                'heure_culte_libre' => '25h99',
                'message' => 'Sujet de la demande',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('heure_culte_libre');

        // « Autre » avec une heure HH:MM valide : accepté et persistée
        $this->actingAs($user)
            ->postJson('/conducteur/annonces', [
                'type_annonce' => 'priere',
                'heure_culte' => 'Autre',
                'heure_culte_libre' => '11:30',
                'message' => 'Sujet de la demande',
            ])
            ->assertOk()
            ->assertJsonPath('annonce.details.heure_culte_libre', '11:30');
    }

    public function test_creneaux_classiques_ne_exigent_pas_une_heure_libre_pour_conducteur(): void
    {
        $user = $this->createUserForRole('conducteur');

        $this->actingAs($user)
            ->postJson('/conducteur/annonces', [
                'type_annonce' => 'felicitations',
                'heure_culte' => '07h30',
                'message' => 'Sujet de la demande',
            ])
            ->assertOk();
    }

    // ====================================================================
    // Président / Bureau des Conducteurs
    // ====================================================================

    public function test_motif_autre_obligatoire_quand_le_motif_est_autre_pour_president(): void
    {
        $user = $this->createUserForRole('conducteur', ['role' => 'bureau_conducteur']);

        foreach (['autres_bienfaits', 'autre_probleme'] as $motif) {
            // Sans précision : refusé
            $this->actingAs($user)
                ->postJson('/president-conducteurs/annonces', [
                    'type_annonce' => 'priere',
                    'motif' => $motif,
                    'message' => 'Sujet de la demande',
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors('motif_autre');

            // Avec précision : accepté et persistée dans details
            $this->actingAs($user)
                ->postJson('/president-conducteurs/annonces', [
                    'type_annonce' => 'priere',
                    'motif' => $motif,
                    'motif_autre' => 'Précision saisie',
                    'message' => 'Sujet de la demande',
                ])
                ->assertOk()
                ->assertJsonPath('annonce.details.motif_autre', 'Précision saisie');
        }
    }

    public function test_motif_autre_inutile_quand_le_motif_n_est_pas_autre_pour_president(): void
    {
        $user = $this->createUserForRole('conducteur', ['role' => 'bureau_conducteur']);

        $this->actingAs($user)
            ->postJson('/president-conducteurs/annonces', [
                'type_annonce' => 'grace',
                'motif' => 'guérison',
                'message' => 'Sujet de la demande',
            ])
            ->assertOk();
    }

    public function test_creneau_autre_exige_une_heure_du_culte_valide_au_format_hh_mm_pour_president(): void
    {
        $user = $this->createUserForRole('conducteur', ['role' => 'bureau_conducteur']);

        // « Autre » sans heure : refusé
        $this->actingAs($user)
            ->postJson('/president-conducteurs/annonces', [
                'type_annonce' => 'priere',
                'heure_culte' => 'Autre',
                'message' => 'Sujet de la demande',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('heure_culte_libre');

        // « Autre » avec une heure mal formatée : refusé
        $this->actingAs($user)
            ->postJson('/president-conducteurs/annonces', [
                'type_annonce' => 'priere',
                'heure_culte' => 'Autre',
                'heure_culte_libre' => '25h99',
                'message' => 'Sujet de la demande',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('heure_culte_libre');

        // « Autre » avec une heure HH:MM valide : accepté et persistée
        $this->actingAs($user)
            ->postJson('/president-conducteurs/annonces', [
                'type_annonce' => 'priere',
                'heure_culte' => 'Autre',
                'heure_culte_libre' => '11:30',
                'message' => 'Sujet de la demande',
            ])
            ->assertOk()
            ->assertJsonPath('annonce.details.heure_culte_libre', '11:30');
    }

    public function test_creneaux_classiques_ne_exigent_pas_une_heure_libre_pour_president(): void
    {
        $user = $this->createUserForRole('conducteur', ['role' => 'bureau_conducteur']);

        $this->actingAs($user)
            ->postJson('/president-conducteurs/annonces', [
                'type_annonce' => 'felicitations',
                'heure_culte' => '07h30',
                'message' => 'Sujet de la demande',
            ])
            ->assertOk();
    }
}