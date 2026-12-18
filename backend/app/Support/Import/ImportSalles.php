<?php

namespace App\Support\Import;

use App\Models\Equipement;
use App\Models\Salle;
use Illuminate\Support\Facades\DB;

class ImportSalles extends Importeur
{
    private array $numeros = [];

    public static function cle(): string { return 'salles'; }

    public static function libelle(): string { return 'Salles et amphithéâtres'; }

    public static function description(): string
    {
        return 'Crée les salles. Les équipements inconnus sont créés automatiquement. Pour un laboratoire, filieres_acces donne les filières autorisées à l’utiliser (sinon aucune séance de TP n’y est possible). Importez les filières avant. Une salle dont le numéro existe déjà est ignorée.';
    }

    public static function colonnes(): array
    {
        return [
            self::col('numero', true, 'Numéro ou nom de la salle, unique', 'A101'),
            self::col('type', true, 'SALLE, AMPHI ou LABO', 'AMPHI'),
            self::col('capacite', true, 'Nombre de places', '120'),
            self::col('batiment', false, 'Bâtiment', 'Bâtiment A'),
            self::col('etage', false, 'Étage (entier)', '0'),
            self::col('accessible_pmr', false, 'oui ou non', 'oui'),
            self::col('indication_acces', false, 'Comment y accéder', 'Entrée côté cour'),
            self::col('filieres_acces', false, 'Laboratoires seulement : codes des filières autorisées, séparés par |', 'INF|GP'),
            self::col('equipements', false, 'Liste séparée par une barre verticale |', 'Vidéoprojecteur|Tableau'),
        ];
    }

    protected function analyser(array $l, int $numero): array
    {
        $num = $this->texte($l, 'numero');
        $type = $this->texte($l, 'type');
        $type = $type === null ? null : strtoupper($type);
        $capacite = $this->entier($l, 'capacite');
        $etage = $this->entier($l, 'etage');
        $pmr = $this->booleen($l, 'accessible_pmr', false);

        if ($num === null || mb_strlen($num) > 30) {
            return $this->erreur('Le numéro de salle est obligatoire (30 caractères au plus).');
        }
        if (! in_array($type, ['SALLE', 'AMPHI', 'LABO'], true)) {
            return $this->erreur('Type invalide. Valeurs possibles : SALLE, AMPHI, LABO.');
        }
        if (! is_int($capacite) || $capacite < 1) {
            return $this->erreur('La capacité doit être un entier supérieur à zéro.');
        }
        if ($etage === false || $pmr === null) {
            return $this->erreur('Étage : nombre entier ; accessible_pmr : oui ou non.');
        }
        $acces = array_values(array_unique($this->liste($l, 'filieres_acces')));
        $filieresAcces = [];
        if ($acces !== [] && $type !== 'LABO') {
            return $this->erreur('Seuls les laboratoires ont des filières autorisées.');
        }
        foreach ($acces as $code) {
            $filiere = $this->filiere($code);
            if (! $filiere) {
                return $this->erreur("Filière inconnue dans filieres_acces : $code.");
            }
            $filieresAcces[] = $filiere->id;
        }
        if (DB::table('salle')->where('numero', $num)->exists()) {
            return ['ignore' => 'Salle déjà existante.'];
        }
        if (isset($this->numeros[$num])) {
            return $this->erreur("La salle $num apparaît déjà à la ligne {$this->numeros[$num]}.");
        }
        $this->numeros[$num] = $numero;

        return [
            'apercu' => ['numero' => $num, 'type' => $type, 'capacite' => $capacite],
            'ecrire' => function () use ($l, $num, $type, $capacite, $etage, $pmr, $filieresAcces) {
                $salle = Salle::create([
                    'numero' => $num, 'type' => $type, 'capacite' => $capacite, 'batiment' => $this->texte($l, 'batiment'),
                    'etage' => $etage, 'indication_acces' => $this->texte($l, 'indication_acces'), 'accessible_pmr' => $pmr,
                ]);
                $ids = array_map(fn ($nom) => Equipement::firstOrCreate(['nom' => $nom])->id, $this->liste($l, 'equipements'));
                $salle->equipements()->sync($ids);
                foreach ($filieresAcces as $filiereId) {
                    DB::table('acces_labo')->insertOrIgnore(['filiere_id' => $filiereId, 'salle_id' => $salle->id]);
                }
            },
        ];
    }
}