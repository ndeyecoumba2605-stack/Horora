<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\Disponibilite;
use Illuminate\Validation\Rule;

class DisponibiliteController extends Controller
{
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
