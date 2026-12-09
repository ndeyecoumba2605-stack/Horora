<?php

namespace Tests\Unit;

use App\Models\EmploiDuTemps;
use App\Models\Filiere;
use App\Models\Groupe;
use App\Models\Occupation;
use App\Support\Api\NotificationDispatcher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NotificationDispatcherRecipientsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('etudiant_groupe');
        Schema::dropIfExists('utilisateur');
        Schema::create('utilisateur', function (Blueprint $table) {
            $table->id();
            $table->string('role');
            $table->unsignedBigInteger('promotion_id')->nullable();
            $table->boolean('actif')->default(true);
        });
        Schema::create('etudiant_groupe', function (Blueprint $table) {
            $table->unsignedBigInteger('utilisateur_id');
            $table->unsignedBigInteger('groupe_id');
        });
    }

    public function test_a_responsable_proposal_targets_only_its_teacher(): void
    {
        self::assertSame(
            [20],
            NotificationDispatcher::teacherRecipients($this->buildSession())->all()
        );
    }

    public function test_teacher_acceptance_targets_only_the_responsable(): void
    {
        self::assertSame(
            [10],
            NotificationDispatcher::responsableRecipients($this->buildSession())->all()
        );
    }

    public function test_a_teacher_counterproposal_targets_only_the_responsable(): void
    {
        self::assertSame(
            [10],
            NotificationDispatcher::responsableRecipients($this->buildSession())->all()
        );
    }

    public function test_final_session_change_excludes_teacher_and_responsable_and_targets_only_the_relevant_group(): void
    {
        DB::table('utilisateur')->insert([
            ['id' => 10, 'role' => 'RESPONSABLE', 'promotion_id' => null, 'actif' => true],
            ['id' => 20, 'role' => 'ENSEIGNANT', 'promotion_id' => null, 'actif' => true],
            ['id' => 30, 'role' => 'ETUDIANT', 'promotion_id' => 8, 'actif' => true],
            ['id' => 31, 'role' => 'ETUDIANT', 'promotion_id' => 8, 'actif' => true],
            ['id' => 32, 'role' => 'ETUDIANT', 'promotion_id' => 8, 'actif' => true],
            ['id' => 40, 'role' => 'SCOLARITE', 'promotion_id' => null, 'actif' => true],
        ]);
        DB::table('etudiant_groupe')->insert([
            ['utilisateur_id' => 30, 'groupe_id' => 100],
            ['utilisateur_id' => 31, 'groupe_id' => 101],
        ]);

        $recipients = NotificationDispatcher::finalSessionRecipients($this->buildSession(), [10, 20]);

        self::assertEqualsCanonicalizing([30, 40], $recipients->all());
    }

    private function buildSession(): Occupation
    {
        $filiere = new Filiere();
        $filiere->setAttribute('responsable_id', 10);

        $emploi = new EmploiDuTemps();
        $emploi->setRelation('filiere', $filiere);

        $groupe = new Groupe();
        $groupe->setAttribute('id', 100);

        $session = new Occupation();
        $session->setAttribute('enseignant_id', 20);
        $session->setAttribute('promotion_id', 8);
        $session->setAttribute('salle_id', 5);
        $session->setRelation('emploiDuTemps', $emploi);
        $session->setRelation('groupes', new EloquentCollection([$groupe]));

        return $session;
    }
}
