<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\Disponibilite;
use Illuminate\Validation\Rule;

class DisponibiliteController extends Controller
{
    private const JOURS = [
        'LUNDI',
        'MARDI',
        'MERCREDI',
        'JEUDI',
        'VENDREDI',
        'SAMEDI',
    ];

    public function index(Request $request): JsonResponse
    {
        $demandeur = $request->user();
        $query = Disponibilite::query();

        if ($demandeur->role === 'ENSEIGNANT') {
            $query->where('enseignant_id', $demandeur->id);
        } elseif ($request->filled('enseignant_id')) {
            $query->where('enseignant_id', $request->integer('enseignant_id'));
        }

        if ($request->filled('jour')) {
            $query->where('jour', strtoupper($request->string('jour')->toString()));
        }
        
        return response()->json([
            'data'=> $query->orderBy('jour')->orderBy('heure_debut')->get(),
        ]);
            
    }

    public function store(Request $request): JsonResponse
    {
        $demandeur = $request->user();
        if (! in_array($demandeur->role, ['ENSEIGNANT', 'ADMINISTRATEUR', 'REPONSABLE_FILIERE'])) {
            return response()->json([
                'message' => 'Action non autorisée.',
                'code' => 'ACCES_REFUSE',
            ], 403);
        }

        $data = $request->validate([
            'enseignat_id' => ['nullable', 'integer'],
            'jour' => ['required', 'string', Rule::in( self::JOURS)],
            'heure_debut' => ['required', 'date_format:H:i'],
            'heure_fin' => ['required', 'date_format:H:i', 'after:heure_debut'],
        ]);

        $enseignantId = ($demandeur->role === 'ENSEIGNANT') 
            ? $demandeur->id 
            : ($data['enseignant_id'] ?? $demandeur->id);
           
        $chevauchement = Disponibilite::query()
            ->where('enseignant_id', $enseignantId)
            ->where('jour', $data['jour'])
            ->where('heure_debut', '<', $data['heure_fin'])
            ->where('heure_fin', '>', $data['heure_debut'])
            ->exists();
        if ($chevauchement) {
            return response()->json([
                'message' => 'La disponibilité chevauche une autre disponibilité existante.',
                'code' => 'CHEVAUCHEMENT',
            ], 422);
        }
        $disponibilite = Disponibilite::create([
            'enseignant_id' => $enseignantId,
            'jour' => $data['jour'],
            'heure_debut' => $data['heure_debut'],
            'heure_fin' => $data['heure_fin'],
        ]);
        return response()->json([
            'message' => 'Disponibilité créée avec succès.',
            'data' => $disponibilite,
        ], 201);
    }

    public function destroy(Request $request, Disponibilite $disponibilite): JsonResponse
    {
        $demandeur = $request->user();

        if ($demandeur->role === 'ENSEIGNANT' && (int) $disponibilite->enseignant_id !== (int) $demandeur->id) {
            return response()->json([
                'message' => 'Action non autorisée.',
                'code' => 'ACCES_REFUSE',
            ], 403);
        }

        $disponibilite->delete();
        return response()->json([
            'message' => 'Disponibilité supprimée avec succès.',
        ]);
    }

    

}
