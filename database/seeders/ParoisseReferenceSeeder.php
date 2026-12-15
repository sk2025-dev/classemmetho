<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Ville;
use App\Models\Fonction;
use App\Models\Classe;

class ParoisseReferenceSeeder extends Seeder
{
    public function run(): void
    {
        // Villes
        $villes = [
            ['nom' => 'Abidjan', 'code_postal' => '01 BP', 'description' => 'Capitale économique'],
            ['nom' => 'Yamoussoukro', 'code_postal' => '02 BP', 'description' => 'Capitale politique'],
            ['nom' => 'Bouaké', 'code_postal' => '03 BP', 'description' => 'Deuxième ville'],
            ['nom' => 'Daloa', 'code_postal' => '04 BP', 'description' => 'Centre-ouest'],
            ['nom' => 'San-Pédro', 'code_postal' => '05 BP', 'description' => 'Port autonome'],
        ];
        foreach ($villes as $v) {
            Ville::firstOrCreate(['nom' => $v['nom']], $v);
        }
        $this->command->info('Villes : ' . Ville::count() . ' créées.');

        // Fonctions
        $fonctions = [
            ['nom' => 'Pasteur', 'description' => 'Pasteur principal', 'is_forbidden' => false],
            ['nom' => 'Pasteur Adjoint', 'description' => 'Pasteur adjoint', 'is_forbidden' => false],
            ['nom' => 'Conducteur', 'description' => 'Conducteur de classe', 'is_forbidden' => false],
            ['nom' => 'Trésorier', 'description' => 'Trésorier de classe', 'is_forbidden' => false],
            ['nom' => 'Secrétaire', 'description' => 'Secrétaire de classe', 'is_forbidden' => false],
            ['nom' => 'Choriste', 'description' => 'Membre de la chorale', 'is_forbidden' => false],
            ['nom' => 'Diacre', 'description' => 'Diacre', 'is_forbidden' => false],
            ['nom' => 'Ancien', 'description' => 'Ancien', 'is_forbidden' => false],
            ['nom' => 'Marqueur de présence', 'description' => 'Marqueur de présence', 'is_forbidden' => true],
            ['nom' => 'Président des conducteurs', 'description' => 'Président des conducteurs', 'is_forbidden' => true],
            ['nom' => 'Responsable FIMECO', 'description' => 'Responsable FIMECO global', 'is_forbidden' => false],
            ['nom' => 'Point Focal FIMECO', 'description' => 'Point focal FIMECO par classe', 'is_forbidden' => false],
        ];
        foreach ($fonctions as $f) {
            Fonction::firstOrCreate(['nom' => $f['nom']], $f);
        }
        $this->command->info('Fonctions : ' . Fonction::count() . ' créées.');

        // Classes
        $classes = [
            ['nom' => 'Classe Wesley', 'description' => 'Première classe méthodiste', 'status' => 'active'],
            ['nom' => 'Classe Béthanie', 'description' => 'Deuxième classe méthodiste', 'status' => 'active'],
            ['nom' => 'Classe Ebenezer', 'description' => 'Troisième classe méthodiste', 'status' => 'active'],
            ['nom' => 'Classe Canaan', 'description' => 'Quatrième classe méthodiste', 'status' => 'active'],
            ['nom' => 'Classe Shalom', 'description' => 'Cinquième classe méthodiste', 'status' => 'active'],
        ];
        foreach ($classes as $c) {
            Classe::firstOrCreate(['nom' => $c['nom']], $c);
        }
        $this->command->info('Classes : ' . Classe::count() . ' créées.');

        // Campagne sacrement par défaut
        DB::table('campagnes_sacrements')->updateOrInsert(
            ['annee' => now()->year],
            [
                'titre' => 'Campagne Baptême ' . now()->year,
                'date_ouverture' => now()->startOfYear(),
                'date_fermeture' => now()->endOfYear(),
                'statut' => 'ouverte',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
        $this->command->info('Campagne sacrement par défaut créée.');
    }
}