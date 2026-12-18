<?php

namespace Tests\Feature\Postgres;

use App\Models\Filiere;
use App\Models\Promotion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MessagerieTest extends TestCase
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

    private function connecter(string $nom): User
    {
        $u = User::where('email', "$nom@kronos.test")->firstOrFail();
        Sanctum::actingAs($u);

        return $u;
    }

    private function promotionId(): int
    {
        return (int) DB::table('promotion')->where('nom', 'Licence 3')->value('id');
    }

    public function test_responsable_et_enseignant_echangent_avec_non_lus_et_actualisation(): void
    {
        $enseignant = User::where('email', 'enseignant1@kronos.test')->first();

        $this->connecter('responsable');
        $id = $this->postJson('/api/v1/conversations', ['type' => 'RESP_PROF', 'utilisateur_id' => $enseignant->id])
            ->assertCreated()->json('id');
        $this->postJson('/api/v1/conversations', ['type' => 'RESP_PROF', 'utilisateur_id' => $enseignant->id])
            ->assertOk()->assertJsonPath('id', $id);
        $premier = $this->postJson("/api/v1/conversations/$id/messages", ['contenu' => '  Bonjour  '])
            ->assertCreated()->assertJsonPath('contenu', 'Bonjour')->assertJsonPath('mien', true)->json('id');

        $this->connecter('enseignant1');
        $this->getJson('/api/v1/conversations/non-lus')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/v1/conversations')->assertOk()
            ->assertJsonPath('data.0.non_lus', 1)->assertJsonPath('data.0.titre', 'Aminata Diallo');
        $this->postJson("/api/v1/conversations/$id/lu")->assertOk();
        $this->getJson('/api/v1/conversations/non-lus')->assertJsonPath('total', 0);
        $this->postJson("/api/v1/conversations/$id/messages", ['contenu' => 'Bien reçu'])->assertCreated();

        $this->connecter('responsable');
        $this->getJson("/api/v1/conversations/$id/messages?apres_id=$premier")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.contenu', 'Bien reçu');
        $this->getJson("/api/v1/conversations/$id/messages")->assertJsonCount(2, 'data');
    }

    public function test_un_tiers_ou_un_enseignant_hors_filiere_est_refuse(): void
    {
        $this->connecter('responsable');
        $id = $this->postJson('/api/v1/conversations', [
            'type' => 'RESP_PROF', 'utilisateur_id' => User::where('email', 'enseignant1@kronos.test')->value('id'),
        ])->assertCreated()->json('id');
        $etranger = User::create([
            'nom' => 'Etranger', 'prenom' => 'Paul', 'email' => 'paul@kronos.test', 'role' => 'ENSEIGNANT',
            'actif' => true, 'mot_de_passe' => 'x',
        ]);
        $this->postJson('/api/v1/conversations', ['type' => 'RESP_PROF', 'utilisateur_id' => $etranger->id])->assertForbidden();

        $this->connecter('enseignant2');
        $this->getJson("/api/v1/conversations/$id/messages")->assertForbidden();
        $this->postJson("/api/v1/conversations/$id/messages", ['contenu' => 'Salut'])->assertForbidden();
    }

    public function test_groupe_de_promotion_les_etudiants_lisent_sans_ecrire(): void
    {
        $this->connecter('responsable');
        $id = $this->postJson('/api/v1/conversations', ['type' => 'GROUPE_PROMO', 'promotion_id' => $this->promotionId()])
            ->assertCreated()->json('id');
        $this->postJson("/api/v1/conversations/$id/messages", ['contenu' => 'Rentrée lundi'])->assertCreated();

        $this->connecter('etudiant2');
        $this->getJson('/api/v1/conversations')->assertOk()
            ->assertJsonPath('data.0.peut_ecrire', false)->assertJsonPath('data.0.non_lus', 1);
        $this->getJson("/api/v1/conversations/$id/messages")->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/conversations/$id/messages", ['contenu' => 'Merci'])->assertForbidden();

        $autre = Filiere::create(['code' => 'AUTRE', 'nom' => 'Autre']);
        $promo = Promotion::create(['filiere_id' => $autre->id, 'nom' => 'L1', 'annee' => '2026-2027', 'effectif' => 1, 'groupes_tp_fixes' => false]);
        User::create([
            'nom' => 'Voisin', 'prenom' => 'Awa', 'email' => 'awa@kronos.test', 'role' => 'ETUDIANT', 'matricule' => 'AUTRE-1',
            'promotion_id' => $promo->id, 'actif' => true, 'mot_de_passe' => 'x',
        ]);
        $this->connecter('awa');
        $this->getJson("/api/v1/conversations/$id/messages")->assertForbidden();
        $this->getJson('/api/v1/conversations')->assertJsonCount(0, 'data');
    }

    public function test_delegue_et_enseignant_et_changement_de_delegue(): void
    {
        $enseignant = User::where('email', 'enseignant1@kronos.test')->value('id');
        $corps = ['type' => 'DELEGUE_PROF', 'promotion_id' => $this->promotionId(), 'enseignant_id' => $enseignant];

        $this->connecter('etudiant2'); // pas délégué
        $this->postJson('/api/v1/conversations', $corps)->assertForbidden();

        $this->connecter('etudiant1'); // délégué dans les données de démonstration
        $id = $this->postJson('/api/v1/conversations', $corps)->assertCreated()->json('id');
        $this->postJson("/api/v1/conversations/$id/messages", ['contenu' => 'Le cours est-il maintenu ?'])->assertCreated();

        $this->connecter('enseignant1');
        $this->getJson('/api/v1/conversations')->assertJsonPath('data.0.non_lus', 1);
        $this->postJson("/api/v1/conversations/$id/messages", ['contenu' => 'Oui'])->assertCreated();

        DB::table('promotion')->where('id', $this->promotionId())
            ->update(['delegue_id' => User::where('email', 'etudiant2@kronos.test')->value('id')]);
        $this->connecter('etudiant1');
        $this->getJson("/api/v1/conversations/$id/messages")->assertForbidden();
        $this->connecter('etudiant2');
        $this->getJson("/api/v1/conversations/$id/messages")->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_messages_invalides_et_contacts(): void
    {
        $this->connecter('responsable');
        $id = $this->postJson('/api/v1/conversations', ['type' => 'GROUPE_PROMO', 'promotion_id' => $this->promotionId()])
            ->assertCreated()->json('id');
        $this->postJson("/api/v1/conversations/$id/messages", ['contenu' => '   '])->assertUnprocessable();
        $this->postJson("/api/v1/conversations/$id/messages", ['contenu' => str_repeat('a', 2001)])->assertUnprocessable();

        $types = collect($this->getJson('/api/v1/messagerie/contacts')->assertOk()->json('data'))->pluck('type')->unique()->sort()->values();
        $this->assertSame(['GROUPE_PROMO', 'RESP_PROF'], $types->all());

        $this->connecter('etudiant2');
        $this->getJson('/api/v1/messagerie/contacts')->assertJsonCount(0, 'data');
        $this->connecter('etudiant1');
        $this->assertNotEmpty($this->getJson('/api/v1/messagerie/contacts')->json('data'));
    }
}