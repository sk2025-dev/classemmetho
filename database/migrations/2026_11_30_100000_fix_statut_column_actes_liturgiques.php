<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('actes_liturgiques')) {
            return;
        }

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            // Change from ENUM to VARCHAR(60) to support all status values
            // and be compatible with future additions
            DB::statement("ALTER TABLE actes_liturgiques MODIFY COLUMN statut VARCHAR(60) NOT NULL DEFAULT 'SOUMISE'");
        } elseif ($driver === 'sqlite') {
            // SQLite doesn't support ENUM - it's already TEXT
            // But we ensure the column exists with proper default
            // No action needed for SQLite as it treats ENUM as TEXT
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('actes_liturgiques')) {
            return;
        }

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            // Revert to ENUM with all known values
            DB::statement("ALTER TABLE actes_liturgiques MODIFY COLUMN statut ENUM(
                'SOUMISE',
                'EN_ATTENTE_CONDUCTEUR',
                'TRANSMISE_AU_BUREAU_CONDUCTEUR',
                'REFUSEE_PAR_BUREAU_CONDUCTEUR',
                'TRANSMISE_AU_PASTEUR',
                'VALIDEE',
                'REFUSEE_PAR_CONDUCTEUR',
                'REFUSEE_PAR_BUREAU_CONDUCTEUR',
                'REFUSEE_PAR_PASTEUR',
                'REFUSEE_PAR_ADMIN',
                'CELEBRE',
                'TERMINE',
                'PUBLIEE',
                'ARCHIVEE'
            ) NOT NULL DEFAULT 'SOUMISE'");
        }
    }
};