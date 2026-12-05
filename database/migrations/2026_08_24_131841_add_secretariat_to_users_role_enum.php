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
            DB::statement("ALTER TABLE users MODIFY role ENUM('admin','pasteur','bureau_conducteur','conducteur','secretariat','responsable_famille','membre_famille') NOT NULL DEFAULT 'membre_famille'");
        } else {
            // SQLite: pas d'ENUM
            Schema::table('users', function (Blueprint $table) {
                $table->string('role', 50)->default('membre_famille')->change();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'mariadb') {
            DB::statement("ALTER TABLE users MODIFY role ENUM('admin','pasteur','bureau_conducteur','conducteur','responsable_famille','membre_famille') NOT NULL DEFAULT 'membre_famille'");
        } else {
            // SQLite: pas d'ENUM
            Schema::table('users', function (Blueprint $table) {
                $table->string('role', 50)->default('membre_famille')->change();
            });
        }
    }
};
