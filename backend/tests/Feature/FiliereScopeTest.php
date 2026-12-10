<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FiliereScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('promotion');
        Schema::dropIfExists('filiere');
        Schema::dropIfExists('utilisateur');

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
            $table->timestamps();
        });

        Schema::create('filiere', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('nom');
            $table->foreignId('responsable_id')->nullable()->constrained('utilisateur');
            $table->timestamps();
        });

        Schema::create('promotion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('filiere_id')->constrained('filiere');
            $table->string('nom');
            $table->string('annee');
            $table->unsignedInteger('effectif')->default(0);
            $table->boolean('groupes_tp_fixes')->default(false);
            $table->timestamps();
        });
    }

    public function test_responsable_only_sees_his_filiere(): void
    {
        $responsable = $this->createUser('RESPONSABLE');
        $otherResponsable = $this->createUser('RESPONSABLE');
        $owned = $this->createFiliere('INF', 'Informatique', $responsable->id);
        $this->createFiliere('GL', 'Génie logiciel', $otherResponsable->id);

        $response = $this->actingAs($responsable, 'sanctum')->getJson('/api/v1/filieres');

        $response->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment(['id' => $owned]);
    }

    public function test_student_only_sees_his_filiere_and_requires_a_promotion_on_creation(): void
    {
        $admin = $this->createUser('ADMINISTRATEUR');
        $responsable = $this->createUser('RESPONSABLE');
        $filiere = $this->createFiliere('INF', 'Informatique', $responsable->id);
        $promotion = $this->createPromotion($filiere);
        $student = $this->createUser('ETUDIANT', $promotion);

        $this->actingAs($student, 'sanctum')
            ->getJson('/api/v1/filieres')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment(['id' => $filiere]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/users', [
                'nom' => 'Sans Promotion',
                'email' => 'sans-promo@horora.test',
                'mot_de_passe' => 'secret123',
                'role' => 'ETUDIANT',
            ])
            ->assertUnprocessable()
            ->assertJsonFragment(['code' => 'PROMOTION_ETUDIANT_REQUISE']);
    }

    private function createUser(string $role, ?int $promotionId = null): User
    {
        return User::create([
            'nom' => $role,
            'prenom' => null,
            'email' => strtolower(str_replace(' ', '-', uniqid($role . '-', true))) . '@horora.test',
            'mot_de_passe' => 'secret123',
            'role' => $role,
            'actif' => true,
            'promotion_id' => $promotionId,
        ]);
    }

    private function createFiliere(string $code, string $nom, int $responsableId): int
    {
        return \Illuminate\Support\Facades\DB::table('filiere')->insertGetId([
            'code' => $code,
            'nom' => $nom,
            'responsable_id' => $responsableId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createPromotion(int $filiereId): int
    {
        return \Illuminate\Support\Facades\DB::table('promotion')->insertGetId([
            'filiere_id' => $filiereId,
            'nom' => 'Licence 3',
            'annee' => '2026-2027',
            'effectif' => 30,
            'groupes_tp_fixes' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
