<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Salle;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class SalleOccupationController extends Controller
{
    /**
     * Consulter l'occupation des salles en temps réel.
     *
     * GET /salles/occupation-temps-reel
     *
     * Rôle : SCOLARITE
     */
    public function index(Request $request)
    {
        $user = $request->user();

        // Seul le rôle SCOLARITE est autorisé.
        if ($user->role !== 'SCOLARITE') {
            return response()->json([
                'message' => 'Accès réservé au service de scolarité.'
            ], 403);
        }

        // Validation du filtre facultatif.
        $request->validate([
            'type' => [
                'sometimes',
                'string',
                'in:SALLE,AMPHI,LABO,REUNION,EXAMEN'
            ],
        ]);

        $maintenant = Carbon::now('UTC');

        $query = Salle::where('actif', true);

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        $salles = $query->with([
            'occupations' => function ($query) use ($maintenant) {
                $query->where('type', 'SEANCE')
                    ->where('statut', 'CONFIRMEE')
                    ->where('debut', '<=', $maintenant)
                    ->where('fin', '>', $maintenant)
                    ->with('module');
            }
        ])->get();

        $resultat = $salles->map(function ($salle) use ($maintenant) {

            $occupation = $salle->occupations->first();

            $seance = null;

            if ($occupation) {
                $seance = [
                    'id' => $occupation->id,
                    'title' => $occupation->module->intitule ?? 'Séance',
                    'start' => $occupation->debut,
                    'end' => $occupation->fin,
                    'resourceId' => $salle->id,
                    'type' => 'SEANCE',
                ];
            }

            return [
                'salle' => [
                    'id' => $salle->id,
                    'numero' => $salle->numero,
                ],

                'etat' => $occupation ? 'OCCUPEE' : 'LIBRE',

                'seance' => $seance,

                'horodatage' => $maintenant->toIso8601String(),
            ];
        });

        return response()->json($resultat, 200);
    }
}