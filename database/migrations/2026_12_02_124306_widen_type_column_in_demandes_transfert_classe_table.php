<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Changes the 'type' column from ENUM('member','family') to VARCHAR(50)
     * to support new types: 'member_emancipation', 'member_attach'
     * Compatible with both MySQL and SQLite.
     */
    public function up(): void
    {
        if (!Schema::hasTable('demandes_transfert_classe')) {
            return;
        }

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            // MySQL: Direct ALTER TABLE to change ENUM to VARCHAR
            DB::statement("ALTER TABLE demandes_transfert_classe MODIFY type VARCHAR(50) NOT NULL DEFAULT 'member'");
        } elseif ($driver === 'sqlite') {
            // SQLite: ENUM doesn't exist natively, it's stored as TEXT with CHECK constraint
            // We need to recreate the table without the CHECK constraint
            // Laravel's change() method will handle table recreation for SQLite
            Schema::table('demandes_transfert_classe', function (Blueprint $table) {
                $table->string('type', 50)->default('member')->change();
            });
        } else {
            // Fallback for other drivers (PostgreSQL, etc.)
            Schema::table('demandes_transfert_classe', function (Blueprint $table) {
                $table->string('type', 50)->default('member')->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('demandes_transfert_classe')) {
            return;
        }

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            // Revert to ENUM with only original values
            DB::statement("ALTER TABLE demandes_transfert_classe MODIFY type ENUM('member','family') NOT NULL DEFAULT 'member'");
        } elseif ($driver === 'sqlite') {
            // SQLite: Recreate with CHECK constraint
            Schema::table('demandes_transfert_classe', function (Blueprint $table) {
                $table->string('type', 50)->default('member')->change();
            });
        } else {
            Schema::table('demandes_transfert_classe', function (Blueprint $table) {
                $table->string('type', 50)->default('member')->change();
            });
        }
    }
};