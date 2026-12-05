<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Groupe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GroupeController extends Controller
{
    /**
     * Définir les étudiants d'un groupe.
     *
     * PUT /groupes/{id}/etudiants
     *
     * Rôles :
     * ADMINISTRATEUR
     * RESPONSABLE (ses filières)
     */
    public function affecterEtudiants(Request $request, int $id)
    {
        // Rechercher le groupe avec sa promotion et sa filière.
        $groupe = Groupe::with('promotion.filiere')->find($id);

        if (!$groupe) {
            return response()->json([
                'message' => 'Groupe introuvable.'
            ], 404);
        }

        $user = $request->user();

        // Vérifier les autorisations.
        $estAutorise = $user->role === 'ADMINISTRATEUR';

        if ($user->role === 'RESPONSABLE') {
            $estAutorise =
                $groupe->promotion &&
                $groupe->promotion->filiere &&
                $groupe->promotion->filiere->responsable_id == $user->id;
        }

        if (!$estAutorise) {
            return response()->json([
                'message' => 'Vous n\'êtes pas autorisé à modifier les étudiants de ce groupe.'
            ], 403);
        }

        // Validation des données reçues.
        $validated = $request->validate([
            'etudiant_ids' => [
                'required',
                'array',
            ],

            'etudiant_ids.*' => [
                'required',
                'integer',
                'distinct',
                'exists:utilisateur,id',
            ],
        ]);

        // Vérifier que tous les utilisateurs sont des étudiants
        // appartenant à la promotion du groupe.
        $etudiantIds = $validated['etudiant_ids'];

        $nombreEtudiantsValides = DB::table('utilisateur')
            ->whereIn('id', $etudiantIds)
            ->where('role', 'ETUDIANT')
            ->where('promotion_id', $groupe->promotion_id)
            ->count();

        if ($nombreEtudiantsValides !== count($etudiantIds)) {
            return response()->json([
                'message' => 'Certains utilisateurs ne sont pas des étudiants de cette promotion.'
            ], 422);
        }

        // Remplacer la liste actuelle des étudiants du groupe.
        DB::transaction(function () use ($groupe, $etudiantIds) {
            $groupe->etudiants()->sync($etudiantIds);

            // Mettre à jour l'effectif du groupe.
            $groupe->update([
                'effectif' => count($etudiantIds)
            ]);
        });

        return response()->json([
            'message' => 'Les étudiants du groupe ont été mis à jour avec succès.',
            'groupe' => $groupe->fresh()->load([
                'promotion',
                'module',
                'etudiants'
            ])
        ], 200);
    }
}