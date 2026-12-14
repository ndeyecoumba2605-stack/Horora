<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enseignant_module', function (Blueprint $table) {
            $table->foreignId('enseignant_id')->constrained('utilisateur')->cascadeOnDelete();
            $table->foreignId('module_id')->constrained('module')->cascadeOnDelete();
            $table->string('type_seance', 2);
            $table->primary(['enseignant_id', 'module_id', 'type_seance']);
            $table->index('module_id');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE enseignant_module ADD CONSTRAINT enseignant_module_type_ck CHECK (type_seance::text IN ('CM','TD','TP'))");
        }

        // Reprise : un enseignant qui a déjà des séances reste habilité.
        DB::table('enseignant_module')->insertUsing(
            ['enseignant_id', 'module_id', 'type_seance'],
            DB::table('occupation')
                ->where('type', 'SEANCE')
                ->where('statut', '!=', 'ANNULEE')
                ->whereNotNull('enseignant_id')
                ->whereNotNull('module_id')
                ->whereNotNull('type_seance')
                ->select(['enseignant_id', 'module_id', DB::raw(
                    DB::connection()->getDriverName() === 'pgsql' ? 'type_seance::text' : 'type_seance'
                )])
                ->distinct()
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('enseignant_module');
    }
};
