<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Emplois du temps hebdomadaires : chaque EDT peut porter le lundi de sa semaine.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('emploi_du_temps', function (Blueprint $table) {
            $table->date('semaine_debut')->nullable()->after('semestre');
            $table->unique(['filiere_id', 'semaine_debut'], 'edt_filiere_semaine_unique');
        });
    }

    public function down(): void
    {
        Schema::table('emploi_du_temps', function (Blueprint $table) {
            $table->dropUnique('edt_filiere_semaine_unique');
            $table->dropColumn('semaine_debut');
        });
    }
};