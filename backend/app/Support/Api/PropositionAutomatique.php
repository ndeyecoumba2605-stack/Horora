<?php

namespace App\Support\Api;

use App\Models\Occupation;
use App\Models\PropositionCreneau;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PropositionAutomatique
{
    public const DELAI_HEURES = 72;

    public const MESSAGE_EN_ATTENTE = 'Cette séance attend la réponse de l’enseignant. Annulez-la ou attendez sa réponse.';

    /** Crée la demande de confirmation d'une séance EN_ATTENTE. */
    public static function creer(Occupation $seance): PropositionCreneau
    {
        $limite = now()->addHours(self::DELAI_HEURES);
        $debut = Carbon::parse($seance->debut);

        $proposition = PropositionCreneau::create([
            'debut' => $seance->debut,
            'fin' => $seance->fin,
            'statut' => 'PROPOSE',
            // Jamais après le début de la séance.
            'delai_reponse' => $debut->lt($limite) ? $debut : $limite,
            'occupation_id' => $seance->id,
            'enseignant_id' => $seance->enseignant_id,
        ]);

        NotificationDispatcher::send(
            NotificationDispatcher::teacherRecipients($seance),
            'Une séance vous est proposée sur un créneau sans disponibilité déclarée. Merci de répondre.',
            'PROPOSITION'
        );

        return $proposition;
    }

    /** Annule une séance jamais confirmée : la salle et le volume horaire sont libérés. */
    public static function annulerSeance(Occupation $seance): void
    {
        $seance->update(['statut' => 'ANNULEE']);
    }

    /** Clôt les propositions restées ouvertes pour une séance. */
    public static function cloturer(int $seanceId): void
    {
        PropositionCreneau::where('occupation_id', $seanceId)
            ->whereIn('statut', ['PROPOSE', 'CONTRE_PROPOSE'])
            ->update(['statut' => 'REFUSE']);
    }

    /** Traite les propositions sans réponse dans le délai. Retourne leur nombre. */
    public static function expirer(): int
    {
        $ids = PropositionCreneau::where('statut', 'PROPOSE')
            ->where('delai_reponse', '<', now())
            ->whereHas('seance', fn ($q) => $q->where('statut', 'EN_ATTENTE'))
            ->pluck('id');
        $total = 0;

        foreach ($ids as $id) {
            $total += DB::transaction(function () use ($id): int {
                $proposition = PropositionCreneau::lockForUpdate()->find($id);
                // La réponse a pu arriver entre-temps.
                if (! $proposition || $proposition->statut !== 'PROPOSE') {
                    return 0;
                }
                $seance = Occupation::whereKey($proposition->occupation_id)->lockForUpdate()->first();
                $proposition->update(['statut' => 'REFUSE']);
                self::annulerSeance($seance);
                NotificationDispatcher::send(
                    NotificationDispatcher::responsableRecipients($seance),
                    'Sans réponse de l’enseignant dans le délai, la séance proposée a été annulée.',
                    'PROPOSITION'
                );

                return 1;
            });
        }

        return $total;
    }
}