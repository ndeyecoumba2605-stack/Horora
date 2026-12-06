<?php

namespace App\Support\Api;

use App\Models\Disponibilite;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

class TeacherAvailability
{
    public static function allows(
        Collection $disponibilites,
        Carbon $debut,
        Carbon $fin,
        string $typeSeance,
        bool $enLigne
    ): bool {
        $date = $debut->toDateString();
        $heureDebut = $debut->format('H:i:s');
        $heureFin = $fin->format('H:i:s');

        $indisponible = $disponibilites->first(function (Disponibilite $disponibilite) use ($date, $heureDebut, $heureFin) {
            if ($disponibilite->nature !== 'INDISPONIBLE') {
                return false;
            }

            $dateDebut = $disponibilite->date_debut?->toDateString();
            $dateFin = $disponibilite->date_fin?->toDateString();
            if (($dateDebut && $date < $dateDebut) || ($dateFin && $date > $dateFin)) {
                return false;
            }

            return !$disponibilite->heure_debut
                || !$disponibilite->heure_fin
                || ($disponibilite->heure_debut < $heureFin
                    && $disponibilite->heure_fin > $heureDebut);
        });
        if ($indisponible) {
            return false;
        }

        return $disponibilites->contains(function (Disponibilite $disponibilite) use (
            $debut,
            $date,
            $heureDebut,
            $heureFin,
            $typeSeance,
            $enLigne
        ) {
            if (
                $disponibilite->nature !== 'DISPONIBLE'
                || (int) $disponibilite->jour_semaine !== $debut->isoWeekday()
                || $disponibilite->heure_debut > $heureDebut
                || $disponibilite->heure_fin < $heureFin
            ) {
                return false;
            }

            $dateDebut = $disponibilite->date_debut?->toDateString();
            $dateFin = $disponibilite->date_fin?->toDateString();
            if (($dateDebut && $date < $dateDebut) || ($dateFin && $date > $dateFin)) {
                return false;
            }

            if ($typeSeance === 'TP') {
                return !$enLigne && $disponibilite->modalite !== 'EN_LIGNE';
            }

            return $enLigne
                ? in_array($disponibilite->modalite, ['EN_LIGNE', 'LES_DEUX'], true)
                : in_array($disponibilite->modalite, ['PRESENTIEL', 'LES_DEUX'], true);
        });
    }
}
