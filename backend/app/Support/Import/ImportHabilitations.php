<?php

namespace App\Support\Import;

use Illuminate\Support\Facades\DB;

class ImportHabilitations extends Importeur
{
    public static function cle(): string { return 'habilitations'; }

    public static function libelle(): string { return 'Enseignants et modules'; }

    public static function description(): string
    {
        return 'Rattache des enseignants à des modules (seuls les enseignants rattachés peuvent y être programmés). Une ligne par enseignant et par module.';
    }

    public static function colonnes(): array
    {
        return [
            self::col('enseignant_email', true, 'E-mail d’un compte ENSEIGNANT existant', 'moussa.ndiaye@uam.edu.sn'),
            self::col('filiere_code', true, 'Code de la filière du module', 'GL'),
            self::col('module', true, 'Intitulé exact du module', 'Bases de données'),
            self::col('types', false, 'CM, TD, TP séparés par une barre verticale | (tous par défaut)', 'CM|TD'),
        ];
    }

    protected function analyser(array $l, int $numero): array
    {
        $enseignant = $this->utilisateurParEmail($this->texte($l, 'enseignant_email'), 'ENSEIGNANT');
        $filiere = $this->filiere($this->texte($l, 'filiere_code'));
        $intitule = $this->texte($l, 'module');
        $types = array_map('strtoupper', $this->liste($l, 'types')) ?: ['CM', 'TD', 'TP'];

        if (! $enseignant) {
            return $this->erreur('Aucun compte ENSEIGNANT avec cet e-mail : '.($this->texte($l, 'enseignant_email') ?? '(vide)').'.');
        }
        if (! $filiere) {
            return $this->erreur('Filière inconnue : '.($this->texte($l, 'filiere_code') ?? '(vide)').'.');
        }
        $module = $intitule === null ? null : DB::table('module')->where('filiere_id', $filiere->id)
            ->whereRaw('LOWER(intitule) = ?', [mb_strtolower($intitule)])->first();
        if (! $module) {
            return $this->erreur('Module introuvable dans cette filière : '.($intitule ?? '(vide)').'.');
        }
        if (array_diff($types, ['CM', 'TD', 'TP']) !== []) {
            return $this->erreur('Types possibles : CM, TD, TP.');
        }
        $types = array_values(array_unique($types));
        $existants = DB::table('enseignant_module')->where('enseignant_id', $enseignant->id)->where('module_id', $module->id)
            ->whereIn('type_seance', $types)->count();
        if ($existants === count($types)) {
            return ['ignore' => 'Rattachement déjà existant.'];
        }

        return [
            'apercu' => ['enseignant' => $enseignant->email, 'module' => $module->intitule, 'types' => implode('/', $types)],
            'ecrire' => function () use ($enseignant, $module, $types) {
                foreach ($types as $type) {
                    DB::table('enseignant_module')->insertOrIgnore([
                        'enseignant_id' => $enseignant->id, 'module_id' => $module->id, 'type_seance' => $type,
                    ]);
                }
            },
        ];
    }
}