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
        // Corriger le typo VIREVENT → VIREMENT dans l'ENUM mode_paiement de la table paiements
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE paiements MODIFY mode_paiement ENUM('MOBILE_MONEY','ESPECES','VIREMENT','CHEQUE') NOT NULL DEFAULT 'MOBILE_MONEY'");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revenir au typo original
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE paiements MODIFY mode_paiement ENUM('MOBILE_MONEY','ESPECES','VIREVENT','CHEQUE') NOT NULL DEFAULT 'MOBILE_MONEY'");
        }
    }
};