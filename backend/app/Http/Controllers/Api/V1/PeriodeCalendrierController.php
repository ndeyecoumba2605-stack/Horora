<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\PeriodeCalendrier;
use Illuminate\Http\JsonResponse;


class PeriodeCalendrierController extends Controller
{
    private function verifierRole(Request $request, array $roles): void
    {
        abort_unless(
            $request->user() &&
            in_array($request->user()->role, $roles),
            403,
            'Accès interdit.'
        );
    }

    /**
     * GET /periodes-calendrier
     * Afficher les périodes du calendrier.
     */
    public function index(Request $request): JsonResponse
    {
        $this->verifierRole($request, [
            'ADMINISTRATEUR',
            'RESPONSABLE',
            'ENSEIGNANT'
        ]);

        $periodes = PeriodeCalendrier::orderBy('debut')
            ->get([
                'id',
                'type',
                'debut',
                'fin',
                'libelle'
            ]);

        return response()->json($periodes, 200);
    }

    /**
     * POST /periodes-calendrier
     * Ajouter une période au calendrier.
     */
    public function store(Request $request): JsonResponse
    {
        $this->verifierRole($request, [
            'ADMINISTRATEUR'
        ]);

        $data = $request->validate([
            'type' => [
                'required',
                'string',
                'in:FERIE,VACANCES,EXAMEN'
            ],

            'debut' => [
                'required',
                'date'
            ],

            'fin' => [
                'required',
                'date',
                'after_or_equal:debut'
            ],

            'libelle' => [
                'required',
                'string',
                'max:150'
            ]
        ]);

        // Récupérer automatiquement l'identifiant
        // de l'administrateur connecté.
        $data['administrateur_id'] = $request->user()->id;

        $periode = PeriodeCalendrier::create($data);

        return response()->json([
            'id' => $periode->id,
            'type' => $periode->type,
            'debut' => $periode->debut->format('Y-m-d'),
            'fin' => $periode->fin->format('Y-m-d'),
            'libelle' => $periode->libelle
        ], 201);
    }

    /**
     * DELETE /periodes-calendrier/{id}
     * Supprimer une période.
     */
    public function destroy(Request $request, int $id)
    {
        $this->verifierRole($request, [
            'ADMINISTRATEUR'
        ]);

        $periode = PeriodeCalendrier::findOrFail($id);

        $periode->delete();

        return response()->noContent();
    }
}
