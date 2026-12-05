<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('demandes_transfert_classe', function (Blueprint $table) {
            $table->foreignId('target_family_id')
                ->nullable()
                ->constrained('families')
                ->nullOnDelete()
                ->after('famille_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('demandes_transfert_classe', function (Blueprint $table) {
            //
        });
    }
};
