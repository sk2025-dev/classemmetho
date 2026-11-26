<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Classe;
use App\Models\Fonction;
use App\Models\Ville;

class ReferenceDataSeeder extends Seeder
{
    /**
     * Seed reference data in FK order: villes → classes → fonctions
     * (users/families dépendent de ces tables)
     */
    public function run(): void
    {
        $this->seedVilles();
        $this->seedClasses();
        $this->seedFonctions();
    }

    private function seedVilles(): void
    {
        $villes = [
            // Communes d'Abidjan
            ['nom' => 'Abidjan', 'code' => 'ABJ', 'region' => 'Abidjan'],
            ['nom' => 'Adjamé', 'code' => 'ADJ', 'region' => 'Abidjan'],
            ['nom' => 'Abobo', 'code' => 'ABO', 'region' => 'Abidjan'],
            ['nom' => 'Plateau', 'code' => 'PLT', 'region' => 'Abidjan'],
            ['nom' => 'Cocody', 'code' => 'CCD', 'region' => 'Abidjan'],
            ['nom' => 'Yopougon', 'code' => 'YPG', 'region' => 'Abidjan'],
            ['nom' => 'Marcory', 'code' => 'MCR', 'region' => 'Abidjan'],
            ['nom' => 'Treichville', 'code' => 'TRV', 'region' => 'Abidjan'],
            ['nom' => 'Port-Bouët', 'code' => 'PBE', 'region' => 'Abidjan'],
            ['nom' => 'Attécoubé', 'code' => 'ATC', 'region' => 'Abidjan'],
            ['nom' => 'Koumassi', 'code' => 'KMS', 'region' => 'Abidjan'],
            ['nom' => 'Bingerville', 'code' => 'BGV', 'region' => 'Abidjan'],
            ['nom' => 'Songon', 'code' => 'SGN', 'region' => 'Abidjan'],

            // Quartiers / zones de Cocody
            ['nom' => 'Riviera', 'code' => 'RIV', 'region' => 'Abidjan'],
            ['nom' => 'Angré', 'code' => 'AGR', 'region' => 'Abidjan'],
            ['nom' => 'Bonoumin', 'code' => 'BNM', 'region' => 'Abidjan'],
            ['nom' => 'Deux-Plateaux', 'code' => 'DXP', 'region' => 'Abidjan'],
            ['nom' => 'Anono', 'code' => 'ANO', 'region' => 'Abidjan'],
            ['nom' => 'Djibi', 'code' => 'DJB', 'region' => 'Abidjan'],
            ['nom' => 'Faya', 'code' => 'FYA', 'region' => 'Abidjan'],
            ['nom' => 'Akouédo', 'code' => 'AKD', 'region' => 'Abidjan'],
            ['nom' => 'Attoban', 'code' => 'ATB', 'region' => 'Abidjan'],
            ['nom' => 'Palmeraie', 'code' => 'PAL', 'region' => 'Abidjan'],

            // Autres communes proches
            ['nom' => 'Vridi', 'code' => 'VRD', 'region' => 'Abidjan'],
            ['nom' => 'Grand-Bassam', 'code' => 'GBA', 'region' => 'Sud-Comoé'],
            ['nom' => 'Bassam', 'code' => 'BAS', 'region' => 'Sud-Comoé'],
            ['nom' => 'Bonoua', 'code' => 'BNA', 'region' => 'Sud-Comoé'],
            ['nom' => 'Jacqueville', 'code' => 'JAC', 'region' => 'Grands-Ponts'],
            ['nom' => 'Alépé', 'code' => 'ALE', 'region' => 'La Mé'],

            // District du Haut-Sassandra
            ['nom' => 'Sassandra', 'code' => 'SAS', 'region' => 'Haut-Sassandra'],
            ['nom' => 'Tabou', 'code' => 'TAB', 'region' => 'Haut-Sassandra'],
            ['nom' => 'Guéyo', 'code' => 'GUE', 'region' => 'Haut-Sassandra'],
            ['nom' => 'Issia', 'code' => 'ISS', 'region' => 'Haut-Sassandra'],
            ['nom' => 'Soubré', 'code' => 'SOU', 'region' => 'Haut-Sassandra'],
            ['nom' => 'Saïoua', 'code' => 'SAI', 'region' => 'Haut-Sassandra'],
            ['nom' => 'Oumé', 'code' => 'OUM', 'region' => 'Haut-Sassandra'],

            // District de San-Pédro
            ['nom' => 'San-Pédro', 'code' => 'SPE', 'region' => 'San-Pédro'],
            ['nom' => 'Tiassalé', 'code' => 'TIA', 'region' => 'Agnéby-Tiassa'],
            ['nom' => 'Grebo', 'code' => 'GRB', 'region' => 'San-Pédro'],
            ['nom' => 'Azaguié', 'code' => 'AZA', 'region' => 'Agnéby-Tiassa'],

            // Région des Savanes
            ['nom' => 'Korhogo', 'code' => 'KOR', 'region' => 'Savanes'],
            ['nom' => 'Ferké', 'code' => 'FER', 'region' => 'Savanes'],
            ['nom' => 'Odienné', 'code' => 'ODI', 'region' => 'Savanes'],
            ['nom' => 'Boundiali', 'code' => 'BOU', 'region' => 'Savanes'],
            ['nom' => 'Katiola', 'code' => 'KAT', 'region' => 'Vallée du Bandama'],
            ['nom' => 'Sinématiali', 'code' => 'SIN', 'region' => 'Savanes'],
            ['nom' => 'Dikodougou', 'code' => 'DIK', 'region' => 'Savanes'],

            // Région du Nord
            ['nom' => 'Bouna', 'code' => 'BNA', 'region' => 'Zanzan'],
            ['nom' => 'Bondoukou', 'code' => 'BDK', 'region' => 'Zanzan'],
            ['nom' => 'Nassian', 'code' => 'NAS', 'region' => 'Zanzan'],
            ['nom' => 'Doropo', 'code' => 'DOR', 'region' => 'Zanzan'],

            // Centre
            ['nom' => 'Gagnoa', 'code' => 'GAG', 'region' => 'Gôh'],
            ['nom' => 'Bongouanou', 'code' => 'BNG', 'region' => 'Lacs'],
            ['nom' => 'Dimbokro', 'code' => 'DIM', 'region' => 'Lacs'],
            ['nom' => 'Adzopé', 'code' => 'ADZ', 'region' => 'La Mé'],

            // Marahoué
            ['nom' => 'Yamoussoukro', 'code' => 'YAM', 'region' => 'Yamoussoukro'],
            ['nom' => 'Tiébissou', 'code' => 'TIE', 'region' => 'Marahoué'],
            ['nom' => 'Toumodi', 'code' => 'TOU', 'region' => 'Marahoué'],

            // Comoé
            ['nom' => 'Abengourou', 'code' => 'ABE', 'region' => 'Indénié-Djuablin'],
            ['nom' => 'Aboisso', 'code' => 'ABO', 'region' => 'Sud-Comoé'],
            ['nom' => 'Agnibilékrou', 'code' => 'AGN', 'region' => 'Indénié-Djuablin'],

            // Vallée du Bandama
            ['nom' => 'Bouaké', 'code' => 'BKE', 'region' => 'Vallée du Bandama'],
            ['nom' => 'Sakassou', 'code' => 'SAK', 'region' => 'Vallée du Bandama'],
            ['nom' => 'Béoumi', 'code' => 'BEO', 'region' => 'Vallée du Bandama'],
            ['nom' => 'Botro', 'code' => 'BOT', 'region' => 'Vallée du Bandama'],
        ];

        $now = now();
        $rows = array_map(fn($v) => array_merge($v, [
            'created_at' => $now,
            'updated_at' => $now,
        ]), $villes);

        DB::table('villes')->insertOrIgnore($rows);

        $this->command->info('Villes : ' . Ville::count() . ' enregistrées.');
    }

    private function seedClasses(): void
    {
        $classes = [
            ['nom' => 'BETHANIE', 'description' => 'Classe Bethanie'],
            ['nom' => 'ISRAEL', 'description' => 'Classe Israel'],
            ['nom' => 'NOUVELLE JERUSALEM', 'description' => 'Classe Nouvelle Jerusalem'],
            ['nom' => 'BETHEL', 'description' => 'Classe Bethel'],
            ['nom' => 'BETHESDA', 'description' => 'Classe Bethesda'],
            ['nom' => 'SHEKINA', 'description' => 'Classe Shekina'],
            ['nom' => 'CITE DE GRACE', 'description' => 'Classe Cité de Grâce'],
            ['nom' => 'BERAKA', 'description' => 'Classe Beraka'],
            ['nom' => 'SION', 'description' => 'Classe Sion'],
            ['nom' => 'SILOE', 'description' => 'Classe Siloé'],
            ['nom' => 'CANAAN', 'description' => 'Classe Canaan'],
        ];

        $now = now();
        $rows = array_map(fn($c) => array_merge($c, [
            'status' => 'active',
            'capacity' => 100,
            'has_tribus' => false,
            'carte_virtuelle_active' => true,
            'nombre_membres' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]), $classes);

        DB::table('classes')->insertOrIgnore($rows);

        $this->command->info('Classes : ' . Classe::count() . ' enregistrées.');
    }

    private function seedFonctions(): void
    {
        $fonctions = [
            'Choriste',
            'Conducteur',
            'Conseiller',
            'Instrumentiste',
            'Maître de Chœur',
            'Membre',
            'Membre COCOM',
            'Membre groupe musicale',
            'Moniteur',
            'Monitrice',
            'Pasteur Principal',
            'Pianiste',
            'Prédicateur',
            'Président COMEFA',
            'Président COMITE EGLISE',
            'Président des Conducteurs',
            'Président des Laïcs',
            'Président des Prédicateurs',
            'Protocole',
            'Responsable FIMECO',
            'Responsable Morev',
            'Responsable enfants',
            'Responsable femmes',
            'Responsable groupe musicale',
            'Responsable jeunesse',
            'Secrétaire',
            'Société',
            'Trésorier',
            'Vice Président des Laïcs',
        ];

        $now = now();
        $rows = array_map(fn($nom) => [
            'nom' => $nom,
            'description' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ], $fonctions);

        DB::table('fonctions')->insertOrIgnore($rows);

        $this->command->info('Fonctions : ' . Fonction::count() . ' enregistrées.');
    }
}