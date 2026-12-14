<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // La filière se déduit de la promotion : on ne la recopie pas.
        Schema::create('annees_scolaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotion_id')->constrained('promotion')->cascadeOnDelete();
            $table->string('libelle', 9);
            $table->date('date_debut');
            $table->date('date_fin_estimee');
            $table->string('statut', 10)->default('OUVERTE');
            $table->timestamps();
            $table->unique(['promotion_id', 'libelle']);
        });

        Schema::table('promotion', function (Blueprint $table) {
            $table->foreignId('delegue_id')->nullable()->constrained('utilisateur')->nullOnDelete();
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE annees_scolaires ADD CONSTRAINT annees_scolaires_ck CHECK (statut IN ('OUVERTE','CLOTUREE') AND date_debut < date_fin_estimee)");
            DB::statement("CREATE UNIQUE INDEX annees_scolaires_une_ouverte ON annees_scolaires (promotion_id) WHERE statut = 'OUVERTE'");
        }
    }

    public function down(): void
    {
        Schema::table('promotion', fn (Blueprint $table) => $table->dropConstrainedForeignId('delegue_id'));
        Schema::dropIfExists('annees_scolaires');
    }
};