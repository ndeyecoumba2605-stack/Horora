<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Models\Equipement;

class EquipementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user() &&
            in_array($request->user()->role, [
                'ADMINISTRATEUR',
                'RESPONSABLE',
                'ENSEIGNANT'
            ]),
            403,
            'Accès interdit.'
        );

        $equipements = Equipement::orderBy('nom')->get();

        return response()->json($equipements, 200);
    }

    // Créer un équipement
    public function store(Request $request): JsonResponse
    {
        abort_unless(
            $request->user() &&
            $request->user()->role === 'ADMINISTRATEUR',
            403,
            'Accès réservé aux administrateurs.'
        );

        $data = $request->validate([
            'nom' => 'required|string|max:100|unique:equipement,nom',
        ]);

        $equipement = Equipement::create($data);

        return response()->json($equipement, 201);
    }
}
