<?php

namespace Database\Seeders;

use App\Models\Demande;
use App\Models\Disponibilite;
use App\Models\EmploiDuTemps;
use App\Models\Equipement;
use App\Models\Filiere;
use App\Models\Groupe;
use App\Models\Module;
use App\Models\Notification;
use App\Models\Occupation;
use App\Models\PeriodeCalendrier;
use App\Models\Promotion;
use App\Models\PropositionCreneau;
use App\Models\Salle;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class KronosTestSeeder extends Seeder
{
    private const TEST_PASSWORD = 'KronosTest2026!';

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('KronosTestSeeder ne peut pas être exécuté en production.');
        }

        // Données déjà présentes : on ne les écrase pas.
        if (Filiere::where('code', 'INFO-TEST')->exists()) {
            $this->command?->info('Données de démonstration déjà présentes.');

            return;
        }

        DB::transaction(function (): void {
            $administrateur = User::where('role', 'ADMINISTRATEUR')
                ->orderBy('id')
                ->first();

            if (! $administrateur) {
                throw new RuntimeException(
                    'KronosTestSeeder exige un compte ADMINISTRATEUR existant; aucun compte n’a été créé ni modifié.'
                );
            }

            $responsable = $this->user('responsable@kronos.test', [
                'nom' => 'Diallo',
                'prenom' => 'Aminata',
                'role' => 'RESPONSABLE',
                'matricule' => null,
                'promotion_id' => null,
                'est_chef_departement' => true,
            ]);

            $scolarite = $this->user('scolarite@kronos.test', [
                'nom' => 'Scolarité',
                'prenom' => 'Test',
                'role' => 'SCOLARITE',
                'matricule' => null,
                'promotion_id' => null,
                'est_chef_departement' => false,
            ]);

            $enseignants = [
                $this->user('enseignant1@kronos.test', [
                    'nom' => 'Ndiaye',
                    'prenom' => 'Moussa',
                    'role' => 'ENSEIGNANT',
                    'matricule' => null,
                    'promotion_id' => null,
                    'est_chef_departement' => false,
                ]),
                $this->user('enseignant2@kronos.test', [
                    'nom' => 'Fall',
                    'prenom' => 'Fatou',
                    'role' => 'ENSEIGNANT',
                    'matricule' => null,
                    'promotion_id' => null,
                    'est_chef_departement' => false,
                ]),
            ];

            $filiere = Filiere::updateOrCreate(
                ['code' => 'INFO-TEST'],
                [
                    'nom' => 'Informatique',
                    'responsable_id' => $responsable->id,
                ]
            );

            $promotion = Promotion::updateOrCreate(
                [
                    'filiere_id' => $filiere->id,
                    'nom' => 'Licence 3',
                    'annee' => '2026-2027',
                ],
                [
                    'effectif' => 4,
                    'groupes_tp_fixes' => true,
                ]
            );

            $etudiants = [];
            for ($numero = 1; $numero <= 4; $numero++) {
                $etudiants[] = $this->user("etudiant{$numero}@kronos.test", [
                    'nom' => 'Etudiant',
                    'prenom' => "Test {$numero}",
                    'role' => 'ETUDIANT',
                    'matricule' => sprintf('KRONOS-TEST-%03d', $numero),
                    'promotion_id' => $promotion->id,
                    'est_chef_departement' => false,
                ]);
            }

            $groupes = [
                Groupe::updateOrCreate(
                    ['nom' => 'TP-Test-A', 'promotion_id' => $promotion->id, 'module_id' => null],
                    ['effectif' => 2]
                ),
                Groupe::updateOrCreate(
                    ['nom' => 'TP-Test-B', 'promotion_id' => $promotion->id, 'module_id' => null],
                    ['effectif' => 2]
                ),
            ];
            $groupes[0]->etudiants()->sync([$etudiants[0]->id, $etudiants[1]->id]);
            $groupes[1]->etudiants()->sync([$etudiants[2]->id, $etudiants[3]->id]);

            $modules = [
                Module::updateOrCreate(
                    ['intitule' => 'Bases de données', 'filiere_id' => $filiere->id],
                    ['volume_cm' => 4, 'volume_td' => 4, 'volume_tp' => 4, 'duree_seance' => 2]
                ),
                Module::updateOrCreate(
                    ['intitule' => 'Génie logiciel', 'filiere_id' => $filiere->id],
                    ['volume_cm' => 4, 'volume_td' => 4, 'volume_tp' => 4, 'duree_seance' => 2]
                ),
                Module::updateOrCreate(
                    ['intitule' => 'Administration systèmes et réseaux', 'filiere_id' => $filiere->id],
                    ['volume_cm' => 4, 'volume_td' => 4, 'volume_tp' => 4, 'duree_seance' => 2]
                ),
            ];

            $salleClassique = Salle::updateOrCreate(
                ['numero' => 'TEST-S101'],
                [
                    'type' => 'SALLE',
                    'capacite' => 40,
                    'batiment' => 'Bâtiment test',
                    'etage' => 1,
                    'indication_acces' => 'Accès par le hall principal',
                    'accessible_pmr' => true,
                    'actif' => true,
                ]
            );
            $amphitheatre = Salle::updateOrCreate(
                ['numero' => 'TEST-A101'],
                [
                    'type' => 'AMPHI',
                    'capacite' => 120,
                    'batiment' => 'Bâtiment test',
                    'etage' => 0,
                    'indication_acces' => 'Entrée côté cour',
                    'accessible_pmr' => true,
                    'actif' => true,
                ]
            );
            $laboratoire = Salle::updateOrCreate(
                ['numero' => 'TEST-L101'],
                [
                    'type' => 'LABO',
                    'capacite' => 20,
                    'batiment' => 'Bâtiment test',
                    'etage' => 1,
                    'indication_acces' => 'Accès réservé aux travaux pratiques',
                    'accessible_pmr' => true,
                    'actif' => true,
                ]
            );

            $equipements = collect(['Vidéoprojecteur', 'Tableau', 'Ordinateurs'])
                ->mapWithKeys(fn (string $nom) => [$nom => Equipement::firstOrCreate(['nom' => $nom])]);
            $salleClassique->equipements()->sync([
                $equipements['Vidéoprojecteur']->id,
                $equipements['Tableau']->id,
            ]);
            $amphitheatre->equipements()->sync([
                $equipements['Vidéoprojecteur']->id,
                $equipements['Tableau']->id,
            ]);
            $laboratoire->equipements()->sync($equipements->pluck('id')->all());
            DB::table('acces_labo')->insertOrIgnore([
                'filiere_id' => $filiere->id,
                'salle_id' => $laboratoire->id,
            ]);

            $this->availability($enseignants[0], 1);
            $this->availability($enseignants[0], 4);
            $this->availability($enseignants[1], 2);
            $this->availability($enseignants[1], 5);

            $emploi = EmploiDuTemps::updateOrCreate(
                ['filiere_id' => $filiere->id, 'semestre' => '2026-2027-S1-TEST'],
                [
                    'statut' => 'PUBLIE',
                    'version' => 1,
                    'date_publication' => '2026-12-06',
                ]
            );

            $seances = [
                $this->seance(
                    $emploi,
                    $promotion,
                    $modules[0],
                    $enseignants[0],
                    $amphitheatre,
                    'CM',
                    '2027-01-11 09:00:00',
                    '2027-01-11 11:00:00'
                ),
                $this->seance(
                    $emploi,
                    $promotion,
                    $modules[1],
                    $enseignants[1],
                    $salleClassique,
                    'TD',
                    '2027-01-12 09:00:00',
                    '2027-01-12 11:00:00'
                ),
                $this->seance(
                    $emploi,
                    $promotion,
                    $modules[2],
                    $enseignants[0],
                    $laboratoire,
                    'TP',
                    '2027-01-14 09:00:00',
                    '2027-01-14 11:00:00',
                    $groupes[0]
                ),
                $this->seance(
                    $emploi,
                    $promotion,
                    $modules[2],
                    $enseignants[1],
                    $laboratoire,
                    'TP',
                    '2027-01-15 09:00:00',
                    '2027-01-15 11:00:00',
                    $groupes[1]
                ),
            ];

            // Habilitations de démonstration, d'après les séances ci-dessus.
            foreach ($seances as $seance) {
                DB::table('enseignant_module')->insertOrIgnore([
                    'enseignant_id' => $seance->enseignant_id,
                    'module_id' => $seance->module_id,
                    'type_seance' => $seance->type_seance,
                ]);
            }

            Demande::updateOrCreate(
                [
                    'occupation_id' => $seances[0]->id,
                    'type' => 'CHANGEMENT',
                    'motif' => 'Demande de déplacement pour test API',
                ],
                [
                    'statut' => 'EN_ATTENTE',
                    'date_demande' => now(),
                    'nouveau_debut' => '2027-01-11 13:00:00',
                    'nouvelle_fin' => '2027-01-11 15:00:00',
                    'justificatif' => null,
                    'enseignant_id' => $enseignants[0]->id,
                    'traite_par_id' => null,
                ]
            );

            PropositionCreneau::updateOrCreate(
                [
                    'occupation_id' => $seances[1]->id,
                    'enseignant_id' => $enseignants[1]->id,
                ],
                [
                    'debut' => '2027-01-12 13:00:00',
                    'fin' => '2027-01-12 15:00:00',
                    'statut' => 'PROPOSE',
                    'delai_reponse' => '2027-01-10 23:59:00',
                ]
            );

            foreach ([$responsable, ...$enseignants, ...$etudiants] as $utilisateur) {
                Notification::firstOrCreate(
                    [
                        'utilisateur_id' => $utilisateur->id,
                        'type' => 'RAPPEL',
                        'message' => 'Données de test Kronos prêtes pour les essais API.',
                    ],
                    [
                        'canal' => 'APPLICATION',
                        'lue' => false,
                    ]
                );
            }

            DB::table('annees_scolaires')->insertOrIgnore([
                'promotion_id' => $promotion->id,
                'libelle' => '2026-2027',
                'date_debut' => '2026-10-01',
                'date_fin_estimee' => '2027-07-31',
                'statut' => 'OUVERTE',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            PeriodeCalendrier::firstOrCreate(
                ['type' => 'VACANCES', 'debut' => '2027-04-05', 'fin' => '2027-04-09', 'libelle' => 'Vacances de test'],
                ['administrateur_id' => $administrateur->id]
            );
            DB::table('promotion')->where('id', $promotion->id)->update(['delegue_id' => $etudiants[0]->id]);

            PeriodeCalendrier::firstOrCreate(
                [
                    'type' => 'EXAMEN',
                    'debut' => '2027-03-15',
                    'fin' => '2027-03-19',
                    'libelle' => 'Examens de fin de semestre (test)',
                ],
                ['administrateur_id' => $administrateur->id]
            );
        });
    }

    private function user(string $email, array $attributes): User
    {
        return User::updateOrCreate(
            ['email' => $email],
            [
                ...$attributes,
                'actif' => true,
                'mot_de_passe' => Hash::make(self::TEST_PASSWORD),
            ]
        );
    }

    private function availability(User $enseignant, int $jourSemaine): void
    {
        Disponibilite::firstOrCreate([
            'enseignant_id' => $enseignant->id,
            'nature' => 'DISPONIBLE',
            'modalite' => 'LES_DEUX',
            'jour_semaine' => $jourSemaine,
            'heure_debut' => '08:00:00',
            'heure_fin' => '18:00:00',
            'date_debut' => null,
            'date_fin' => null,
            'motif' => null,
        ]);
    }

    private function seance(
        EmploiDuTemps $emploi,
        Promotion $promotion,
        Module $module,
        User $enseignant,
        Salle $salle,
        string $typeSeance,
        string $debut,
        string $fin,
        ?Groupe $groupe = null
    ): Occupation {
        $seance = Occupation::updateOrCreate(
            [
                'type' => 'SEANCE',
                'edt_id' => $emploi->id,
                'module_id' => $module->id,
                'promotion_id' => $promotion->id,
                'type_seance' => $typeSeance,
                'debut' => Carbon::parse($debut, 'UTC'),
            ],
            [
                'fin' => Carbon::parse($fin, 'UTC'),
                'statut' => 'CONFIRMEE',
                'en_ligne' => false,
                'enseignant_id' => $enseignant->id,
                'serie_id' => null,
                'motif' => null,
                'effectif' => null,
                'demandeur_id' => null,
                'valide_par_id' => null,
                'salle_id' => $salle->id,
            ]
        );

        $seance->groupes()->sync($groupe ? [$groupe->id] : []);

        return $seance;
    }
}