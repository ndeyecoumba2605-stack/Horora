<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('occupation', function (Blueprint $table) {
            $table->string('lien_visio', 255)->nullable();
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX occupation_lien_visio_unique ON occupation (lien_visio) WHERE lien_visio IS NOT NULL');
        }

        // Reprise : les séances déjà en ligne reçoivent leur lien.
        $base = rtrim(config('services.jitsi.url'), '/');
        DB::table('occupation')->where('type', 'SEANCE')->where('en_ligne', true)->orderBy('id')->each(
            fn ($o) => DB::table('occupation')->where('id', $o->id)->update([
                'lien_visio' => $base.'/Kronos'.Str::random(20),
            ])
        );
    }

    public function down(): void
    {
        Schema::table('occupation', fn (Blueprint $table) => $table->dropColumn('lien_visio'));
    }
};