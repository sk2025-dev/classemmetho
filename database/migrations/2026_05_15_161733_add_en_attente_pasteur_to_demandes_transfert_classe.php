<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'mariadb') {
            DB::statement("ALTER TABLE `demandes_transfert_classe` MODIFY COLUMN `statut` ENUM(
                'SOUMISE',
                'EN_ATTENTE_SOURCE',
                'VALIDEE_SOURCE',
                'EN_ATTENTE_ACCUEIL',
                'VALIDEE_ACCUEIL',
                'EN_ATTENTE_PASTEUR',
                'TERMINEE',
                'REFUSEE'
            ) NOT NULL DEFAULT 'SOUMISE'");
        } else {
            // SQLite: pas d'ENUM, utiliser string avec check constraint ou validation app
            Schema::table('demandes_transfert_classe', function (Blueprint $table) {
                $table->string('statut', 50)->default('SOUMISE')->change();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'mariadb') {
            DB::statement("ALTER TABLE `demandes_transfert_classe` MODIFY COLUMN `statut` ENUM(
                'SOUMISE',
                'EN_ATTENTE_SOURCE',
                'VALIDEE_SOURCE',
                'EN_ATTENTE_ACCUEIL',
                'VALIDEE_ACCUEIL',
                'TERMINEE',
                'REFUSEE'
            ) NOT NULL DEFAULT 'SOUMISE'");
        } else {
            // SQLite: pas d'ENUM
            Schema::table('demandes_transfert_classe', function (Blueprint $table) {
                $table->string('statut', 50)->default('SOUMISE')->change();
            });
        }
    }
};
