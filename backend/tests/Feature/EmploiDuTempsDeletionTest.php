<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmploiDuTempsDeletionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('occupation');
        Schema::dropIfExists('serie_seances');
        Schema::dropIfExists('emploi_du_temps');
        Schema::dropIfExists('filiere');
        Schema::dropIfExists('utilisateur');

        Schema::create('utilisateur', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('prenom');
            $table->string('email')->unique();
            $table->string('mot_de_passe');
            $table->string('role');
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('filiere', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('nom');
            $table->foreignId('responsable_id')->constrained('utilisateur')->restrictOnDelete();
        });

        Schema::create('emploi_du_temps', function (Blueprint $table) {
            $table->id();
            $table->string('semestre');
            $table->date('semaine_debut')->nullable();
            $table->string('statut');
            $table->unsignedInteger('version');
            $table->date('date_publication')->nullable();
            $table->foreignId('filiere_id')->constrained('filiere')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('serie_seances', function (Blueprint $table) {
            $table->id();
        });

        Schema::create('occupation', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->foreignId('edt_id')->nullable()->constrained('emploi_du_temps')->cascadeOnDelete();
            $table->foreignId('serie_id')->nullable()->constrained('serie_seances')->nullOnDelete();
        });
    }

    public function test_only_a_responsable_who_owns_the_filiere_can_delete_an_edt(): void
    {
        $owner = $this->createUser('RESPONSABLE');
        $otherResponsable = $this->createUser('RESPONSABLE');
        $admin = $this->createUser('ADMINISTRATEUR');
        $filiereId = $this->createFiliere($owner->id);
        $edtId = $this->createEdt($filiereId);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/emplois-du-temps/{$edtId}")
            ->assertForbidden();

        $this->actingAs($otherResponsable, 'sanctum')
            ->deleteJson("/api/v1/emplois-du-temps/{$edtId}")
            ->assertForbidden();

        $this->assertDatabaseHas('emploi_du_temps', ['id' => $edtId]);
    }

    public function test_deleting_a_draft_cascades_its_sessions_and_removes_only_orphan_series(): void
    {
        $responsable = $this->createUser('RESPONSABLE');
        $filiereId = $this->createFiliere($responsable->id);
        $draftId = $this->createEdt($filiereId);
        $otherEdtId = $this->createEdt($filiereId);
        $orphanSerieId = $this->createSerie();
        $sharedSerieId = $this->createSerie();
        $draftSessionId = $this->createSeance($draftId, $orphanSerieId);
        $this->createSeance($draftId, $sharedSerieId);
        $otherSessionId = $this->createSeance($otherEdtId, $sharedSerieId);

        $this->actingAs($responsable, 'sanctum')
            ->deleteJson("/api/v1/emplois-du-temps/{$draftId}")
            ->assertNoContent();

        $this->assertDatabaseMissing('emploi_du_temps', ['id' => $draftId]);
        $this->assertDatabaseMissing('occupation', ['id' => $draftSessionId]);
        $this->assertDatabaseMissing('serie_seances', ['id' => $orphanSerieId]);
        $this->assertDatabaseHas('serie_seances', ['id' => $sharedSerieId]);
        $this->assertDatabaseHas('occupation', ['id' => $otherSessionId, 'edt_id' => $otherEdtId]);
    }

    public function test_a_published_edt_cannot_be_deleted(): void
    {
        $responsable = $this->createUser('RESPONSABLE');
        $filiereId = $this->createFiliere($responsable->id);
        $edtId = $this->createEdt($filiereId, 'PUBLIE');

        $this->actingAs($responsable, 'sanctum')
            ->deleteJson("/api/v1/emplois-du-temps/{$edtId}")
            ->assertUnprocessable();

        $this->assertDatabaseHas('emploi_du_temps', ['id' => $edtId, 'statut' => 'PUBLIE']);
    }

    public function test_a_missing_edt_returns_not_found(): void
    {
        $responsable = $this->createUser('RESPONSABLE');

        $this->actingAs($responsable, 'sanctum')
            ->deleteJson('/api/v1/emplois-du-temps/999')
            ->assertNotFound();
    }

    private function createUser(string $role): User
    {
        static $nextUser = 1;

        return User::query()->create([
            'nom' => 'Responsable',
            'prenom' => 'Test',
            'email' => 'utilisateur' . $nextUser++ . '@horora.test',
            'mot_de_passe' => 'test-password',
            'role' => $role,
            'actif' => true,
        ]);
    }

    private function createFiliere(int $responsableId): int
    {
        return DB::table('filiere')->insertGetId([
            'code' => 'INFO',
            'nom' => 'Informatique',
            'responsable_id' => $responsableId,
        ]);
    }

    private function createEdt(int $filiereId, string $statut = 'BROUILLON'): int
    {
        return DB::table('emploi_du_temps')->insertGetId([
            'semestre' => 'S1',
            'semaine_debut' => '2026-12-07',
            'statut' => $statut,
            'version' => 1,
            'date_publication' => $statut === 'PUBLIE' ? '2026-12-08' : null,
            'filiere_id' => $filiereId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createSerie(): int
    {
        return DB::table('serie_seances')->insertGetId([]);
    }

    private function createSeance(int $edtId, int $serieId): int
    {
        return DB::table('occupation')->insertGetId([
            'type' => 'SEANCE',
            'edt_id' => $edtId,
            'serie_id' => $serieId,
        ]);
    }
}
