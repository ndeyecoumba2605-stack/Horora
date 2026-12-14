<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PostgreSQL uniquement ; les tests SQLite créent leurs propres tables.
        // Si le schéma est déjà chargé, on ne touche à rien.
        if (DB::connection()->getDriverName() !== 'pgsql' || Schema::hasTable('utilisateur')) {
            return;
        }

        DB::unprepared(file_get_contents(base_path('../database/schema.sql')));
    }

    public function down(): void
    {
        // Utiliser "php artisan migrate:fresh" pour repartir de zéro.
    }
};