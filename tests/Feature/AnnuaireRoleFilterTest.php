<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Family;
use App\Models\User;
use App\Services\AnnuaireService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Roles\RoleTestCase;
use Tests\Traits\TestsRoleAccess;

/**
 * Annuaire : les rôles sont affichés en français et le filtre par rôle
 * fonctionne dans les trois vues (membres, familles, classes).
 */
class AnnuaireRoleFilterTest extends RoleTestCase
{
    // On renomme le setUp du trait (qui crée le schéma SQLite) pour pouvoir l'appeler
    // depuis notre propre setUp : sinon la méthode de la classe masquerait celle du trait.
    use TestsRoleAccess {
        setUp as protected setUpSchemaRoles;
    }

    private const ROLES = [
        'membre_famille',
        'responsable_famille',
        'bureau_conducteur',
        'conducteur',
        'pasteur',
        'tresorier',
        'secretariat',
    ];

    /** @var array<string, array{user:int, family:int, classe:int}> */
    private array $jeuParRole = [];

    protected function setUp(): void
    {
        $this->setUpSchemaRoles(); // appelle aussi parent::setUp()

        Auth::login($this->createUserForRole('admin'));

        // Un membre par rôle, chacun dans sa propre classe et sa propre famille
        foreach (self::ROLES as $role) {
            $classe = Classe::factory()->create();
            $family = Family::factory()->create();
            $user = User::factory()->create([
                'role' => $role,
                'classe_id' => $classe->id,
                'family_id' => $family->id,
            ]);

            $this->jeuParRole[$role] = [
                'user' => $user->id,
                'family' => $family->id,
                'classe' => $classe->id,
            ];
        }
    }

    private function annuaire(array $query): array
    {
        $query += ['perPage' => 100, 'familiesPerPage' => 100, 'classesPerPage' => 100];

        return app(AnnuaireService::class)
            ->getAnnuaireData(Request::create('/admin/annuaire', 'GET', $query), 'admin');
    }

    public function test_les_options_de_role_ont_des_libelles_francais(): void
    {
        $roles = collect($this->annuaire([])['filterOptions']['roles']);

        foreach (self::ROLES as $role) {
            $option = $roles->firstWhere('value', $role);
            $this->assertNotNull($option, "Option manquante pour le rôle {$role}");
            $this->assertSame(User::roleLabel($role), $option['label']);
            $this->assertStringNotContainsString('_', $option['label']);
        }

        $this->assertSame('Membre de famille', $roles->firstWhere('value', 'membre_famille')['label']);
        $this->assertSame('Bureau des conducteurs', $roles->firstWhere('value', 'bureau_conducteur')['label']);
        $this->assertSame('Conducteur de classe', $roles->firstWhere('value', 'conducteur')['label']);
        // L'administrateur n'apparaît jamais dans l'annuaire
        $this->assertNull($roles->firstWhere('value', 'admin'));
    }

    public function test_le_filtre_par_role_fonctionne_dans_la_vue_membres(): void
    {
        foreach (self::ROLES as $role) {
            $ids = collect($this->annuaire(['view' => 'all', 'role' => $role])['members']['data'])->pluck('id');

            $this->assertContains($this->jeuParRole[$role]['user'], $ids, "Membre {$role} absent du résultat");
            $rolesRetournes = User::whereIn('id', $ids)->pluck('role')->unique()->values()->all();
            $this->assertSame([$role], $rolesRetournes, "Filtre {$role} : rôles inattendus");
        }
    }

    public function test_le_filtre_par_role_ne_garde_que_les_familles_concernees(): void
    {
        foreach (self::ROLES as $role) {
            $ids = collect($this->annuaire(['view' => 'families', 'role' => $role])['families']['data'])->pluck('id');

            $this->assertContains($this->jeuParRole[$role]['family'], $ids, "Famille du rôle {$role} absente");
            foreach ($ids as $familyId) {
                $this->assertTrue(
                    DB::table('users')->where('family_id', $familyId)->where('role', $role)->exists(),
                    "Famille {$familyId} listée sans membre {$role}"
                );
            }
        }
    }

    public function test_le_filtre_par_role_ne_garde_que_les_classes_concernees(): void
    {
        foreach (self::ROLES as $role) {
            $ids = collect($this->annuaire(['view' => 'classes', 'role' => $role])['classes']['data'])->pluck('id');

            $this->assertContains($this->jeuParRole[$role]['classe'], $ids, "Classe du rôle {$role} absente");
            foreach ($ids as $classeId) {
                $this->assertTrue(
                    DB::table('users')->where('classe_id', $classeId)->where('role', $role)->exists(),
                    "Classe {$classeId} listée sans membre {$role}"
                );
            }
        }
    }
}
