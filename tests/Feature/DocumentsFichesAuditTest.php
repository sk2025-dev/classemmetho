<?php

namespace Tests\Feature;

use App\Models\ActeLiturgique;
use App\Models\Classe;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Roles\RoleTestCase;
use Tests\Traits\TestsRoleAccess;

/**
 * Audit des fiches PDF du pasteur (aperçu ET téléchargement).
 *
 * Vérifie que :
 * - la fiche du conducteur (aperçu en ligne ?preview=1 et téléchargement)
 *   génère un PDF 200 et laisse une trace d'audit nominative dans
 *   `actes_liturgiques_historiques` (statut DOCUMENT_TELECHARGE) ;
 * - la fiche du pasteur (mariage validé, pasteur_id renseigné) procède de
 *   même ;
 * - un acte dont le statut ne permet pas encore la fiche est refusé (403)
 *   sans aucune trace d'audit.
 */
class DocumentsFichesAuditTest extends RoleTestCase
{
    use TestsRoleAccess {
        setUp as protected preparerSchemaDeTest;
    }

    protected function setUp(): void
    {
        // Le trait crée le schéma SQLite minimal (pas de RefreshDatabase).
        $this->preparerSchemaDeTest();
        Storage::fake('local');
        Storage::fake('public');
    }

    private function creerActe(array $attributes = []): ActeLiturgique
    {
        $classe = Classe::factory()->create();
        $membre = User::factory()->create(['role' => 'membre_famille']);

        return ActeLiturgique::factory()->create(array_merge([
            'type_acte' => ActeLiturgique::TYPE_MARIAGE,
            'statut' => 'TRANSMISE_AU_PASTEUR',
            'est_annonce' => false,
            'classe_id' => $classe->id,
            'membre_id' => $membre->id,
        ], $attributes));
    }

    public function test_l_apercu_de_la_fiche_du_conducteur_est_trace_dans_l_historique(): void
    {
        $acte = $this->creerActe();
        $pasteur = User::factory()->create(['role' => 'pasteur', 'status' => 'active']);

        $reponse = $this->actingAs($pasteur)
            ->get(route('pasteur.liturgie.fiche_conducteur', $acte) . '?preview=1')
            ->assertOk();

        // Le PDF est bien servi en tant que tel.
        $this->assertStringContainsString('application/pdf', (string) $reponse->headers->get('Content-Type'));

        // Trace d'audit : aperçu tracé, acteur identifié, libellé français.
        $this->assertDatabaseHas('actes_liturgiques_historiques', [
            'acte_id' => $acte->id,
            'statut_nouveau' => 'DOCUMENT_TELECHARGE',
            'acteur_id' => $pasteur->id,
            'commentaire' => 'Aperçu du document : Fiche reçue du conducteur',
        ]);
    }

    public function test_le_telechargement_de_la_fiche_du_conducteur_est_trace_dans_l_historique(): void
    {
        $acte = $this->creerActe();
        $pasteur = User::factory()->create(['role' => 'pasteur', 'status' => 'active']);

        $this->actingAs($pasteur)
            ->get(route('pasteur.liturgie.fiche_conducteur', $acte))
            ->assertOk()
            ->assertDownload('fiche-conducteur-' . $acte->reference . '.pdf');

        $this->assertDatabaseHas('actes_liturgiques_historiques', [
            'acte_id' => $acte->id,
            'statut_nouveau' => 'DOCUMENT_TELECHARGE',
            'acteur_id' => $pasteur->id,
            'commentaire' => 'Téléchargement de document : Fiche reçue du conducteur',
        ]);
    }

    public function test_l_apercu_de_la_fiche_du_pasteur_est_trace_dans_l_historique(): void
    {
        $pasteur = User::factory()->create(['role' => 'pasteur', 'status' => 'active']);
        $acte = $this->creerActe([
            'statut' => 'VALIDEE',
            'pasteur_id' => $pasteur->id,
        ]);

        $reponse = $this->actingAs($pasteur)
            ->get(route('pasteur.liturgie.fiche', $acte) . '?preview=1')
            ->assertOk();

        $this->assertStringContainsString('application/pdf', (string) $reponse->headers->get('Content-Type'));

        $this->assertDatabaseHas('actes_liturgiques_historiques', [
            'acte_id' => $acte->id,
            'statut_nouveau' => 'DOCUMENT_TELECHARGE',
            'acteur_id' => $pasteur->id,
            'commentaire' => 'Aperçu du document : Fiche du pasteur',
        ]);
    }

    public function test_le_telechargement_de_la_fiche_du_pasteur_est_trace_dans_l_historique(): void
    {
        $pasteur = User::factory()->create(['role' => 'pasteur', 'status' => 'active']);
        $acte = $this->creerActe([
            'statut' => 'VALIDEE',
            'pasteur_id' => $pasteur->id,
        ]);

        $this->actingAs($pasteur)
            ->get(route('pasteur.liturgie.fiche', $acte))
            ->assertOk()
            ->assertDownload('fiche-pasteur-' . $acte->reference . '.pdf');

        $this->assertDatabaseHas('actes_liturgiques_historiques', [
            'acte_id' => $acte->id,
            'statut_nouveau' => 'DOCUMENT_TELECHARGE',
            'acteur_id' => $pasteur->id,
            'commentaire' => 'Téléchargement de document : Fiche du pasteur',
        ]);
    }

    public function test_une_fiche_d_acte_non_transmis_est_refusee_sans_trace_d_audit(): void
    {
        $acte = $this->creerActe(['statut' => 'SOUMISE']);
        $pasteur = User::factory()->create(['role' => 'pasteur', 'status' => 'active']);

        $this->actingAs($pasteur)
            ->get(route('pasteur.liturgie.fiche_conducteur', $acte))
            ->assertForbidden();

        $this->assertDatabaseMissing('actes_liturgiques_historiques', [
            'acte_id' => $acte->id,
            'statut_nouveau' => 'DOCUMENT_TELECHARGE',
        ]);
    }
}