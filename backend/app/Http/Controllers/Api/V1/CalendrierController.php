<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Occupation;
use App\Models\User;
use App\Models\Promotion;
use App\Models\Salle;

class CalendrierController extends Controller
{
    public function enseignant(Request $request, int $id)
    {
        $request->validate([
            'debut' => 'required|date',
            'fin' => 'required|date|after:debut',
        ]);

        $user = $request->user();

        if (!in_array($user->role, ['ADMINISTRATEUR', 'RESPONSABLE', 'ENSEIGNANT'])) {
            return response()->json([
                'message' => 'Accès non autorisé.'
            ], 403);
        }

        if ($user->role === 'ENSEIGNANT' && $user->id !== $id) {
            return response()->json([
                'message' => 'Vous ne pouvez consulter que votre propre calendrier.'
            ], 403);
        }

        $enseignant = User::where('id', $id)
            ->where('role', 'ENSEIGNANT')
            ->firstOrFail();

        $evenements = Occupation::with([
            'module',
            'promotion',
            'salle',
            'groupes'
        ])
            ->where('type', 'SEANCE')
            ->where('enseignant_id', $id)
            ->whereIn('statut', ['EN_ATTENTE', 'CONFIRMEE'])
            ->where('debut', '<', $request->fin)
            ->where('fin', '>', $request->debut)
            ->orderBy('debut')
            ->get();

        return response()->json($evenements);
    }

    public function salles(Request $request)
    {
        $request->validate([
            'date' => 'required|date',
            'type' => 'nullable|string',
        ]);

        $user = $request->user();

        if (!in_array($user->role, [
            'ADMINISTRATEUR',
            'RESPONSABLE',
            'ENSEIGNANT',
            'SCOLARITE'
        ])) {
            return response()->json([
                'message' => 'Accès non autorisé.'
            ], 403);
        }

        $query = Salle::with([
            'occupations' => function ($q) use ($request) {
                $q->whereIn('statut', ['EN_ATTENTE', 'CONFIRMEE'])
                    ->whereDate('debut', $request->date)
                    ->with(['module', 'enseignant', 'promotion']);
            }
        ])->where('actif', true);

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        return response()->json(
            $query->orderBy('numero')->get()
        );
    }

    public function promotion(Request $request, int $id)
    {
        $request->validate([
            'debut' => 'required|date',
            'fin' => 'required|date|after:debut',
            'groupe_id' => 'nullable|integer|exists:groupe,id',
        ]);

        $user = $request->user();

        if (!in_array($user->role, [
            'ADMINISTRATEUR',
            'RESPONSABLE',
            'ENSEIGNANT',
            'ETUDIANT'
        ])) {
            return response()->json([
                'message' => 'Accès non autorisé.'
            ], 403);
        }

        if ($user->role === 'ETUDIANT' && $user->promotion_id != $id) {
            return response()->json([
                'message' => 'Vous ne pouvez consulter que votre promotion.'
            ], 403);
        }

        $promotion = Promotion::findOrFail($id);

        $query = Occupation::with([
            'module',
            'enseignant',
            'salle',
            'groupes'
        ])
            ->where('type', 'SEANCE')
            ->where('promotion_id', $id)
            ->whereIn('statut', ['EN_ATTENTE', 'CONFIRMEE'])
            ->where('debut', '<', $request->fin)
            ->where('fin', '>', $request->debut);

        if ($request->filled('groupe_id')) {
            $query->whereHas('groupes', function ($q) use ($request) {
                $q->where('groupe.id', $request->groupe_id);
            });
        }

        return response()->json(
            $query->orderBy('debut')->get()
        
        );
    }

    public function etudiant(Request $request, int $id)
    {
        $request->validate([
            'debut' => 'required|date',
            'fin' => 'required|date|after:debut',
        ]);

        $user = $request->user();

        if (!in_array($user->role, [
            'ADMINISTRATEUR',
            'RESPONSABLE',
            'ETUDIANT'
        ])) {
            return response()->json([
                'message' => 'Accès non autorisé.'
            ], 403);
        }

        if ($user->role === 'ETUDIANT' && $user->id !== $id) {
            return response()->json([
                'message' => 'Vous ne pouvez consulter que votre propre calendrier.'
            ], 403);
        }

        $etudiant = User::where('id', $id)
            ->where('role', 'ETUDIANT')
            ->firstOrFail();

        $groupeIds = $etudiant->groupes()->pluck('groupe.id');

        $evenements = Occupation::with([
            'module',
            'enseignant',
            'salle',
            'groupes'
        ])
            ->where('type', 'SEANCE')
            ->where('promotion_id', $etudiant->promotion_id)
            ->whereIn('statut', ['EN_ATTENTE', 'CONFIRMEE'])
            ->where('debut', '<', $request->fin)
            ->where('fin', '>', $request->debut)
            ->where(function ($query) use ($groupeIds) {

                // Séances destinées à toute la promotion
                $query->whereDoesntHave('groupes');

                // Séances destinées aux groupes de l'étudiant
                if ($groupeIds->isNotEmpty()) {
                    $query->orWhereHas('groupes', function ($q) use ($groupeIds) {
                        $q->whereIn('groupe.id', $groupeIds);
                    });
                }
            })
            ->orderBy('debut')
            ->get();

        return response()->json($evenements);
    }
}
