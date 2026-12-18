<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversation', function (Blueprint $table) {
            $table->id();
            $table->string('type', 15);
            // Identifie la conversation : une seule par couple, promotion ou délégué/enseignant.
            $table->string('cle', 60)->unique();
            $table->foreignId('promotion_id')->nullable()->constrained('promotion')->cascadeOnDelete();
            $table->foreignId('enseignant_id')->nullable()->constrained('utilisateur')->cascadeOnDelete();
            $table->foreignId('createur_id')->nullable()->constrained('utilisateur')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('conversation_participant', function (Blueprint $table) {
            $table->foreignId('conversation_id')->constrained('conversation')->cascadeOnDelete();
            $table->foreignId('utilisateur_id')->constrained('utilisateur')->cascadeOnDelete();
            // Dernier message lu : sert à compter les non lus.
            $table->unsignedBigInteger('lu_jusqua')->nullable();
            $table->primary(['conversation_id', 'utilisateur_id']);
        });

        Schema::create('message', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversation')->cascadeOnDelete();
            $table->foreignId('auteur_id')->nullable()->constrained('utilisateur')->nullOnDelete();
            $table->text('contenu');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['conversation_id', 'id']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE conversation ADD CONSTRAINT conversation_type_ck CHECK (type IN ('RESP_PROF','GROUPE_PROMO','DELEGUE_PROF'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('message');
        Schema::dropIfExists('conversation_participant');
        Schema::dropIfExists('conversation');
    }
};