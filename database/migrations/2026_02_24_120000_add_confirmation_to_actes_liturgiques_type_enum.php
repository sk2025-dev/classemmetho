<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SQLite ne supporte pas ALTER TABLE ... MODIFY COLUMN ni les ENUM
        // Cette migration a déjà été exécutée en production (MySQL/PostgreSQL)
        // On la saute pour SQLite
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::statement("
            ALTER TABLE actes_liturgiques
            MODIFY COLUMN type_acte ENUM(
                'bapteme',
                'premiere_communion',
                'confirmation',
                'mariage',
                'naissance',
                'deces'
            ) NOT NULL
        ");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::table('actes_liturgiques')
            ->where('type_acte', 'confirmation')
            ->delete();

        DB::statement("
            ALTER TABLE actes_liturgiques
            MODIFY COLUMN type_acte ENUM(
                'bapteme',
                'premiere_communion',
                'mariage',
                'naissance',
                'deces'
            ) NOT NULL
        ");
    }
};
