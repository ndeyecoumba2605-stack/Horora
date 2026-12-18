<?php

namespace App\Support\Import;

use App\Models\Groupe;
use Illuminate\Support\Facades\DB;

class ImportGroupes extends Importeur
{
    private array $vues = [];

    public static function cle(): string { return 'groupes'; }

    public static function libelle(): string { return 'Groupes de TP (affectation des étudiants)'; }

    public static function description(): string
    {
        return 'Affecte des étudiants à un groupe de TP de leur promotion. Le groupe est créé s’il n’existe pas. Une ligne par étudiant. Les groupes déjà utilisés dans une séance ne sont pas modifiés.';
    }

    public static function colonnes(): array
    {
        return [
            self::col('filiere_code', true, 'Code de la filière', 'GL'),
            self::col('promotion', true, 'Nom de la promotion', 'Licence 3'),
            self::col('annee', false, 'Année, si le nom de la promotion existe plusieurs fois', '2026-2027'),
            self::col('groupe', true, 'Nom du groupe', 'TP-A'),
            self::col('matricule', true, 'Matricule d’un étudiant de cette promotion', 'POLY-2026-001'),
        ];
    }

    protected function analyser(array $l, int $numero): array
    {
        [$promotionId, $erreur] = $this->promotion($this->texte($l, 'filiere_code'), $this->texte($l, 'promotion'), $this->texte($l, 'annee'));
        $nom = $this->texte($l, 'groupe');
        $matricule = $this->texte($l, 'matricule');

        if ($erreur) {
            return $this->erreur($erreur);
        }
        if ($nom === null || mb_strlen($nom) > 100) {
            return $this->erreur('Le nom du groupe est obligatoire (100 caractères au plus).');
        }
        $etudiant = $matricule === null ? null : DB::table('utilisateur')
            ->where('matricule', $matricule)->where('role', 'ETUDIANT')->where('promotion_id', $promotionId)->first();
        if (! $etudiant) {
            return $this->erreur('Aucun étudiant de cette promotion avec le matricule '.($matricule ?? '(vide)').'.');
        }

        $groupe = DB::table('groupe')->where('promotion_id', $promotionId)->whereNull('module_id')->where('nom', $nom)->first();
        if ($groupe) {
            $utilise = DB::table('seance_groupe as sg')->join('occupation as o', 'o.id', '=', 'sg.occupation_id')
                ->where('sg.groupe_id', $groupe->id)->where('o.statut', '!=', 'ANNULEE')->exists();
            if ($utilise) {
                return $this->erreur("Le groupe $nom est déjà utilisé dans des séances : modifiez-le depuis l'écran des groupes.");
            }
            if (DB::table('etudiant_groupe')->where('groupe_id', $groupe->id)->where('utilisateur_id', $etudiant->id)->exists()) {
                return ['ignore' => 'Étudiant déjà dans ce groupe.'];
            }
        }
        $cle = "$promotionId|".mb_strtolower($nom).'|'.$etudiant->id;
        if (isset($this->vues[$cle])) {
            return $this->erreur("Cet étudiant est déjà affecté à ce groupe à la ligne {$this->vues[$cle]}.");
        }
        $this->vues[$cle] = $numero;

        return [
            'apercu' => ['groupe' => $nom, 'matricule' => $matricule],
            'ecrire' => function () use ($promotionId, $nom, $etudiant) {
                $groupe = Groupe::firstOrCreate(['promotion_id' => $promotionId, 'module_id' => null, 'nom' => $nom], ['effectif' => 0]);
                $groupe->etudiants()->syncWithoutDetaching([$etudiant->id]);
                $groupe->update(['effectif' => $groupe->etudiants()->count()]);
            },
        ];
    }
}