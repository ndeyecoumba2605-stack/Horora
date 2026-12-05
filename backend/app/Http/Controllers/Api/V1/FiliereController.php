<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Filiere;
use App\Models\Module;
use App\Models\User;
use App\Models\Salle;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FiliereController extends Controller
{
     // Vérifier le rôle de l'utilisateur
    private function verifierRole(Request $request, array $roles): void
    {
        abort_unless(
            $request->user() &&
            in_array($request->user()->role, $roles),
            403,
            'Accès interdit.'
        );
    }

    // 1. Lister les filières
    public function index(Request $request): JsonResponse
    {
        $this->verifierRole($request, [
            'ADMINISTRATEUR',
            'RESPONSABLE',
            'ENSEIGNANT',
            'ETUDIANT'
        ]);

        $filieres = Filiere::with('responsable')
            ->orderBy('nom')
            ->get();

        return response()->json($filieres, 200);
    }

    // 2. Créer une filière
    public function store(Request $request): JsonResponse
    {
        $this->verifierRole($request, ['ADMINISTRATEUR']);

        $data = $request->validate([
            'code' => 'required|string|max:20|unique:filiere,code',
            'nom' => 'required|string|max:150',
            'responsable_id' => [
                'required',
                'integer',
                Rule::exists('utilisateur', 'id')
            ],
        ]);

        $responsable = User::findOrFail($data['responsable_id']);

        if ($responsable->role !== 'RESPONSABLE') {
            return response()->json([
                'message' => 'L’utilisateur sélectionné doit avoir le rôle RESPONSABLE.'
            ], 422);
        }

        $filiere = Filiere::create($data);

        return response()->json($filiere, 201);
    }

    // 3. Lister les modules d'une filière
    public function modules(Request $request, int $id): JsonResponse
    {
        $this->verifierRole($request, [
            'ADMINISTRATEUR',
            'RESPONSABLE',
            'ENSEIGNANT'
        ]);

        $filiere = Filiere::findOrFail($id);

        $modules = Module::where('filiere_id', $filiere->id)
            ->orderBy('intitule')
            ->get();

        return response()->json($modules, 200);
    }

    // 4. Ajouter un module à une filière
    public function ajouterModule(Request $request, int $id): JsonResponse
    {
        $this->verifierRole($request, [
            'ADMINISTRATEUR',
            'RESPONSABLE'
        ]);

        $filiere = Filiere::findOrFail($id);

        // Un responsable ne peut intervenir que sur ses filières
        if (
            $request->user()->role === 'RESPONSABLE' &&
            $filiere->responsable_id != $request->user()->id
        ) {
            abort(403, 'Vous ne pouvez pas ajouter un module à cette filière.');
        }

        $data = $request->validate([
            'intitule' => 'required|string|max:200',
            'volume_cm' => 'required|integer|min:0',
            'volume_td' => 'required|integer|min:0',
            'volume_tp' => 'required|integer|min:0',
            'duree_seance' => 'required|integer|min:1',
        ]);

        if (
            $data['volume_cm'] +
            $data['volume_td'] +
            $data['volume_tp'] <= 0
        ) {
            return response()->json([
                'message' => 'La somme des volumes horaires doit être supérieure à zéro.'
            ], 422);
        }

        $module = Module::create([
            ...$data,
            'filiere_id' => $filiere->id,
        ]);

        return response()->json($module, 201);
    }

    // 5. Autoriser des laboratoires pour une filière
    public function autoriserLabos(Request $request, int $id): JsonResponse
    {
        $this->verifierRole($request, ['ADMINISTRATEUR']);

        $filiere = Filiere::findOrFail($id);

        $data = $request->validate([
            'salle_ids' => 'required|array',
            'salle_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('salle', 'id')
            ],
        ]);

        $filiere->labos()->sync($request->salle_ids);

        // La synchronisation nécessite une table pivot
        // reliant les filières aux salles autorisées.
        // Voir la remarque importante ci-dessous.

        return response()->json([
            'message' => 'La liste des laboratoires a été validée.',
            'filiere' => $filiere,
            'salle_ids' => $data['salle_ids'],
        ], 200);
    }

    public function promotions(int $id)
    {
        $filiere = Filiere::findOrFail($id);

        return response()->json(
            $filiere->promotions,
            200
        );
    }

    public function ajouterPromotion(Request $request, int $id)
    {
        $user = $request->user();

        $filiere = Filiere::findOrFail($id);

        // Vérification des autorisations
        if (
            $user->role !== 'ADMINISTRATEUR' &&
            !(
                $user->role === 'RESPONSABLE' &&
                $filiere->responsable_id === $user->id
            )
        ) {
            return response()->json([
                'message' => 'Accès refusé.'
            ], 403);
        }

        $validated = $request->validate([
            'nom' => 'required|string|max:100',
            'annee' => 'required|string|max:9',
            'effectif' => 'required|integer|min:0',
            'groupes_tp_fixes' => 'sometimes|boolean',
        ]);

        $promotion = $filiere->promotions()->create($validated);

        return response()->json($promotion, 201);
    }
}
