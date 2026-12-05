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
            DB::statement("ALTER TABLE paiements MODIFY mode_paiement ENUM('MOBILE_MONEY','ESPECES','VIREVENT','CHEQUE') NOT NULL DEFAULT 'MOBILE_MONEY'");
        } else {
            // SQLite: pas d'ENUM
            Schema::table('paiements', function (Blueprint $table) {
                $table->string('mode_paiement', 50)->default('MOBILE_MONEY')->change();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'mariadb') {
            DB::statement("ALTER TABLE paiements MODIFY mode_paiement ENUM('MOBILE_MONEY','ESPECES','VIREVENT') NOT NULL DEFAULT 'MOBILE_MONEY'");
        } else {
            // SQLite: pas d'ENUM
            Schema::table('paiements', function (Blueprint $table) {
                $table->string('mode_paiement', 50)->default('MOBILE_MONEY')->change();
            });
        }
    }
};
