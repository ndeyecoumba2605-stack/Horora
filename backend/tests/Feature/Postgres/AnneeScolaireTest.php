<?php

namespace Tests\Feature\Postgres;

use App\Models\EmploiDuTemps;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AnneeScolaireTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql' || getenv('DB_DATABASE') !== 'kronos_test') {
            $this->markTestSkipped('Lancer avec : php artisan test -c phpunit.pgsql.xml');
        }

        parent::setUp();
    }

    private function utilisateur(string $nom): User
    {
        return User::where('email', "$nom@kronos.test")->firstOrFail();
    }

    private function corps(string $jour): array
    {
        return [
            'module_id' => DB::table('module')->where('intitule', 'Bases de données')->value('id'),
            'enseignant_id' => $this->utilisateur('enseignant1')->id,
            'promotion_id' => DB::table('promotion')->value('id'),
            'salle_id' => DB::table('salle')->where('numero', 'TEST-S101')->value('id'),
            'type_seance' => 'CM',
            'debut' => "$jour 09:00:00",
            'fin' => "$jour 11:00:00",
        ];
    }

    private function url(string $suffixe): string
    {
        $edt = EmploiDuTemps::firstOrCreate(
            ['semestre' => 'TEST-AN', 'filiere_id' => DB::table('filiere')->where('code', 'INFO-TEST')->value('id')],
            ['statut' => 'BROUILLON', 'version' => 1]
        );

        return "/api/v1/emplois-du-temps/{$edt->id}/$suffixe";
    }

    public function test_une_seance_est_refusee_en_vacances_et_hors_annee(): void
    {
        Sanctum::actingAs($this->utilisateur('responsable'));

        $this->postJson($this->url('seances'), $this->corps('2027-04-05'))->assertUnprocessable();
        $this->postJson($this->url('seances'), $this->corps('2027-08-02'))->assertUnprocessable();
    }

    public function test_une_serie_saute_les_vacances(): void
    {
        Sanctum::actingAs($this->utilisateur('responsable'));
        $corps = $this->corps('2027-04-05');
        unset($corps['debut'], $corps['fin']);

        // Lundi 5 avril en vacances : la séance restante passe au 12.
        $this->postJson($this->url('series'), $corps + [
            'jour_semaine' => 1, 'heure_debut' => '09:00', 'heure_fin' => '11:00', 'date_debut' => '2027-04-05',
        ])->assertCreated()
            ->assertJsonPath('dates_sautees.0.date', '2027-04-05')
            ->assertJsonPath('nombre_seances', 1);
    }

    public function test_seul_l_administrateur_modifie_et_les_seances_sont_protegees(): void
    {
        $annee = DB::table('annees_scolaires')->value('id');
        Sanctum::actingAs($this->utilisateur('responsable'));
        $this->patchJson("/api/v1/annees-scolaires/$annee", ['statut' => 'CLOTUREE'])->assertForbidden();

        Sanctum::actingAs(User::where('role', 'ADMINISTRATEUR')->firstOrFail());
        $this->patchJson("/api/v1/annees-scolaires/$annee", ['date_fin_estimee' => '2027-01-01'])->assertUnprocessable();
        $this->patchJson("/api/v1/annees-scolaires/$annee", ['date_fin_estimee' => '2027-09-15'])->assertOk();
    }

    public function test_etudiants_de_la_filiere_et_delegue(): void
    {
        $filiere = DB::table('filiere')->where('code', 'INFO-TEST')->value('id');
        $promotion = DB::table('promotion')->value('id');
        $second = $this->utilisateur('etudiant2')->id;

        Sanctum::actingAs($this->utilisateur('enseignant1'));
        $this->getJson("/api/v1/filieres/$filiere/etudiants")->assertForbidden();

        Sanctum::actingAs($this->utilisateur('responsable'));
        $this->getJson("/api/v1/filieres/$filiere/etudiants")->assertOk()->assertJsonCount(4, 'data');
        $this->patchJson("/api/v1/promotions/$promotion/delegue", ['etudiant_id' => $second])->assertOk();
        $this->patchJson("/api/v1/promotions/$promotion/delegue", ['etudiant_id' => $this->utilisateur('enseignant1')->id])
            ->assertUnprocessable();
    }
}