<?php

namespace Tests\Feature;

use App\Models\ActeLiturgique;
use App\Models\ActeLiturgiquePieceJointe;
use App\Models\Classe;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Roles\RoleTestCase;
use Tests\Traits\TestsRoleAccess;

/**
 * Lot 14 — Pièces jointes sécurisées avec audit trail.
 *
 * Vérifie que :
 * - le téléchargement d'une pièce jointe est réservé aux personnes autorisées
 *   (SacrementAccess::reads) : un utilisateur étranger reçoit 403 ;
 * - tout téléchargement effectif laisse une trace dans
 *   `actes_liturgiques_historiques` (statut DOCUMENT_TELECHARGE, acteur, date) ;
 * - l'aperçu en ligne (?inline=1), lui, ne laisse aucune trace.
 */
class PieceJointeAccesAuditTest extends RoleTestCase
{
    use TestsRoleAccess {
        setUp as protected preparerSchemaDeTest;
    }

    protected function setUp(): void
    {
        // Le trait crée le schéma SQLite minimal (pas de RefreshDatabase).
        // Definir ce setUp evite que celui du trait soit appele une seconde fois.
        $this->preparerSchemaDeTest();
    }

    private function creerActeAvecPiece(): array
    {
        $classe = Classe::factory()->create();
        $membre = User::factory()->create(['role' => 'membre_famille']);

        $acte = ActeLiturgique::factory()->create([
            'type_acte' => 'mariage',
            'statut' => 'TRANSMISE_AU_PASTEUR',
            'classe_id' => $classe->id,
            'membre_id' => $membre->id,
        ]);

        $piece = ActeLiturgiquePieceJointe::create([
            'acte_id' => $acte->id,
            'path' => 'sacrements/test/piece-acte.pdf',
            'original_name' => 'piece-acte.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1024,
        ]);

        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put($piece->path, 'contenu de test');

        return [$acte, $piece];
    }

    public function test_le_telechargement_d_une_piece_est_autorise_pour_le_pasteur_et_trace_dans_l_historique(): void
    {
        [$acte, $piece] = $this->creerActeAvecPiece();

        $pasteur = User::factory()->create(['role' => 'pasteur', 'status' => 'active']);

        $this->actingAs($pasteur)
            ->get(route('sacrements.piece', $piece))
            ->assertOk()
            ->assertDownload('piece-acte.pdf');

        // Trace d'audit obligatoire : document nommé, acteur identifié.
        $this->assertDatabaseHas('actes_liturgiques_historiques', [
            'acte_id' => $acte->id,
            'statut_nouveau' => 'DOCUMENT_TELECHARGE',
            'acteur_id' => $pasteur->id,
        ]);
        $this->assertDatabaseHas('actes_liturgiques_historiques', [
            'acte_id' => $acte->id,
            'commentaire' => 'Telechargement de document : Piece jointe (piece-acte.pdf)',
        ]);
    }

    public function test_le_telechargement_d_une_piece_est_autorise_pour_le_responsable_de_la_famille_proprietaire(): void
    {
        $classe = Classe::factory()->create();
        $famille = \App\Models\Family::factory()->create();
        $membre = User::factory()->create(['role' => 'membre_famille', 'family_id' => $famille->id]);

        $acte = ActeLiturgique::factory()->create([
            'type_acte' => 'mariage',
            'statut' => 'TRANSMISE_AU_PASTEUR',
            'classe_id' => $classe->id,
            'membre_id' => $membre->id,
            'family_id' => $famille->id,
        ]);

        $piece = ActeLiturgiquePieceJointe::create([
            'acte_id' => $acte->id,
            'path' => 'sacrements/test/piece-famille.pdf',
            'original_name' => 'piece-famille.pdf',
            'mime_type' => 'application/pdf',
            'size' => 2048,
        ]);

        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put($piece->path, 'contenu de test');

        $responsable = User::factory()->create([
            'role' => 'responsable_famille',
            'status' => 'active',
            'family_id' => $famille->id,
        ]);

        $this->actingAs($responsable)
            ->get(route('sacrements.piece', $piece))
            ->assertOk();

        $this->assertDatabaseHas('actes_liturgiques_historiques', [
            'acte_id' => $acte->id,
            'statut_nouveau' => 'DOCUMENT_TELECHARGE',
            'acteur_id' => $responsable->id,
        ]);
    }

    public function test_l_apercu_en_ligne_d_une_piece_laisse_une_trace_d_audit(): void
    {
        // L'apercu en ligne est desormais trace dans l'historique comme le
        // telechargement (action « apercu », statut synthetique commun).
        [$acte, $piece] = $this->creerActeAvecPiece();

        $pasteur = User::factory()->create(['role' => 'pasteur', 'status' => 'active']);

        $this->actingAs($pasteur)
            ->get(route('sacrements.piece', ['piece' => $piece, 'inline' => 1]))
            ->assertOk();

        $this->assertDatabaseHas('actes_liturgiques_historiques', [
            'acte_id' => $acte->id,
            'statut_nouveau' => 'DOCUMENT_TELECHARGE',
            'acteur_id' => $pasteur->id,
        ]);
        $this->assertDatabaseHas('actes_liturgiques_historiques', [
            'commentaire' => 'Aperçu du document : Piece jointe (piece-acte.pdf)',
        ]);
    }

    public function test_un_svg_televerse_ne_est_jamais_servi_en_ligne_sur_notre_origine(): void
    {
        [$acte, $piece] = $this->creerActeAvecPiece();

        // Variante malveillante : un SVG (qui peut porter du script) remplace
        // la piece. Meme demande avec ?inline=1, il doit rester en
        // telechargement (attachment) pour eviter le XSS stocke.
        $pieceSvg = ActeLiturgiquePieceJointe::create([
            'acte_id' => $acte->id,
            'path' => 'sacrements/test/piege.svg',
            'original_name' => 'piege.svg',
            'mime_type' => 'image/svg+xml',
            'size' => 512,
        ]);
        Storage::disk('local')->put($pieceSvg->path, '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>');

        $pasteur = User::factory()->create(['role' => 'pasteur', 'status' => 'active']);

        $reponse = $this->actingAs($pasteur)
            ->get(route('sacrements.piece', ['piece' => $pieceSvg, 'inline' => 1]))
            ->assertOk();

        $disposition = $reponse->headers->get('Content-Disposition');
        $this->assertNotNull($disposition);
        $this->assertStringStartsWith('attachment', $disposition, 'Un SVG ne doit jamais etre rendu en inline.');
        $this->assertSame('nosniff', $reponse->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('sandbox', (string) $reponse->headers->get('Content-Security-Policy'));

        // Le format non de confiance est force en telechargement : la trace
        // d'audit correspond au telechargement effectif.
        $this->assertDatabaseHas('actes_liturgiques_historiques', [
            'acte_id' => $acte->id,
            'statut_nouveau' => 'DOCUMENT_TELECHARGE',
            'commentaire' => 'Telechargement de document : Piece jointe (piege.svg)',
        ]);
    }

    public function test_un_nom_de_fichier_accidente_ne_casse_pas_content_disposition(): void
    {
        // Regression : un nom original accentue (ex. « Attestation de
        // baptême.pdf ») faisait planter Symfony HeaderUtils::makeDisposition
        // (500) faute de fallback ASCII. Le nom original doit etre preserve
        // via filename* (RFC 5987) avec un fallback ASCII explicite.
        [$acte, $piece] = $this->creerActeAvecPiece();

        $pieceAccentuee = ActeLiturgiquePieceJointe::create([
            'acte_id' => $acte->id,
            'path' => 'sacrements/test/attestation-bapteme.pdf',
            'original_name' => 'Attestation de baptême — édition été.pdf',
            'mime_type' => 'application/pdf',
            'size' => 2048,
        ]);
        Storage::disk('local')->put($pieceAccentuee->path, 'contenu de test');

        $pasteur = User::factory()->create(['role' => 'pasteur', 'status' => 'active']);

        // Telechargement classique : 200, filename* UTF-8 + fallback ASCII.
        $telechargement = $this->actingAs($pasteur)
            ->get(route('sacrements.piece', $pieceAccentuee))
            ->assertOk();
        $disposition = (string) $telechargement->headers->get('Content-Disposition');
        $this->assertStringStartsWith('attachment', $disposition);
        $this->assertStringContainsString("filename*=utf-8''", $disposition);

        // Aperçu en ligne : 200, disposition inline, meme nom intact.
        $apercu = $this->actingAs($pasteur)
            ->get(route('sacrements.piece', ['piece' => $pieceAccentuee, 'inline' => 1]))
            ->assertOk();
        $dispositionInline = (string) $apercu->headers->get('Content-Disposition');
        $this->assertStringStartsWith('inline', $dispositionInline);
        $this->assertStringContainsString("filename*=utf-8''", $dispositionInline);

        // Le fallback (filename=…) ne contient aucun caractere non-ASCII.
        preg_match('/filename=([^;]+)/', $disposition, $m);
        $this->assertArrayHasKey(1, $m);
        $this->assertMatchesRegularExpression('/^[\x20-\x7e]*$/', $m[1]);
    }

    public function test_un_membre_sans_lien_avec_le_dossier_recoit_403_sans_trace(): void
    {
        [$acte, $piece] = $this->creerActeAvecPiece();

        // Membre d'une autre famille, sans classe ni rôle de gestion :
        // SacrementAccess::reads doit refuser la consultation.
        $etranger = User::factory()->create(['role' => 'membre_famille', 'status' => 'active']);

        $this->actingAs($etranger)
            ->get(route('sacrements.piece', $piece))
            ->assertForbidden();

        $this->assertDatabaseMissing('actes_liturgiques_historiques', [
            'acte_id' => $acte->id,
            'statut_nouveau' => 'DOCUMENT_TELECHARGE',
        ]);
    }
}