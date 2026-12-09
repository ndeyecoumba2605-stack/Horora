<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Promotion;
use App\Models\Groupe;
use App\Models\Module;
use App\Models\Salle;
use App\Models\User;
use App\Support\Api\NotificationDispatcher;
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

    private function estResponsableDePromotion(Promotion $promotion, $user): bool
    {
        return $user->role === 'RESPONSABLE'
            && $promotion->filiere
            && (int) $promotion->filiere->responsable_id === (int) $user->id;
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

        if (
            isset($validated['groupes_tp_fixes'])
            && (bool) $validated['groupes_tp_fixes'] !== (bool) $promotion->groupes_tp_fixes
            && $promotion->groupes()->exists()
        ) {
            return response()->json([
                'message' => 'Le mode des groupes TP ne peut pas changer tant que des groupes existent.',
            ], 422);
        }

        $promotion->update($validated);

        return response()->json($promotion->fresh(), 200);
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
        $promotion = Promotion::with('filiere')->find($id);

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

        if (
            $user->role === 'RESPONSABLE'
            && (int) $promotion->filiere->responsable_id !== (int) $user->id
        ) {
            return response()->json([
                'message' => 'Vous ne gérez pas cette filière.',
                'code' => 'ACCES_REFUSE',
            ], 403);
        }

        $request->validate([
            'module_id' => [
                'sometimes',
                'integer',
                'exists:module,id'
            ],
        ]);

        $query = Groupe::where('promotion_id', $promotion->id);

        if ($request->filled('module_id')) {
            $query->where('module_id', $request->module_id);
        }

        return response()->json(
            $query->orderBy('nom')->get(),
            200
        );
    }

    /**
     * Lister les étudiants d'une promotion pour son responsable.
     */
    public function etudiants(Request $request, int $id)
    {
        $promotion = Promotion::with('filiere')->findOrFail($id);
        abort_unless(
            $this->estResponsableDePromotion($promotion, $request->user()),
            403,
            'Vous ne gérez pas cette filière.'
        );

        $etudiants = User::where('role', 'ETUDIANT')
            ->where('promotion_id', $promotion->id)
            ->with('groupes:id')
            ->orderBy('nom')
            ->orderBy('prenom')
            ->get(['id', 'nom', 'prenom', 'matricule'])
            ->map(fn (User $etudiant) => [
                'id' => (int) $etudiant->id,
                'nom' => $etudiant->nom,
                'prenom' => $etudiant->prenom,
                'matricule' => $etudiant->matricule,
                'groupe_ids' => $etudiant->groupes->modelKeys(),
            ])
            ->values();

        return response()->json($etudiants, 200);
    }


    /**
     * 3. Ajouter un groupe à une promotion.
     *
     * POST /promotions/{id}/groupes
     *
     * Rôle : RESPONSABLE (ses filières).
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

        if (!$this->estResponsableDePromotion($promotion, $user)) {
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
                'sometimes',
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

        if ($promotion->groupes_tp_fixes && !empty($validated['module_id'])) {
            return response()->json([
                'message' => 'Une promotion avec des groupes TP fixes ne peut pas associer un groupe à un module.',
            ], 422);
        }
        if (!$promotion->groupes_tp_fixes && empty($validated['module_id'])) {
            return response()->json([
                'message' => 'Un module doit être précisé lorsque les groupes TP ne sont pas fixes.',
            ], 422);
        }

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

            $etudiantIds = $validated['etudiant_ids'] ?? [];

            $groupe = $promotion->groupes()->create([
                'nom' => $validated['nom'],
                'effectif' => $etudiantIds !== []
                    ? count($etudiantIds)
                    : ($validated['effectif'] ?? 0),
                'module_id' => $validated['module_id'] ?? null,
            ]);

            if ($etudiantIds !== []) {
                $groupe->etudiants()->sync($etudiantIds);
                NotificationDispatcher::send(
                    $etudiantIds,
                    "Vous avez été affecté(e) au groupe {$groupe->nom} de la promotion {$promotion->nom}.",
                    'GROUPES'
                );
            }

            return $groupe;
        });

        return response()->json($groupe, 201);
    }


    /**
     * 4. Répartir une promotion en groupes selon la capacité du laboratoire.
     *
     * POST /promotions/{id}/groupes/repartition
     *
     * Rôle : RESPONSABLE (ses filières).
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

        if (!$this->estResponsableDePromotion($promotion, $user)) {
            return response()->json([
                'message' => 'Vous n\'êtes pas autorisé à répartir cette promotion.'
            ], 403);
        }

        $validated = $request->validate([
            'module_id' => [
                'sometimes',
                'nullable',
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

        $groupesTpFixes = (bool) $promotion->groupes_tp_fixes;
        if ($groupesTpFixes && !empty($validated['module_id'])) {
            return response()->json([
                'message' => 'Une promotion avec des groupes TP fixes ne doit pas recevoir de module pour cette répartition.',
            ], 422);
        }
        if (!$groupesTpFixes && empty($validated['module_id'])) {
            return response()->json([
                'message' => 'Un module doit être précisé lorsque les groupes TP ne sont pas fixes.',
            ], 422);
        }

        $module = !empty($validated['module_id'])
            ? Module::find($validated['module_id'])
            : null;
        if ($module && $module->filiere_id != $promotion->filiere_id) {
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

        $nombreEtudiants = DB::table('utilisateur')
            ->where('role', 'ETUDIANT')
            ->where('promotion_id', $promotion->id)
            ->count();
        $effectifARepartir = max((int) $promotion->effectif, $nombreEtudiants);
        if ($effectifARepartir <= 0) {
            return response()->json([
                'message' => 'La promotion ne contient aucun étudiant à répartir.',
                'code' => 'EFFECTIF_NUL',
            ], 422);
        }

        // Calcul du nombre minimal de groupes selon la capacité du laboratoire.
        $nombreMinimal = (int) ceil($effectifARepartir / $labo->capacite);

        // Le nombre demandé ne peut pas être inférieur au minimum nécessaire.
        $nombreGroupes = $validated['nombre_groupes'] ?? $nombreMinimal;

        if ($nombreGroupes < $nombreMinimal) {
            return response()->json([
                'message' => "Le nombre de groupes doit être au minimum de {$nombreMinimal}."
            ], 422);
        }

        // Éviter de créer des doublons pour le même module.
        $groupesExistants = Groupe::where('promotion_id', $promotion->id)
            ->when(
                $groupesTpFixes,
                fn ($query) => $query->whereNull('module_id'),
                fn ($query) => $query->where('module_id', $module->id)
            )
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
            $etudiantIds = DB::table('utilisateur')
                ->where('role', 'ETUDIANT')
                ->where('promotion_id', $promotion->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            $effectifsEtudiants = array_fill(1, $nombreGroupes, 0);
            foreach ($etudiantIds as $index => $etudiantId) {
                $effectifsEtudiants[($index % $nombreGroupes) + 1]++;
            }

            for ($i = 1; $i <= $nombreGroupes; $i++) {
                $debutIndex = 0;
                for ($groupeIndex = 1; $groupeIndex < $i; $groupeIndex++) {
                    $debutIndex += $effectifsEtudiants[$groupeIndex];
                }
                $etudiantsDuGroupe = array_slice(
                    $etudiantIds,
                    $debutIndex,
                    $effectifsEtudiants[$i]
                );
                $effectifGroupe = count($etudiantsDuGroupe);

                if ($effectifGroupe > $labo->capacite) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'nombre_groupes' => ['La capacité du laboratoire serait dépassée par les étudiants actuellement inscrits.'],
                    ]);
                }

                $groupe = $promotion->groupes()->create([
                    'nom' => 'G' . $i,
                    'effectif' => $effectifGroupe,
                    'module_id' => $module?->id,
                ]);
                if ($etudiantsDuGroupe !== []) {
                    $groupe->etudiants()->sync($etudiantsDuGroupe);
                    NotificationDispatcher::send(
                        $etudiantsDuGroupe,
                        "Vous avez été affecté(e) au groupe {$groupe->nom} de la promotion {$promotion->nom}.",
                        'GROUPES'
                    );
                }
                $groupes[] = $groupe;
            }

            return $groupes;
        });

        return response()->json($groupes, 201);
    }
}