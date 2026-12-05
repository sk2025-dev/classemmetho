<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // La colonne code_famille est maintenant créée dans la migration initiale create_families_table
        // Cette migration est conservée pour l'historique mais ne fait rien si la colonne existe déjà
        if (!Schema::hasColumn('families', 'code_famille')) {
            Schema::table('families', function (Blueprint $table) {
                $table->string('code_famille', 20)->nullable()->unique()->after('nom');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('families', 'code_famille')) {
            Schema::table('families', function (Blueprint $table) {
                $table->dropUnique(['code_famille']);
                $table->dropColumn('code_famille');
            });
        }
    }
};
