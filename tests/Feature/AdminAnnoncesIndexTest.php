<?php

namespace Tests\Feature;

use App\Models\ActeLiturgique;
use App\Models\Classe;
use Tests\Feature\Roles\RoleTestCase;
use Tests\Traits\TestsRoleAccess;

/**
 * Non-régression Admin > Annonces :
 * - l'eager-load de la famille de l'auteur ne doit plus provoquer d'erreur SQL
 *   (ancienne colonne inexistante `family` dans 'createur:...,family:id,nom') ;
 * - une flash info soumise (family_id = null) expose la famille et la classe
 *   de son auteur, affichées dans la modal de validation ;
 * - après validation, la page renvoie des listes à jour (en attente → publiées).
 */
class AdminAnnoncesIndexTest extends RoleTestCase
{
    use TestsRoleAccess;

    public function test_flash_info_soumise_expose_famille_et_classe_de_l_auteur_puis_passe_en_publiee(): void
    {
        $classe = Classe::factory()->create();
        $membre = $this->createUserForRole('membre_famille', ['classe_id' => $classe->id]);
        $membre->load('family');

        // 1. Une flash info au nom du membre (family_id = null côté acte).
        // Créée directement en base : le membre n'a plus de route de création.
        $acte = ActeLiturgique::create([
            'reference' => 'ANN-FLASH-' . strtoupper(uniqid()),
            'type_acte' => 'annonce',
            'statut' => ActeLiturgique::STATUT_Soumise,
            'est_annonce' => true,
            'details' => ['titre' => 'Flash membre', 'contenu' => 'Contenu soumis par un membre'],
            'membre_id' => $membre->id,
            'classe_id' => $membre->classe_id,
            'family_id' => null,
            'created_by' => $membre->id,
        ]);
        $this->assertNull($acte->family_id);

        // 2. L'admin voit la famille et la classe de l'auteur dans la file d'attente
        $admin = $this->createUserForRole('admin');

        $this->actingAs($admin)
            ->get('/admin/annonces')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Annonces')
                ->where('enAttente.0.id', $acte->id)
                ->where('enAttente.0.createur.family.nom', $membre->family->nom)
                ->where('enAttente.0.createur.classe.nom', $classe->nom)
            );

        // 3. Validation puis rechargement : l'annonce a quitté la file et figure dans les publiées
        $this->actingAs($admin)
            ->postJson("/admin/annonces/{$acte->id}/valider")
            ->assertOk();

        $this->actingAs($admin)
            ->get('/admin/annonces')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('enAttente', 0)
                ->where('publiees.0.id', $acte->id)
                ->where('publiees.0.createur.family.nom', $membre->family->nom)
            );
    }
}
