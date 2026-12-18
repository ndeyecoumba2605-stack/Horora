<?php

namespace App\Support\Import;

use App\Models\PeriodeCalendrier;
use Illuminate\Support\Facades\DB;

class ImportPeriodes extends Importeur
{
    public static function cle(): string { return 'periodes'; }

    public static function libelle(): string { return 'Jours fériés, vacances et examens'; }

    public static function description(): string
    {
        return 'Alimente le calendrier. Les séances ne sont jamais planifiées un jour férié ou en vacances.';
    }

    public static function colonnes(): array
    {
        return [
            self::col('type', true, 'FERIE, VACANCES ou EXAMEN', 'FERIE'),
            self::col('debut', true, 'Date de début (AAAA-MM-JJ ou JJ/MM/AAAA)', '2027-04-04'),
            self::col('fin', true, 'Date de fin, égale au début pour un seul jour', '2027-04-04'),
            self::col('libelle', true, 'Intitulé', 'Fête de l’indépendance'),
        ];
    }

    protected function analyser(array $l, int $numero): array
    {
        $type = $this->texte($l, 'type');
        $type = $type === null ? null : strtoupper($type);
        $debut = $this->date($l, 'debut');
        $fin = $this->date($l, 'fin');
        $libelle = $this->texte($l, 'libelle');

        if (! in_array($type, ['FERIE', 'VACANCES', 'EXAMEN'], true)) {
            return $this->erreur('Type invalide. Valeurs possibles : FERIE, VACANCES, EXAMEN.');
        }
        if (! is_string($debut) || ! is_string($fin)) {
            return $this->erreur('Dates absentes ou illisibles (format AAAA-MM-JJ ou JJ/MM/AAAA).');
        }
        if ($fin < $debut) {
            return $this->erreur('La date de fin précède la date de début.');
        }
        if ($libelle === null || mb_strlen($libelle) > 150) {
            return $this->erreur('Le libellé est obligatoire (150 caractères au plus).');
        }
        if (DB::table('periode_calendrier')->where(compact('type', 'debut', 'fin', 'libelle'))->exists()) {
            return ['ignore' => 'Période déjà existante.'];
        }

        return [
            'apercu' => compact('type', 'debut', 'fin', 'libelle'),
            'ecrire' => fn () => PeriodeCalendrier::create([
                'type' => $type, 'debut' => $debut, 'fin' => $fin, 'libelle' => $libelle, 'administrateur_id' => $this->admin->id,
            ]),
        ];
    }
}