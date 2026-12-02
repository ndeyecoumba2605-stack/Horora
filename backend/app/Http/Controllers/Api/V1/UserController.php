<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    private const ROLES_AUTORISES = [
        'ADMINISTRATEUR',
        'REPONSABLE_FILIERE',
        'ENSEIGNANT',
        'ETUDIANT',
        'SCOLARITE',
    ];

    private function refuserSiNonAdmin(Request $request): ?JsonResponse
    {
        $demandeur = $request->user();
        if (!$demandeur || !$demandeur->estAdministrateur()) {
            return response()->json([
                'message' => 'Action non autorisée.',
                'code' => 'ACCES_REFUSE',
            ], 403);
        }
        return null;
    }

    public function index(Request $request): JsonResponse
    {
        if ($response = $this->refuserSiNonAdmin($request)) {
            return $response;
        }

        $query = User::query()->with(['promotions', 'groupes']);

        if ($request->filled('role')) {
            $query->where('role', $request->string('role'))->toString();
        }

        if ($request->has('actif') && $request->input('actif') !== '') {
            $actif = filter_var($request->input('actif'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if (! is_null($actif)) {
                $query->where('actif', $actif);
            }
        }

        if ($request->filled('promotion_id')) {
            $query->where('promotion_id', $request->integer('promotion_id'));
        }

        if ($request->filled('q')) {
            $terme = $request->string('q')->toString();
            $query->where(function ($q) use ($terme) {
                $q->where('nom', 'ILIKE', "%{$terme}%")
                  ->orWhere('email', 'ILIKE', "%{$terme}%")
                  ->orWhere('matricule', 'ILIKE', "%{$terme}%");
            });
        }

        $users = $query->orderBy('nom')->paginate(
            $request->integer('per_page', 15)
        );
        return response()->json($users);
    
    }

    public function store(Request $request):JsonResponse
    {
        if ($reponse = $this->refuserSiNonAdmin($request)) {
            return $reponse;
        }

        $data = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:utilisateurs,email'],
            'mot_de_passe' => ['required', 'string', 'min:8'],
            'role' => ['required', 'string', Rule::in(self::ROLES_AUTORISES)],
            'actif' => ['sometimes', 'boolean'],
            'matricule' => ['nullable', 'string', 'max:100', 'unique:utilisateurs,matricule'],
            'est_chef_departement' => ['sometimes', 'boolean'],
            'promotion_id' => ['nullable', 'integer', 'exists:promotions,id'],
            'groupe_ids' => ['sometimes', 'array'],
            'groupe_ids.*' => ['integer', 'exists:groupes,id'],
        ]);

        $user = User::create([
            'nom' => $data['nom'],
            'email' => $data['email'],
            'mot_de_passe' => Hash::make($data['mot_de_passe']),
            'role' => $data['role'],
            'actif' => $data['actif'] ?? true,
            'matricule' => $data['matricule'] ?? null,
            'est_chef_departement' => $data['est_chef_departement'] ?? false,
            'promotion_id' => $data['promotion_id'] ?? null,
        ]);
        if (array_key_exists('groupe_ids', $data)) {
            $user->groupes()->sync($data['groupe_ids']);
        }

        $user->load(['promotions', 'groupes']);
        return response()->json([
            'message' => 'Utilisateur créé avec succès.',
            'user' => $user,
        ], 201);
    }

    public function show(Request $request, User $user): JsonResponse
    {
        $demandeur = $request->user();

        if (!$demandeur || (!$demandeur->estAdministrateur() && $demandeur->id != $user->id)) {
            return response()->json([
                'message' => 'Action non autorisée.',
                'code' => 'ACCES_REFUSE',
            ], 403);
        }

        $user->load(['promotions', 'groupes']);
        return response()->json([
            'data' => $user
            ]);
    }
    public function update(Request $request, User $user): JsonResponse
    {
        if ($reponse = $this->refuserSiNonAdmin($request)) {
            return $reponse;
        }

        $data = $request->validate([
            'nom' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('utilisateurs', 'email')->ignore($user->id)],
            'mot_de_passe' => ['sometimes', 'nullable', 'string', 'min:8'],
            'role' => ['sometimes', 'required', 'string', Rule::in(self::ROLES_AUTORISES)],
            'actif' => ['sometimes', 'boolean'],
            'matricule' => ['nullable', 'string', 'max:100', Rule::unique('utilisateurs', 'matricule')->ignore($user->id)],
            'est_chef_departement' => ['sometimes', 'boolean'],
            'promotion_id' => ['nullable', 'integer', 'exists:promotions,id'],
            'groupe_ids' => ['sometimes', 'array'],
            'groupe_ids.*' => ['integer', 'exists:groupes,id'],
        ]);

        if (array_key_exists('mot_de_passe', $data) && empty($data['mot_de_passe'])) {
            unset($data['mot_de_passe']);
        } 
        
        $user->update($data);

        if (array_key_exists('groupe_ids', $data)) {
            $user->groupes()->sync($data['groupe_ids']);
        }
    
        $user->load(['promotions', 'groupes']);
        return response()->json([
            'message' => 'Utilisateur mis à jour avec succès.',
            'user' => $user,
        ]);

    }

    public function toggleStatut(Request $request, User $user): JsonResponse
    {
        if ($reponse = $this->refuserSiNonAdmin($request)) {
            return $reponse;
        }

        $data = $request->validate([
            'actif' => ['required', 'boolean'],
        ]);
        $newStatut = array_key_exists('actif', $data)
         ? $data['actif'] 
         : !$user->actif;

        $user->update(['actif' => $newStatut]);
        $user->save();

        return response()->json([
            'message' => 'Statut de l\'utilisateur mis à jour avec succès.',
            'user' => $user,
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($reponse = $this->refuserSiNonAdmin($request)) {
            return $reponse;
        }

        if ($request->user()->id === $user->id) {
            return response()->json([
                'message' => 'Vous ne pouvez pas supprimer votre propre compte.',
                'code' => 'SUPPRESSION_REFUSEE',
            ], 422);
        }
        $user->tokens()->delete();
        $user->delete();
        
        return response()->json([
            'message' => 'Utilisateur supprimé avec succès.',
        ]);
    }
    
}
