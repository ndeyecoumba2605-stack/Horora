<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('message', function (Blueprint $table) {
            $table->string('type', 10)->default('TEXTE');
            $table->timestamp('modifie_at')->nullable();
            $table->timestamp('supprime_at')->nullable();
            // Dernier changement (modification, suppression, vote) : sert à l'actualisation.
            $table->timestamp('maj_at', 6)->nullable();
        });

        Schema::create('piece_jointe', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('message')->cascadeOnDelete();
            $table->string('nom', 190);
            $table->string('chemin', 255);
            $table->string('type_mime', 120);
            $table->unsignedInteger('taille');
            $table->index('message_id');
        });

        Schema::create('sondage', function (Blueprint $table) {
            $table->foreignId('message_id')->primary()->constrained('message')->cascadeOnDelete();
            $table->boolean('choix_multiple')->default(false);
            $table->timestamp('cloture_at')->nullable();
            $table->boolean('ferme')->default(false);
        });

        Schema::create('sondage_option', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('message')->cascadeOnDelete();
            $table->string('libelle', 120);
            $table->unsignedSmallInteger('position');
            $table->index('message_id');
        });

        Schema::create('sondage_vote', function (Blueprint $table) {
            $table->foreignId('option_id')->constrained('sondage_option')->cascadeOnDelete();
            $table->foreignId('utilisateur_id')->constrained('utilisateur')->cascadeOnDelete();
            $table->foreignId('message_id')->constrained('message')->cascadeOnDelete();
            $table->primary(['option_id', 'utilisateur_id']);
            $table->index(['message_id', 'utilisateur_id']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE message ADD CONSTRAINT message_type_ck CHECK (type IN ('TEXTE','SONDAGE'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sondage_vote');
        Schema::dropIfExists('sondage_option');
        Schema::dropIfExists('sondage');
        Schema::dropIfExists('piece_jointe');
        Schema::table('message', fn (Blueprint $table) => $table->dropColumn(['type', 'modifie_at', 'supprime_at', 'maj_at']));
    }
};