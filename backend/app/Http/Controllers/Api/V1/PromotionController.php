<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Promotion;
use App\Models\Groupe;
use App\Models\Module;
use App\Models\Salle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PromotionController extends Controller
{
    /**
     * Vérifier si l'utilisateur peut gérer la promotion.
     *
     * ADMINISTRATEUR : accès à toutes les promotions.
     * RESPONSABLE : accès uniquement aux promotions de sa filière.
     */
    private function peutGererPromotion(Promotion $promotion, $user): bool
    {
        if ($user->role === 'ADMINISTRATEUR') {
            return true;
        }

        return $user->role === 'RESPONSABLE'
            && $promotion->filiere
            && $promotion->filiere->responsable_id == $user->id;
    }


    /**
     * 1. Modifier une promotion.
     *
     * PATCH /promotions/{id}
     *
     * Rôles : ADMINISTRATEUR, RESPONSABLE (ses filières).
     */
    public function update(Request $request, int $id)
    {
        $promotion = Promotion::with('filiere')->find($id);

        if (!$promotion) {
            return response()->json([
                'message' => 'Promotion introuvable.'
            ], 404);
        }

        $user = $request->user();

        if (!$this->peutGererPromotion($promotion, $user)) {
            return response()->json([
                'message' => 'Vous n\'êtes pas autorisé à modifier cette promotion.'
            ], 403);
        }

        $validated = $request->validate([
            'nom' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                Rule::unique('promotion', 'nom')
                    ->where('filiere_id', $promotion->filiere_id)
                    ->where('annee', $request->input('annee', $promotion->annee))
                    ->ignore($promotion->id),
            ],

            'annee' => [
                'sometimes',
                'required',
                'string',
                'max:9',
                Rule::unique('promotion', 'annee')
                    ->where('filiere_id', $promotion->filiere_id)
                    ->where('nom', $request->input('nom', $promotion->nom))
                    ->ignore($promotion->id),
            ],

            'effectif' => [
                'sometimes',
                'required',
                'integer',
                'min:0',
            ],

            'groupes_tp_fixes' => [
                'sometimes',
                'required',
                'boolean',
            ],
        ]);

        $promotion->update($validated);

        return response()->json([
            'message' => 'Promotion modifiée avec succès.',
            'promotion' => $promotion->fresh()
        ], 200);
    }


    /**
     * 2. Lister les groupes d'une promotion.
     *
     * GET /promotions/{id}/groupes
     *
     * Rôles : ADMINISTRATEUR, RESPONSABLE, ENSEIGNANT.
     *
     * Paramètre facultatif : module_id.
     */
    public function groupes(Request $request, int $id)
    {
        $promotion = Promotion::find($id);

        if (!$promotion) {
            return response()->json([
                'message' => 'Promotion introuvable.'
            ], 404);
        }

        $user = $request->user();

        if (!in_array($user->role, [
            'ADMINISTRATEUR',
            'RESPONSABLE',
            'ENSEIGNANT'
        ])) {
            return response()->json([
                'message' => 'Accès refusé.'
            ], 403);
        }

        $request->validate([
            'module_id' => [
                'sometimes',
                'integer',
                'exists:module,id'
            ],
        ]);

        $query = Groupe::with(['module', 'etudiants'])
            ->where('promotion_id', $promotion->id);

        if ($request->filled('module_id')) {
            $query->where('module_id', $request->module_id);
        }

        return response()->json(
            $query->orderBy('nom')->get(),
            200
        );
    }


    /**
     * 3. Ajouter un groupe à une promotion.
     *
     * POST /promotions/{id}/groupes
     *
     * Rôles : ADMINISTRATEUR, RESPONSABLE (ses filières).
     */
    public function ajouterGroupe(Request $request, int $id)
    {
        $promotion = Promotion::with('filiere')->find($id);

        if (!$promotion) {
            return response()->json([
                'message' => 'Promotion introuvable.'
            ], 404);
        }

        $user = $request->user();

        if (!$this->peutGererPromotion($promotion, $user)) {
            return response()->json([
                'message' => 'Vous n\'êtes pas autorisé à ajouter un groupe à cette promotion.'
            ], 403);
        }

        $validated = $request->validate([
            'nom' => [
                'required',
                'string',
                'max:100',
            ],

            'effectif' => [
                'sometimes',
                'integer',
                'min:0',
            ],

            'module_id' => [
                'nullable',
                'integer',
                'exists:module,id',
            ],

            'etudiant_ids' => [
                'sometimes',
                'array',
            ],

            'etudiant_ids.*' => [
                'integer',
                'distinct',
                'exists:utilisateur,id',
            ],
        ]);

        // Vérifier que le module appartient à la filière de la promotion.
        if (!empty($validated['module_id'])) {
            $module = Module::find($validated['module_id']);

            if (!$module || $module->filiere_id != $promotion->filiere_id) {
                return response()->json([
                    'message' => 'Le module sélectionné n\'appartient pas à la filière de cette promotion.'
                ], 422);
            }
        }

        // Vérifier que les étudiants appartiennent bien à cette promotion.
        if (!empty($validated['etudiant_ids'])) {
            $nombreEtudiantsValides = DB::table('utilisateur')
                ->whereIn('id', $validated['etudiant_ids'])
                ->where('role', 'ETUDIANT')
                ->where('promotion_id', $promotion->id)
                ->count();

            if ($nombreEtudiantsValides !== count($validated['etudiant_ids'])) {
                return response()->json([
                    'message' => 'Certains étudiants ne sont pas inscrits dans cette promotion.'
                ], 422);
            }
        }

        $groupe = DB::transaction(function () use ($validated, $promotion) {

            $groupe = $promotion->groupes()->create([
                'nom' => $validated['nom'],
                'effectif' => $validated['effectif'] ?? 0,
                'module_id' => $validated['module_id'] ?? null,
            ]);

            if (!empty($validated['etudiant_ids'])) {
                $groupe->etudiants()->sync($validated['etudiant_ids']);
            }

            return $groupe;
        });

        return response()->json([
            'message' => 'Groupe ajouté avec succès.',
            'groupe' => $groupe->load(['module', 'etudiants'])
        ], 201);
    }


    /**
     * 4. Répartir une promotion en groupes selon la capacité du laboratoire.
     *
     * POST /promotions/{id}/groupes/repartition
     *
     * Rôles : ADMINISTRATEUR, RESPONSABLE (ses filières).
     */
    public function repartirGroupes(Request $request, int $id)
    {
        $promotion = Promotion::with('filiere')->find($id);

        if (!$promotion) {
            return response()->json([
                'message' => 'Promotion introuvable.'
            ], 404);
        }

        $user = $request->user();

        if (!$this->peutGererPromotion($promotion, $user)) {
            return response()->json([
                'message' => 'Vous n\'êtes pas autorisé à répartir cette promotion.'
            ], 403);
        }

        $validated = $request->validate([
            'module_id' => [
                'required',
                'integer',
                'exists:module,id',
            ],

            'labo_id' => [
                'required',
                'integer',
                'exists:salle,id',
            ],

            'nombre_groupes' => [
                'sometimes',
                'integer',
                'min:1',
            ],
        ]);

        // Vérifier que le module appartient à la filière.
        $module = Module::find($validated['module_id']);

        if (!$module || $module->filiere_id != $promotion->filiere_id) {
            return response()->json([
                'message' => 'Le module sélectionné ne correspond pas à cette promotion.'
            ], 422);
        }

        // Vérifier que le laboratoire existe et qu'il est actif.
        $labo = Salle::find($validated['labo_id']);

        if (
            !$labo ||
            $labo->type !== 'LABO' ||
            !$labo->actif
        ) {
            return response()->json([
                'message' => 'Le laboratoire sélectionné est invalide ou inactif.'
            ], 422);
        }

        // Vérifier que le laboratoire est autorisé pour la filière.
        $laboAutorise = DB::table('acces_labo')
            ->where('filiere_id', $promotion->filiere_id)
            ->where('salle_id', $labo->id)
            ->exists();

        if (!$laboAutorise) {
            return response()->json([
                'message' => 'Ce laboratoire n\'est pas autorisé pour cette filière.'
            ], 422);
        }

        if ($labo->capacite <= 0) {
            return response()->json([
                'message' => 'La capacité du laboratoire est invalide.'
            ], 422);
        }

        // Calcul du nombre minimal de groupes selon la capacité du laboratoire.
        $nombreMinimal = (int) ceil(
            $promotion->effectif / $labo->capacite
        );

        // Le nombre demandé ne peut pas être inférieur au minimum nécessaire.
        $nombreGroupes = $validated['nombre_groupes'] ?? $nombreMinimal;

        if ($nombreGroupes < $nombreMinimal) {
            return response()->json([
                'message' => "Le nombre de groupes doit être au minimum de {$nombreMinimal}."
            ], 422);
        }

        // Éviter de créer des doublons pour le même module.
        $groupesExistants = Groupe::where('promotion_id', $promotion->id)
            ->where('module_id', $module->id)
            ->exists();

        if ($groupesExistants) {
            return response()->json([
                'message' => 'Des groupes existent déjà pour ce module. Modifiez-les ou gérez-les avant de lancer une nouvelle répartition.'
            ], 422);
        }

        $groupes = DB::transaction(function () use (
            $promotion,
            $module,
            $nombreGroupes,
            $labo
        ) {
            $groupes = [];

            // Répartir équitablement l'effectif entre les groupes.
            $effectifBase = intdiv(
                $promotion->effectif,
                $nombreGroupes
            );

            $reste = $promotion->effectif % $nombreGroupes;

            for ($i = 1; $i <= $nombreGroupes; $i++) {

                $effectifGroupe = $effectifBase + ($i <= $reste ? 1 : 0);

                if ($effectifGroupe > $labo->capacite) {
                    throw new \RuntimeException(
                        'La capacité du laboratoire serait dépassée.'
                    );
                }

                $groupes[] = $promotion->groupes()->create([
                    'nom' => 'G' . $i,
                    'effectif' => $effectifGroupe,
                    'module_id' => $module->id,
                ]);
            }

            return $groupes;
        });

        return response()->json([
            'message' => 'Répartition effectuée avec succès.',
            'nombre_groupes' => count($groupes),
            'groupes' => $groupes,
        ], 201);
    }
}