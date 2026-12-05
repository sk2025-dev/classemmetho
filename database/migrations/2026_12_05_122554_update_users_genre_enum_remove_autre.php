<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();

        // Only run this migration for MySQL - SQLite uses CHECK constraints
        // that are handled by the original migration and validated by FormRequests
        if ($driver !== 'mysql') {
            return;
        }

        // Modifier l'enum genre pour supprimer 'Autre' - MySQL
        DB::statement("ALTER TABLE users MODIFY COLUMN genre ENUM('M', 'F') NULL DEFAULT NULL AFTER prenom");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = DB::getDriverName();

        // Only run this migration for MySQL
        if ($driver !== 'mysql') {
            return;
        }

        // Restaurer l'enum avec 'Autre' en cas de rollback
        DB::statement("ALTER TABLE users MODIFY COLUMN genre ENUM('M', 'F', 'Autre') NULL DEFAULT NULL AFTER prenom");
    }
};
