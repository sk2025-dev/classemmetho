<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_president_conducteurs')->default(false)->after('role');
        });

        // Convertir les utilisateurs qui avaient le rôle 'president_conducteurs'
        // ou la fonction "Président des conducteurs" vers le nouveau booléen
        // (le rôle president_conducteurs n'est pas un rôle exclusif mais une désignation)
        DB::table('users')
            ->where('role', 'president_conducteurs')
            ->update(['role' => 'conducteur', 'is_president_conducteurs' => true]);

        // Aussi convertir ceux qui ont la fonction "Président des conducteurs"
        // mais sont restés avec rôle 'conducteur'
        DB::table('users as u')
            ->join('fonctions as f', 'u.fonction_id', '=', 'f.id')
            ->where('f.nom', 'Président des conducteurs')
            ->update(['u.is_president_conducteurs' => true]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_president_conducteurs');
        });
    }
};