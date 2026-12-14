<?php

namespace Tests\Feature\Postgres;

use App\Models\Disponibilite;
use App\Models\EmploiDuTemps;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EnseignantModuleTest extends TestCase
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

    private function module(): int
    {
        return DB::table('module')->where('intitule', 'Génie logiciel')->value('id');
    }

    private function url(): string
    {
        return '/api/v1/modules/'.$this->module().'/enseignants';
    }

    public function test_le_responsable_remplace_et_filtre_la_liste(): void
    {
        $premier = $this->utilisateur('enseignant1');
        Sanctum::actingAs($this->utilisateur('responsable'));

        $this->putJson($this->url(), ['enseignants' => [['enseignant_id' => $premier->id, 'types' => ['CM']]]])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.types', ['CM']);
        $this->getJson($this->url().'?type_seance=TD')->assertOk()->assertJsonCount(0, 'data');
        $this->putJson($this->url(), ['enseignants' => []])->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_refuse_un_role_non_autorise_et_un_non_enseignant(): void
    {
        Sanctum::actingAs($this->utilisateur('enseignant1'));
        $this->getJson($this->url())->assertForbidden();

        Sanctum::actingAs($this->utilisateur('responsable'));
        $this->putJson($this->url(), ['enseignants' => [['enseignant_id' => $this->utilisateur('etudiant1')->id]]])
            ->assertUnprocessable();
    }

    public function test_seance_et_serie_refusees_sans_habilitation_pour_ce_type(): void
    {
        $enseignant = $this->utilisateur('enseignant1');
        $edt = EmploiDuTemps::create([
            'semestre' => 'TEST-HAB',
            'statut' => 'BROUILLON',
            'version' => 1,
            'filiere_id' => DB::table('filiere')->where('code', 'INFO-TEST')->value('id'),
        ]);
        $commun = [
            'module_id' => $this->module(),
            'enseignant_id' => $enseignant->id,
            'promotion_id' => DB::table('promotion')->value('id'),
            'salle_id' => DB::table('salle')->where('numero', 'TEST-S101')->value('id'),
            'type_seance' => 'CM',
        ];
        $seance = $commun + ['debut' => '2027-01-18 09:00:00', 'fin' => '2027-01-18 11:00:00'];
        $serie = $commun + [
            'jour_semaine' => 1, 'heure_debut' => '09:00', 'heure_fin' => '11:00', 'date_debut' => '2027-01-18',
        ];

        Sanctum::actingAs($this->utilisateur('responsable'));
        // Habilité en TD seulement : le CM doit être refusé.
        $this->putJson($this->url(), ['enseignants' => [['enseignant_id' => $enseignant->id, 'types' => ['TD']]]])->assertOk();

        $base = "/api/v1/emplois-du-temps/{$edt->id}";
        foreach (["$base/seances" => $seance, "$base/series" => $serie] as $url => $corps) {
            $this->postJson($url, $corps)
                ->assertUnprocessable()
                ->assertJsonPath('code', 'ENSEIGNANT_NON_HABILITE');
        }

        $this->putJson($this->url(), ['enseignants' => [['enseignant_id' => $enseignant->id, 'types' => ['CM']]]])->assertOk();
        $this->postJson("$base/seances", $seance)->assertCreated();
    }

    public function test_on_ne_peut_pas_remplacer_par_un_enseignant_non_habilite(): void
    {
        $seance = DB::table('occupation')->where('module_id', $this->module())->where('type', 'SEANCE')->first();
        DB::table('emploi_du_temps')->where('id', $seance->edt_id)->update(['statut' => 'BROUILLON', 'date_publication' => null]);
        Disponibilite::query()->update(['enseignant_id' => $seance->enseignant_id === $this->utilisateur('enseignant1')->id
            ? $this->utilisateur('enseignant2')->id
            : $this->utilisateur('enseignant1')->id]);

        Sanctum::actingAs($this->utilisateur('responsable'));

        $this->patchJson("/api/v1/seances/{$seance->id}", [
            'portee' => 'SEANCE',
            'enseignant_id' => $this->utilisateur('enseignant1')->id,
        ])->assertUnprocessable()->assertJsonPath('code', 'ENSEIGNANT_NON_HABILITE');
    }
}
