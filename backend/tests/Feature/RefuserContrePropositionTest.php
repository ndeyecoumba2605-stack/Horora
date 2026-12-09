<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\PropositionController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RefuserContrePropositionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('notification');
        Schema::dropIfExists('proposition_creneau');
        Schema::dropIfExists('occupation');
        Schema::dropIfExists('emploi_du_temps');
        Schema::dropIfExists('filiere');
        Schema::dropIfExists('utilisateur');

        Schema::create('utilisateur', function (Blueprint $table) {
            $table->id();
            $table->string('role');
        });
        Schema::create('filiere', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('responsable_id');
        });
        Schema::create('emploi_du_temps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('filiere_id');
        });
        Schema::create('occupation', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->unsignedBigInteger('edt_id');
            $table->unsignedBigInteger('enseignant_id');
        });
        Schema::create('proposition_creneau', function (Blueprint $table) {
            $table->id();
            $table->dateTime('debut');
            $table->dateTime('fin');
            $table->string('statut');
            $table->dateTime('delai_reponse')->nullable();
            $table->unsignedBigInteger('occupation_id');
            $table->unsignedBigInteger('enseignant_id');
            $table->timestamps();
        });
        Schema::create('notification', function (Blueprint $table) {
            $table->id();
            $table->text('message');
            $table->string('type');
            $table->string('canal');
            $table->dateTime('date_envoi');
            $table->boolean('lue');
            $table->unsignedBigInteger('utilisateur_id');
        });

        DB::table('utilisateur')->insert([
            ['id' => 10, 'role' => 'RESPONSABLE'],
            ['id' => 20, 'role' => 'ENSEIGNANT'],
            ['id' => 30, 'role' => 'ETUDIANT'],
        ]);
        DB::table('filiere')->insert(['id' => 5, 'responsable_id' => 10]);
        DB::table('emploi_du_temps')->insert(['id' => 6, 'filiere_id' => 5]);
        DB::table('occupation')->insert([
            'id' => 7,
            'type' => 'SEANCE',
            'edt_id' => 6,
            'enseignant_id' => 20,
        ]);
        DB::table('proposition_creneau')->insert([
            'id' => 8,
            'debut' => '2026-12-10 09:00:00',
            'fin' => '2026-12-10 10:00:00',
            'statut' => 'CONTRE_PROPOSE',
            'occupation_id' => 7,
            'enseignant_id' => 20,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_refusing_a_counterproposal_notifies_only_its_teacher(): void
    {
        $responsable = new User();
        $responsable->setAttribute('id', 10);
        $responsable->setAttribute('role', 'RESPONSABLE');
        $request = Request::create('/api/v1/propositions/8/refuser-contre-proposition', 'POST');
        $request->setUserResolver(fn () => $responsable);

        $response = app(PropositionController::class)->refuserContreProposition($request, 8);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('REFUSE', $response->getData(true)['statut']);
        self::assertDatabaseHas('notification', [
            'utilisateur_id' => 20,
            'type' => 'PROPOSITION',
        ]);
        self::assertDatabaseMissing('notification', ['utilisateur_id' => 10]);
        self::assertDatabaseMissing('notification', ['utilisateur_id' => 30]);
        self::assertSame(1, DB::table('notification')->count());
    }
}
