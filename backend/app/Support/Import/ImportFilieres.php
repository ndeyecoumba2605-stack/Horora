<?php

namespace App\Support\Import;

use App\Models\Filiere;

class ImportFilieres extends Importeur
{
    private array $codes = [];

    public static function cle(): string { return 'filieres'; }

    public static function libelle(): string { return 'Filières'; }

    public static function description(): string
    {
        return 'Crée les filières. Le responsable doit déjà avoir un compte avec le rôle RESPONSABLE.';
    }

    public static function colonnes(): array
    {
        return [
            self::col('code', true, 'Code court, unique', 'GL'),
            self::col('nom', true, 'Nom de la filière', 'Génie logiciel'),
            self::col('responsable_email', true, 'E-mail d’un compte RESPONSABLE existant', 'a.diallo@uam.edu.sn'),
        ];
    }

    protected function analyser(array $l, int $numero): array
    {
        $code = $this->texte($l, 'code');
        $nom = $this->texte($l, 'nom');
        $email = $this->texte($l, 'responsable_email');

        if ($code === null || mb_strlen($code) > 20 || $nom === null || mb_strlen($nom) > 150) {
            return $this->erreur('Code (20 caractères au plus) et nom (150 au plus) obligatoires.');
        }
        if ($this->filiere($code)) {
            return ['ignore' => 'Filière déjà existante.'];
        }
        $cle = mb_strtolower($code);
        if (isset($this->codes[$cle])) {
            return $this->erreur("Le code $code apparaît déjà à la ligne {$this->codes[$cle]}.");
        }
        $responsable = $this->utilisateurParEmail($email, 'RESPONSABLE');
        if (! $responsable) {
            return $this->erreur('Aucun compte RESPONSABLE avec cet e-mail : '.($email ?? '(vide)').'.');
        }
        $this->codes[$cle] = $numero;

        return [
            'apercu' => ['code' => $code, 'nom' => $nom, 'responsable' => $email],
            'ecrire' => fn () => Filiere::create(['code' => $code, 'nom' => $nom, 'responsable_id' => $responsable->id]),
        ];
    }
}