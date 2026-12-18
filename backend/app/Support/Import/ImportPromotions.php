<?php

namespace App\Support\Import;

use App\Models\Promotion;
use Illuminate\Support\Facades\DB;

class ImportPromotions extends Importeur
{
    private array $vues = [];

    public static function cle(): string { return 'promotions'; }

    public static function libelle(): string { return 'Promotions'; }

    public static function description(): string { return 'Crée les promotions d’une filière existante.'; }

    public static function colonnes(): array
    {
        return [
            self::col('filiere_code', true, 'Code d’une filière existante', 'GL'),
            self::col('nom', true, 'Nom de la promotion', 'Licence 3'),
            self::col('annee', true, 'Année universitaire AAAA-AAAA', '2026-2027'),
            self::col('effectif', true, 'Nombre d’étudiants prévus', '45'),
            self::col('groupes_tp_fixes', false, 'oui ou non (défaut non)', 'oui'),
        ];
    }

    protected function analyser(array $l, int $numero): array
    {
        $nom = $this->texte($l, 'nom');
        $annee = $this->texte($l, 'annee');
        $effectif = $this->entier($l, 'effectif');
        $fixes = $this->booleen($l, 'groupes_tp_fixes', false);
        $filiere = $this->filiere($this->texte($l, 'filiere_code'));

        if (! $filiere) {
            return $this->erreur('Filière inconnue : '.($this->texte($l, 'filiere_code') ?? '(vide)').'.');
        }
        if ($nom === null || mb_strlen($nom) > 100) {
            return $this->erreur('Le nom est obligatoire (100 caractères au plus).');
        }
        if ($annee === null || ! preg_match('/^\d{4}-\d{4}$/', $annee)) {
            return $this->erreur('L’année doit avoir la forme 2026-2027.');
        }
        if (! is_int($effectif) || $effectif < 0 || $fixes === null) {
            return $this->erreur('Effectif : entier positif ; groupes_tp_fixes : oui ou non.');
        }
        if (DB::table('promotion')->where('filiere_id', $filiere->id)->where('nom', $nom)->where('annee', $annee)->exists()) {
            return ['ignore' => 'Promotion déjà existante.'];
        }
        $cle = "{$filiere->id}|".mb_strtolower($nom)."|$annee";
        if (isset($this->vues[$cle])) {
            return $this->erreur("Cette promotion apparaît déjà à la ligne {$this->vues[$cle]}.");
        }
        $this->vues[$cle] = $numero;

        return [
            'apercu' => ['filiere' => $filiere->code, 'nom' => $nom, 'annee' => $annee],
            'ecrire' => fn () => Promotion::create([
                'filiere_id' => $filiere->id, 'nom' => $nom, 'annee' => $annee, 'effectif' => $effectif, 'groupes_tp_fixes' => $fixes,
            ]),
        ];
    }
}