<?php

namespace Tests\Feature\Postgres;

use App\Models\Disponibilite;
use App\Models\EmploiDuTemps;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PropositionAutomatiqueTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql' || getenv('DB_DATABASE') !== 'horora_test') {
            $this->markTestSkipped('Lancer avec : php artisan test -c phpunit.pgsql.xml');
        }

        parent::setUp();
    }

    private function utilisateur(string $nom): User
    {
        return User::where('email', "$nom@horora.test")->firstOrFail();
    }

    private function edt(): EmploiDuTemps
    {
        return EmploiDuTemps::create([
            'semestre' => 'TEST-PROP',
            'statut' => 'BROUILLON',
            'version' => 1,
            'filiere_id' => DB::table('filiere')->where('code', 'INFO-TEST')->value('id'),
        ]);
    }

    /** Le 20/01/2027 est un mercredi : l'enseignant 1 n'y a rien déclaré. */
    private function programmer(EmploiDuTemps $edt)
    {
        Sanctum::actingAs($this->utilisateur('responsable'));

        return $this->postJson("/api/v1/emplois-du-temps/{$edt->id}/seances", [
            'module_id' => DB::table('module')->where('intitule', 'Bases de données')->value('id'),
            'enseignant_id' => $this->utilisateur('enseignant1')->id,
            'promotion_id' => DB::table('promotion')->value('id'),
            'salle_id' => DB::table('salle')->where('numero', 'TEST-S101')->value('id'),
            'type_seance' => 'CM',
            'debut' => '2027-01-20 09:00:00',
            'fin' => '2027-01-20 11:00:00',
        ]);
    }

    private function statut(int $seanceId): string
    {
        return DB::table('occupation')->where('id', $seanceId)->value('statut');
    }

    public function test_sans_declaration_la_seance_attend_puis_est_confirmee(): void
    {
        $edt = $this->edt();
        $reponse = $this->programmer($edt)->assertCreated();
        $seance = $reponse->json('id');
        $this->assertSame('EN_ATTENTE', $this->statut($seance));

        $this->postJson("/api/v1/emplois-du-temps/{$edt->id}/publier")
            ->assertUnprocessable()->assertJsonPath('code', 'SEANCES_EN_ATTENTE');

        Sanctum::actingAs($this->utilisateur('enseignant1'));
        $this->getJson('/api/v1/propositions')->assertOk()
            ->assertJsonFragment(['a_confirmer' => true])
            ->assertJsonFragment(['module' => 'Bases de données']);
        $this->postJson('/api/v1/propositions/'.$reponse->json('proposition.id').'/accepter')->assertOk();
        $this->assertSame('CONFIRMEE', $this->statut($seance));
    }

    public function test_un_refus_simple_libere_la_salle(): void
    {
        $edt = $this->edt();
        $reponse = $this->programmer($edt)->assertCreated();

        Sanctum::actingAs($this->utilisateur('enseignant1'));
        $this->postJson('/api/v1/propositions/'.$reponse->json('proposition.id').'/refuser')->assertOk();

        $this->assertSame('ANNULEE', $this->statut($reponse->json('id')));
        $this->programmer($edt)->assertCreated();
    }

    public function test_contre_proposition_validee_par_le_responsable(): void
    {
        $reponse = $this->programmer($this->edt())->assertCreated();
        $proposition = '/api/v1/propositions/'.$reponse->json('proposition.id');

        Sanctum::actingAs($this->utilisateur('enseignant1'));
        $this->postJson("$proposition/refuser", [
            'contre_debut' => '2027-01-27 14:00:00',
            'contre_fin' => '2027-01-27 16:00:00',
        ])->assertOk();

        Sanctum::actingAs($this->utilisateur('responsable'));
        $this->postJson("$proposition/valider")->assertOk();
        $this->assertSame('CONFIRMEE', $this->statut($reponse->json('id')));
    }

    public function test_une_indisponibilite_bloque(): void
    {
        Disponibilite::create([
            'enseignant_id' => $this->utilisateur('enseignant1')->id,
            'nature' => 'INDISPONIBLE',
            'date_debut' => '2027-01-20',
            'date_fin' => '2027-01-20',
            'motif' => 'Mission',
        ]);

        $this->programmer($this->edt())->assertStatus(409);
    }

    public function test_sans_reponse_la_seance_est_annulee_a_l_expiration(): void
    {
        $reponse = $this->programmer($this->edt())->assertCreated();
        $this->travel(4)->days();

        $this->artisan('propositions:expirer')->assertSuccessful();
        // La date réelle peut être loin de 2027 : le délai est alors de 72 h.
        $this->assertSame('ANNULEE', $this->statut($reponse->json('id')));
    }
}