<?php

namespace Tests\Feature\Postgres;

use App\Models\EmploiDuTemps;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LienVisioTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql' || getenv('DB_DATABASE') !== 'kronos_test') {
            $this->markTestSkipped('Lancer avec : php artisan test -c phpunit.pgsql.xml');
        }

        parent::setUp();

        // Génie logiciel : 4 h de CM encore libres, enseignant1 y est habilité pour ces tests.
        DB::table('enseignant_module')->insert([
            'enseignant_id' => $this->utilisateur('enseignant1')->id,
            'module_id' => DB::table('module')->where('intitule', 'Génie logiciel')->value('id'),
            'type_seance' => 'CM',
        ]);
    }

    private function utilisateur(string $nom): User
    {
        return User::where('email', "$nom@kronos.test")->firstOrFail();
    }

    private function url(string $suffixe): string
    {
        $edt = EmploiDuTemps::firstOrCreate(
            ['semestre' => 'TEST-VISIO', 'filiere_id' => DB::table('filiere')->where('code', 'INFO-TEST')->value('id')],
            ['statut' => 'BROUILLON', 'version' => 1]
        );

        return "/api/v1/emplois-du-temps/{$edt->id}/$suffixe";
    }

    /** Lundi 18/01/2027 : enseignant1 est disponible ce jour. */
    private function corps(array $en_plus = []): array
    {
        return $en_plus + [
            'module_id' => DB::table('module')->where('intitule', 'Génie logiciel')->value('id'),
            'enseignant_id' => $this->utilisateur('enseignant1')->id,
            'promotion_id' => DB::table('promotion')->value('id'),
            'type_seance' => 'CM',
            'en_ligne' => true,
            'debut' => '2027-01-18 09:00:00',
            'fin' => '2027-01-18 11:00:00',
        ];
    }

    public function test_une_seance_en_ligne_recoit_un_lien_unique_visible_des_participants(): void
    {
        Sanctum::actingAs($this->utilisateur('responsable'));
        $premiere = $this->postJson($this->url('seances'), $this->corps())->assertCreated();
        $secondeCorps = $this->corps(['debut' => '2027-01-25 09:00:00', 'fin' => '2027-01-25 11:00:00']);
        $seconde = $this->postJson($this->url('seances'), $secondeCorps)->assertCreated();

        $lien = $premiere->json('lien_visio');
        $this->assertStringStartsWith('https://meet.jit.si/Kronos', $lien);
        $this->assertNotSame($lien, $seconde->json('lien_visio'));
    }

    public function test_une_seance_en_presentiel_n_a_pas_de_lien(): void
    {
        Sanctum::actingAs($this->utilisateur('responsable'));
        $corps = $this->corps(['en_ligne' => false, 'salle_id' => DB::table('salle')->where('numero', 'TEST-S101')->value('id')]);

        $this->postJson($this->url('seances'), $corps)->assertCreated()->assertJsonPath('lien_visio', null);
    }

    public function test_passer_en_ligne_cree_le_lien_et_libere_la_salle(): void
    {
        $seance = DB::table('occupation')->where('type', 'SEANCE')->where('type_seance', 'CM')->first();
        $this->assertNull($seance->lien_visio);

        Sanctum::actingAs($this->utilisateur('responsable'));
        $this->postJson("/api/v1/seances/{$seance->id}/en-ligne")->assertOk();

        $apres = DB::table('occupation')->where('id', $seance->id)->first();
        $this->assertNull($apres->salle_id);
        $this->assertStringContainsString('/Kronos', $apres->lien_visio);
    }

    public function test_les_series_en_ligne_ont_un_lien_par_seance(): void
    {
        Sanctum::actingAs($this->utilisateur('responsable'));
        $corps = $this->corps(['jour_semaine' => 1, 'heure_debut' => '09:00', 'heure_fin' => '11:00', 'date_debut' => '2027-01-18']);
        unset($corps['debut'], $corps['fin']);
        $this->postJson($this->url('series'), $corps)->assertCreated();

        $liens = DB::table('occupation')->where('en_ligne', true)->whereNotNull('serie_id')->pluck('lien_visio');
        $this->assertGreaterThan(1, $liens->count());
        $this->assertCount($liens->count(), $liens->unique());
    }
}