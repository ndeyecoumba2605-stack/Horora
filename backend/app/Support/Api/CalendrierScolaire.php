<?php

namespace App\Support\Api;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CalendrierScolaire
{
    private function __construct(private ?object $annee, private array $periodes) {}

    public static function pour(int $promotionId): self
    {
        return new self(
            DB::table('annees_scolaires')->where('promotion_id', $promotionId)->where('statut', 'OUVERTE')->first(),
            // Les périodes d'examen ne bloquent pas la planification.
            DB::table('periode_calendrier')->whereIn('type', ['FERIE', 'VACANCES'])->get()->all(),
        );
    }

    public function periodeNonOuvree(CarbonInterface $date): ?object
    {
        $jour = $date->toDateString();
        foreach ($this->periodes as $periode) {
            if (substr($periode->debut, 0, 10) <= $jour && $jour <= substr($periode->fin, 0, 10)) {
                return $periode;
            }
        }

        return null;
    }

    public function apresFin(CarbonInterface $date): bool
    {
        return $this->annee && $date->toDateString() > substr($this->annee->date_fin_estimee, 0, 10);
    }

    /** Sans année ouverte pour la promotion, aucune borne n'est appliquée. */
    public function verifier(CarbonInterface $date): void
    {
        $message = null;
        if ($this->annee && ($date->toDateString() < substr($this->annee->date_debut, 0, 10) || $this->apresFin($date))) {
            $message = 'La séance est en dehors de l’année scolaire de cette promotion.';
        } elseif ($periode = $this->periodeNonOuvree($date)) {
            $message = "Jour non ouvré : {$periode->libelle}.";
        }

        if ($message) {
            throw ValidationException::withMessages(['debut' => [$message]]);
        }
    }
}