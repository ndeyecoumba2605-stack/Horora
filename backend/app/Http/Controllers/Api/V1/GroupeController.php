<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Groupe;
use App\Models\Occupation;
use App\Support\Api\NotificationDispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GroupeController extends Controller
{
    /**
     * Définir les étudiants d'un groupe.
     *
     * PUT /groupes/{id}/etudiants
     *
     * Rôle : RESPONSABLE (ses filières)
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
        $estAutorise = $user->role === 'RESPONSABLE'
            && $groupe->promotion
            && $groupe->promotion->filiere
            && (int) $groupe->promotion->filiere->responsable_id === (int) $user->id;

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

        $seancesAvecSalle = DB::table('occupation as o')
            ->join('seance_groupe as sg', 'sg.occupation_id', '=', 'o.id')
            ->join('salle as s', 's.id', '=', 'o.salle_id')
            ->where('sg.groupe_id', $groupe->id)
            ->where('o.type', 'SEANCE')
            ->whereIn('o.statut', ['EN_ATTENTE', 'CONFIRMEE'])
            ->get(['o.id', 's.capacite']);
        foreach ($seancesAvecSalle as $seance) {
            $autresGroupes = DB::table('seance_groupe')
                ->where('occupation_id', $seance->id)
                ->where('groupe_id', '<>', $groupe->id)
                ->pluck('groupe_id');
            $etudiantsAutresGroupes = $autresGroupes->isEmpty()
                ? collect()
                : DB::table('etudiant_groupe')
                    ->whereIn('groupe_id', $autresGroupes)
                    ->distinct()
                    ->pluck('utilisateur_id');
            $effectifCible = $etudiantsAutresGroupes
                ->merge($etudiantIds)
                ->unique()
                ->count();
            if ($effectifCible > $seance->capacite) {
                return response()->json([
                    'message' => 'La nouvelle composition du groupe dépasse la capacité de la salle d’une séance déjà planifiée.',
                ], 422);
            }
        }

        // Remplacer la liste actuelle des étudiants du groupe.
        $anciensEtudiants = $groupe->etudiants()->pluck('utilisateur.id');
        DB::transaction(function () use ($groupe, $etudiantIds, $anciensEtudiants) {
            $groupe->etudiants()->sync($etudiantIds);

            // Mettre à jour l'effectif du groupe.
            $groupe->update([
                'effectif' => count($etudiantIds)
            ]);

            if ($anciensEtudiants->sort()->values()->all() !== collect($etudiantIds)->sort()->values()->all()) {
                $seancesPubliees = Occupation::where('type', 'SEANCE')
                    ->whereIn('id', DB::table('seance_groupe')
                        ->where('groupe_id', $groupe->id)
                        ->select('occupation_id'))
                    ->whereHas('emploiDuTemps', fn ($query) => $query->where('statut', 'PUBLIE'))
                    ->with(['groupes', 'emploiDuTemps.filiere'])
                    ->get();

                NotificationDispatcher::send(
                    $anciensEtudiants
                        ->merge($etudiantIds)
                        ->merge($seancesPubliees->flatMap(
                            fn (Occupation $seance) => NotificationDispatcher::sessionRecipients($seance)
                        )),
                    "La composition du groupe {$groupe->nom} a été mise à jour.",
                    'GROUPES'
                );
            }
        });

        return response()->json($groupe->fresh(), 200);
    }
}