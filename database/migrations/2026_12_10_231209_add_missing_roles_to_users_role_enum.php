<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Ajouter les rôles manquants : tresorier, president_conducteurs, fimeco_responsable, fimeco_point_focal
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY role ENUM('admin','pasteur','bureau_conducteur','conducteur','secretariat','responsable_famille','membre_famille','tresorier','president_conducteurs','fimeco_responsable','fimeco_point_focal') NOT NULL DEFAULT 'membre_famille'");
        } else {
            // Pour SQLite, on ne peut pas modifier l'ENUM facilement, on change en string
            Schema::table('users', function (Blueprint $table) {
                $table->string('role', 50)->default('membre_famille')->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revenir à l'enum précédente
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY role ENUM('admin','pasteur','bureau_conducteur','conducteur','secretariat','responsable_famille','membre_famille') NOT NULL DEFAULT 'membre_famille'");
        } else {
            Schema::table('users', function (Blueprint $table) {
                $table->string('role', 50)->default('membre_famille')->change();
            });
        }
    }
};