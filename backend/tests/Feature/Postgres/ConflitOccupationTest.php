<?php

namespace Tests\Feature\Postgres;

use App\Models\Disponibilite;
use App\Models\EmploiDuTemps;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConflitOccupationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        // Avant parent::setUp(), pour ne jamais effacer une autre base.
        if (getenv('DB_CONNECTION') !== 'pgsql' || getenv('DB_DATABASE') !== 'horora_test') {
            $this->markTestSkipped('Lancer avec : php artisan test -c phpunit.pgsql.xml');
        }

        parent::setUp();
    }

    private function salle(string $numero): int
    {
        return DB::table('salle')->where('numero', $numero)->value('id');
    }

    private function reserver(string $debut, string $fin, string $statut = 'CONFIRMEE'): void
    {
        // Transaction imbriquée : un refus n'interrompt pas le reste du test.
        DB::transaction(fn () => DB::table('occupation')->insert([
            'type' => 'RESERVATION',
            'debut' => "2027-02-01 $debut",
            'fin' => "2027-02-01 $fin",
            'statut' => $statut,
            'motif' => 'Test',
            'demandeur_id' => User::where('role', 'ADMINISTRATEUR')->value('id'),
            'salle_id' => $this->salle('TEST-S101'),
        ]));
    }

    private function assertRefuse(callable $action, string $contrainte): void
    {
        try {
            $action();
            $this->fail('La double occupation a été acceptée.');
        } catch (QueryException $e) {
            $this->assertSame('23P01', $e->errorInfo[0]);
            $this->assertStringContainsString($contrainte, $e->getMessage());
        }
    }

    public function test_refuse_un_chevauchement_partiel(): void
    {
        $this->reserver('08:00', '10:00');

        $this->assertRefuse(fn () => $this->reserver('09:00', '11:00'), 'occupation_salle_sans_chevauchement');
    }

    public function test_refuse_un_creneau_inclus_ou_englobant(): void
    {
        $this->reserver('09:00', '12:00');

        $this->assertRefuse(fn () => $this->reserver('10:00', '11:00'), 'occupation_salle_sans_chevauchement');
        $this->assertRefuse(fn () => $this->reserver('08:00', '13:00'), 'occupation_salle_sans_chevauchement');
    }

    public function test_accepte_deux_creneaux_qui_se_suivent(): void
    {
        $this->reserver('08:00', '10:00');
        $this->reserver('10:00', '12:00');

        $this->assertSame(2, DB::table('occupation')->where('type', 'RESERVATION')->count());
    }

    public function test_une_annulation_libere_la_salle(): void
    {
        $this->reserver('08:00', '10:00', 'ANNULEE');
        $this->reserver('08:00', '10:00');

        $this->assertSame(2, DB::table('occupation')->where('type', 'RESERVATION')->count());
    }

    public function test_refuse_un_enseignant_dans_deux_salles(): void
    {
        $seance = (array) DB::table('occupation')->where('salle_id', $this->salle('TEST-A101'))->first();
        unset($seance['id']);
        $seance['salle_id'] = $this->salle('TEST-S101');

        $this->assertRefuse(
            fn () => DB::transaction(fn () => DB::table('occupation')->insert($seance)),
            'occupation_enseignant_sans_chevauchement'
        );
    }

    public function test_l_api_repond_409_si_la_salle_est_deja_prise(): void
    {
        $responsable = User::where('email', 'responsable@horora.test')->firstOrFail();
        $premier = User::where('email', 'enseignant1@horora.test')->firstOrFail();
        $second = User::where('email', 'enseignant2@horora.test')->firstOrFail();
        $modele = Disponibilite::where('enseignant_id', $premier->id)->where('jour_semaine', 1)->firstOrFail();
        $copie = $modele->replicate();
        $copie->enseignant_id = $second->id;
        $copie->save();
        DB::table('enseignant_module')->insert([
            'enseignant_id' => $second->id,
            'module_id' => DB::table('module')->where('intitule', 'Bases de données')->value('id'),
            'type_seance' => 'CM',
        ]);
        DB::table('enseignant_module')->insert([
            'enseignant_id' => $premier->id,
            'module_id' => DB::table('module')->where('intitule', 'Génie logiciel')->value('id'),
            'type_seance' => 'CM',
        ]);

        $edt = EmploiDuTemps::create([
            'semestre' => 'TEST-API',
            'statut' => 'BROUILLON',
            'version' => 1,
            'filiere_id' => DB::table('filiere')->where('code', 'INFO-TEST')->value('id'),
        ]);
        $demande = fn (User $enseignant, string $module) => [
            'module_id' => DB::table('module')->where('intitule', $module)->value('id'),
            'enseignant_id' => $enseignant->id,
            'promotion_id' => DB::table('promotion')->value('id'),
            'salle_id' => $this->salle('TEST-S101'),
            'type_seance' => 'CM',
            'debut' => '2027-01-18 09:00:00', // un lundi
            'fin' => '2027-01-18 11:00:00',
        ];

        Sanctum::actingAs($responsable);
        $url = "/api/v1/emplois-du-temps/{$edt->id}/seances";

        $this->postJson($url, $demande($premier, 'Génie logiciel'))->assertCreated();
        $this->postJson($url, $demande($second, 'Bases de données'))
            ->assertStatus(409)
            ->assertJsonPath('conflits.0.type', 'SALLE');
    }
}
