<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Salle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class StatistiqueController extends Controller
{
    /**
     * Calculer le taux d'occupation des salles
     */
    public function tauxOccupation(Request $request)
    {
        $user = $request->user();

        // Vérifier le rôle
        if ($user->role !== 'ADMINISTRATEUR') {
            return response()->json([
                'message' => 'Accès non autorisé.'
            ], 403);
        }

        // Validation des paramètres
        $validated = $request->validate([
            'debut' => 'required|date',
            'fin' => 'required|date|after:debut',
        ]);

        $debut = Carbon::parse($validated['debut']);
        $fin = Carbon::parse($validated['fin']);

        // Durée totale de la période en heures
        $heuresDisponibles = $debut->diffInSeconds($fin) / 3600;

        // Récupérer les salles actives
        $salles = Salle::where('actif', true)->get();

        $statistiques = [];

        foreach ($salles as $salle) {

            // Calculer les heures réellement occupées
            $resultat = DB::table('occupation')
                ->where('salle_id', $salle->id)
                ->whereIn('statut', ['EN_ATTENTE', 'CONFIRMEE'])
                ->where('debut', '<', $fin)
                ->where('fin', '>', $debut)
                ->selectRaw(
                    'COALESCE(SUM(
                        EXTRACT(EPOCH FROM (
                            LEAST(fin, ?) - GREATEST(debut, ?)
                        ))
                    ) / 3600, 0) AS heures_occupees',
                    [$fin, $debut]
                )
                ->first();

            $heuresOccupees = (float) $resultat->heures_occupees;

            // Calcul du taux en pourcentage
            $taux = $heuresDisponibles > 0
                ? ($heuresOccupees / $heuresDisponibles) * 100
                : 0;

            $statistiques[] = [
                'salle_id' => $salle->id,
                'numero' => $salle->numero,
                'heures_occupees' => round($heuresOccupees, 2),
                'heures_disponibles' => round($heuresDisponibles, 2),
                'taux' => round($taux, 2),
            ];
        }

        return response()->json($statistiques, 200);
    }
}