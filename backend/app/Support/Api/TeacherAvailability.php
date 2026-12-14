<?php

namespace App\Support\Api;

use App\Models\Disponibilite;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

class TeacherAvailability
{
    /** Vrai si l'enseignant n'a rien déclaré (ni disponible, ni indisponible) sur ce créneau. */
    public static function nonDeclare(Collection $disponibilites, Carbon $debut, Carbon $fin): bool
    {
        $date = $debut->toDateString();
        $heureDebut = $debut->format('H:i:s');
        $heureFin = $fin->format('H:i:s');

        return ! $disponibilites->contains(function (Disponibilite $d) use ($debut, $date, $heureDebut, $heureFin) {
            $dateDebut = $d->date_debut?->toDateString();
            $dateFin = $d->date_fin?->toDateString();
            if (($dateDebut && $date < $dateDebut) || ($dateFin && $date > $dateFin)) {
                return false;
            }
            if ($d->nature === 'DISPONIBLE' && (int) $d->jour_semaine !== $debut->isoWeekday()) {
                return false;
            }

            return ! $d->heure_debut || ! $d->heure_fin
                || ($d->heure_debut < $heureFin && $d->heure_fin > $heureDebut);
        });
    }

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

            return $enLigne
                ? in_array($disponibilite->modalite, ['EN_LIGNE', 'LES_DEUX'], true)
                : in_array($disponibilite->modalite, ['PRESENTIEL', 'LES_DEUX'], true);
        });
    }
}