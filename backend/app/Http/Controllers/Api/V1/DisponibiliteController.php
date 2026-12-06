<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Models\Disponibilite;

class DisponibiliteController extends Controller
{
    public function destroy(Request $request, Disponibilite $disponibilite): Response
    {
        $demandeur = $request->user();

        if (
            $demandeur->role !== 'ENSEIGNANT'
            || (int) $disponibilite->enseignant_id !== (int) $demandeur->id
        ) {
            return response()->json([
                'message' => 'Action non autorisée.',
                'code' => 'ACCES_REFUSE',
            ], 403);
        }

        $disponibilite->delete();
        return response()->noContent();
    }
}
