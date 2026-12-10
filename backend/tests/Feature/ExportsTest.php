<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ExportsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'seance_groupe',
            'etudiant_groupe',
            'occupation',
            'salle',
            'module',
            'groupe',
            'emploi_du_temps',
            'promotion',
            'filiere',
            'utilisateur',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('utilisateur', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('prenom')->nullable();
            $table->string('email')->unique();
            $table->string('mot_de_passe');
            $table->string('role');
            $table->boolean('actif')->default(true);
            $table->string('matricule')->nullable();
            $table->boolean('est_chef_departement')->default(false);
            $table->unsignedBigInteger('promotion_id')->nullable();
            $table->string('remember_token')->nullable();
            $table->timestamps();
        });

        Schema::create('filiere', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('nom');
            $table->unsignedBigInteger('responsable_id')->nullable();
            $table->timestamps();
        });

        Schema::create('promotion', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('filiere_id');
            $table->string('nom');
            $table->string('annee');
            $table->integer('effectif')->default(0);
            $table->boolean('groupes_tp_fixes')->default(false);
            $table->timestamps();
        });

        Schema::create('groupe', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->integer('effectif')->default(0);
            $table->unsignedBigInteger('promotion_id');
            $table->unsignedBigInteger('module_id')->nullable();
            $table->timestamps();
        });

        Schema::create('etudiant_groupe', function (Blueprint $table) {
            $table->unsignedBigInteger('utilisateur_id');
            $table->unsignedBigInteger('groupe_id');
        });

        Schema::create('emploi_du_temps', function (Blueprint $table) {
            $table->id();
            $table->string('semestre');
            $table->date('semaine_debut')->nullable();
            $table->string('statut');
            $table->unsignedInteger('version')->default(1);
            $table->date('date_publication')->nullable();
            $table->unsignedBigInteger('filiere_id');
            $table->timestamps();
        });

        Schema::create('module', function (Blueprint $table) {
            $table->id();
            $table->string('intitule');
            $table->integer('volume_cm')->default(0);
            $table->integer('volume_td')->default(0);
            $table->integer('volume_tp')->default(0);
            $table->integer('duree_seance')->default(2);
            $table->unsignedBigInteger('filiere_id')->nullable();
            $table->timestamps();
        });

        Schema::create('salle', function (Blueprint $table) {
            $table->id();
            $table->string('numero');
            $table->string('type')->default('SALLE');
            $table->integer('capacite')->default(30);
            $table->string('batiment')->nullable();
            $table->integer('etage')->nullable();
            $table->string('indication_acces')->nullable();
            $table->boolean('accessible_pmr')->default(false);
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('occupation', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->dateTime('debut');
            $table->dateTime('fin');
            $table->string('statut');
            $table->string('type_seance')->nullable();
            $table->boolean('en_ligne')->default(false);
            $table->unsignedBigInteger('module_id')->nullable();
            $table->unsignedBigInteger('promotion_id')->nullable();
            $table->unsignedBigInteger('edt_id')->nullable();
            $table->unsignedBigInteger('enseignant_id')->nullable();
            $table->unsignedBigInteger('serie_id')->nullable();
            $table->string('motif')->nullable();
            $table->integer('effectif')->nullable();
            $table->unsignedBigInteger('demandeur_id')->nullable();
            $table->unsignedBigInteger('valide_par_id')->nullable();
            $table->unsignedBigInteger('salle_id')->nullable();
            $table->timestamps();
        });

        Schema::create('seance_groupe', function (Blueprint $table) {
            $table->unsignedBigInteger('occupation_id');
            $table->unsignedBigInteger('groupe_id');
        });
    }

    public function test_excel_export_applies_search_and_role_filters_includes_inactive_and_excludes_secrets(): void
    {
        Carbon::setTestNow('2026-12-09 13:17:00');
        $admin = $this->createUser('ADMINISTRATEUR', 'Admin');
        $filiereId = $this->createFiliere($admin->id, 'INFO');
        $promotionId = $this->createPromotion($filiereId);
        $groupeId = DB::table('groupe')->insertGetId([
            'nom' => 'Groupe A',
            'promotion_id' => $promotionId,
        ]);
        $this->createUser('ETUDIANT', 'Diop', true, [
            'prenom' => 'Awa',
            'email' => 'awa.diop@horora.test',
            'matricule' => 'MAT-001',
            'promotion_id' => $promotionId,
            'mot_de_passe' => 'password-secret-001',
            'remember_token' => 'remember-secret-001',
        ]);
        $inactive = $this->createUser('ETUDIANT', 'Diop', false, [
            'prenom' => 'Moussa',
            'email' => 'moussa.diop@horora.test',
            'matricule' => 'MAT-002',
            'promotion_id' => $promotionId,
            'mot_de_passe' => 'password-secret-002',
            'remember_token' => 'remember-secret-002',
        ]);
        DB::table('etudiant_groupe')->insert([
            'utilisateur_id' => $inactive->id,
            'groupe_id' => $groupeId,
        ]);
        $this->createUser('ENSEIGNANT', 'Diop', true, ['email' => 'enseignant.diop@horora.test']);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/exports/users.xlsx?q=Diop&role=ETUDIANT');

        $response->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertDownload('HORORA_Liste_Utilisateurs_2026-12-09.xlsx');

        $path = tempnam(sys_get_temp_dir(), 'horora-users-');
        try {
            file_put_contents($path, $response->streamedContent());
            $sheet = IOFactory::load($path)->getActiveSheet();
            $rows = $sheet->toArray();
            $values = json_encode($rows, JSON_THROW_ON_ERROR);

            $this->assertSame('HORORA – LISTE DES UTILISATEURS', $sheet->getCell('A1')->getValue());
            $this->assertSame('Date de création', $sheet->getCell('L3')->getValue());
            $this->assertSame(
                ['ID', 'Nom', 'Prénom', 'Email', 'Rôle', 'Matricule', 'Filière', 'Promotion', 'Groupe', 'Chef de département', 'Statut du compte', 'Date de création'],
                array_slice($rows[2], 0, 12)
            );
            $this->assertSame('A4', $sheet->getFreezePane());
            $this->assertSame('A3:L5', $sheet->getAutoFilter()->getRange());
            $this->assertSame(5, $sheet->getHighestRow());
            $this->assertStringContainsString('Inactif', $values);
            $this->assertStringContainsString('Informatique', $values);
            $this->assertStringContainsString('Licence 3', $values);
            $this->assertStringContainsString('Groupe A', $values);
            $this->assertStringNotContainsString('password-secret', $values);
            $this->assertStringNotContainsString('remember-secret', $values);
        } finally {
            unlink($path);
            Carbon::setTestNow();
        }
    }

    public function test_excel_export_is_restricted_to_administrators(): void
    {
        $enseignant = $this->createUser('ENSEIGNANT', 'Professeur');

        $response = $this->actingAs($enseignant, 'sanctum')
            ->getJson('/api/v1/exports/users.xlsx');

        $this->assertSame(403, $response->status(), $response->getContent());
    }

    public function test_students_cannot_supply_another_users_or_timetable_identifiers_for_pdf_export(): void
    {
        $etudiant = $this->createUser('ETUDIANT', 'Etudiant');

        $this->actingAs($etudiant, 'sanctum')
            ->getJson('/api/v1/exports/emplois-du-temps/pdf?debut=2026-12-07T00:00:00Z&fin=2026-12-14T00:00:00Z&user_id=999&edt_id=999')
            ->assertUnprocessable();
    }

    public function test_student_calendar_excludes_sessions_from_unpublished_timetables(): void
    {
        $responsable = $this->createUser('RESPONSABLE', 'Responsable');
        $filiereId = $this->createFiliere($responsable->id, 'INFO');
        $promotionId = $this->createPromotion($filiereId);
        $etudiant = $this->createUser('ETUDIANT', 'Etudiant', true, ['promotion_id' => $promotionId]);
        $publishedEdtId = $this->createEdt($filiereId);
        $draftEdtId = $this->createEdt($filiereId, 'BROUILLON');
        $publishedSessionId = $this->createCalendarSession($publishedEdtId, $promotionId, '2026-12-07 08:00:00');
        $this->createCalendarSession($draftEdtId, $promotionId, '2026-12-07 10:00:00');

        $response = $this->actingAs($etudiant, 'sanctum')->getJson(
            '/api/v1/calendrier/etudiants/' . $etudiant->id
                . '?debut=2026-12-07&fin=2026-12-14'
        );

        $response->assertOk()->assertJsonCount(1);
        $this->assertSame($publishedSessionId, $response->json('0.id'));

        $response = $this->actingAs($etudiant, 'sanctum')->getJson(
            '/api/v1/calendrier/promotions/' . $promotionId
                . '?debut=2026-12-07&fin=2026-12-14'
        );

        $response->assertOk()->assertJsonCount(1);
        $this->assertSame($publishedSessionId, $response->json('0.id'));
    }

    public function test_pdf_export_is_limited_to_the_responsables_own_filiere(): void
    {
        $responsable = $this->createUser('RESPONSABLE', 'Responsable');
        $otherResponsable = $this->createUser('RESPONSABLE', 'Autre');
        $enseignant = $this->createUser('ENSEIGNANT', 'Enseignant');
        $filiereId = $this->createFiliere($responsable->id, 'INFO');
        $otherFiliereId = $this->createFiliere($otherResponsable->id, 'MATH');
        $promotionId = $this->createPromotion($filiereId);
        $otherPromotionId = $this->createPromotion($otherFiliereId);
        $edtId = $this->createEdt($otherFiliereId);
        $moduleId = DB::table('module')->insertGetId([
            'intitule' => 'Algorithmes',
            'filiere_id' => $otherFiliereId,
        ]);
        $salleId = DB::table('salle')->insertGetId([
            'numero' => 'A101',
            'batiment' => 'Bâtiment A',
        ]);
        DB::table('occupation')->insert([
            'type' => 'SEANCE',
            'debut' => '2026-12-07 08:00:00',
            'fin' => '2026-12-07 10:00:00',
            'statut' => 'CONFIRMEE',
            'type_seance' => 'CM',
            'module_id' => $moduleId,
            'promotion_id' => $otherPromotionId,
            'edt_id' => $edtId,
            'enseignant_id' => $enseignant->id,
            'salle_id' => $salleId,
        ]);

        $params = http_build_query([
            'debut' => '2026-12-07T00:00:00Z',
            'fin' => '2026-12-14T00:00:00Z',
            'edt_id' => $edtId,
            'promotion_id' => $otherPromotionId,
        ]);

        $response = $this->actingAs($responsable, 'sanctum')
            ->getJson('/api/v1/exports/emplois-du-temps/pdf?' . $params);
        $this->assertSame(403, $response->status(), $response->getContent());

        $response = $this->actingAs($otherResponsable, 'sanctum')
            ->getJson('/api/v1/exports/emplois-du-temps/pdf?' . $params);
        $response
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename="HORORA_EDT_MATH_2026-12-07.pdf"');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    private function createUser(string $role, string $nom, bool $actif = true, array $overrides = []): User
    {
        static $nextUser = 1;
        $id = DB::table('utilisateur')->insertGetId(array_merge([
            'nom' => $nom,
            'prenom' => 'Test',
            'email' => 'user' . $nextUser++ . '@horora.test',
            'mot_de_passe' => 'test-password',
            'role' => $role,
            'actif' => $actif,
            'matricule' => null,
            'est_chef_departement' => false,
            'promotion_id' => null,
            'remember_token' => null,
            'created_at' => '2026-12-09 13:17:00',
            'updated_at' => '2026-12-09 13:17:00',
        ], $overrides));

        return User::findOrFail($id);
    }

    private function createFiliere(int $responsableId, string $code): int
    {
        return DB::table('filiere')->insertGetId([
            'code' => $code,
            'nom' => $code === 'INFO' ? 'Informatique' : 'Mathématiques',
            'responsable_id' => $responsableId,
        ]);
    }

    private function createPromotion(int $filiereId): int
    {
        return DB::table('promotion')->insertGetId([
            'filiere_id' => $filiereId,
            'nom' => 'Licence 3',
            'annee' => '2026-2027',
        ]);
    }

    private function createEdt(int $filiereId, string $statut = 'PUBLIE'): int
    {
        return DB::table('emploi_du_temps')->insertGetId([
            'semestre' => '2026-2027-S1',
            'statut' => $statut,
            'version' => 1,
            'date_publication' => $statut === 'PUBLIE' ? '2026-12-01' : null,
            'filiere_id' => $filiereId,
        ]);
    }

    private function createCalendarSession(int $edtId, int $promotionId, string $debut): int
    {
        return DB::table('occupation')->insertGetId([
            'type' => 'SEANCE',
            'debut' => $debut,
            'fin' => Carbon::parse($debut)->addHours(2),
            'statut' => 'CONFIRMEE',
            'type_seance' => 'CM',
            'promotion_id' => $promotionId,
            'edt_id' => $edtId,
            'en_ligne' => false,
        ]);
    }
}
