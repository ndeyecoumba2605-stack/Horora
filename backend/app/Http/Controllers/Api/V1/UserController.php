<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Autorisation;
use App\Support\Api\UserPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    private const ROLES_AUTORISES = [
        'ADMINISTRATEUR',
        'RESPONSABLE',
        'ENSEIGNANT',
        'ETUDIANT',
        'SCOLARITE',
    ];

    /**
     * Vérifier que le demandeur est administrateur.
     */
    private function refuserSiNonAdmin(Request $request): ?JsonResponse
    {
        $demandeur = $request->user();

        if (!$demandeur || $demandeur->role !== 'ADMINISTRATEUR') {
            return response()->json([
                'message' => 'Action non autorisée.',
                'code' => 'ACCES_REFUSE',
            ], 403);
        }

        return null;
    }

    private function groupesCorrespondentPromotion(array $groupeIds, ?int $promotionId): bool
    {
        if ($groupeIds === []) {
            return true;
        }

        if ($promotionId === null) {
            return false;
        }

        return DB::table('groupe')
            ->whereIn('id', $groupeIds)
            ->where('promotion_id', $promotionId)
            ->count() === count($groupeIds);
    }

    /**
     * Lister les utilisateurs.
     */
    public function index(Request $request): JsonResponse
    {
        if ($response = $this->refuserSiNonAdmin($request)) {
            return $response;
        }

        $filters = $request->validate([
            'role' => ['sometimes', Rule::in(self::ROLES_AUTORISES)],
            'actif' => ['sometimes', 'boolean'],
            'q' => ['sometimes', 'string', 'max:150'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = User::query()
            ->with(['promotion', 'groupes', 'autorisations']);

        if (isset($filters['role'])) {
            $query->where('role', $filters['role']);
        }

        if (array_key_exists('actif', $filters)) {
            $query->where('actif', $filters['actif']);
        }

        if (isset($filters['q'])) {
            $terme = $filters['q'];
            $query->where(function ($q) use ($terme) {
                $q->where('nom', 'ILIKE', "%{$terme}%")
                    ->orWhere('prenom', 'ILIKE', "%{$terme}%")
                    ->orWhere('email', 'ILIKE', "%{$terme}%")
                    ->orWhere('matricule', 'ILIKE', "%{$terme}%");
            });
        }

        $users = $query->orderBy('nom')->paginate(
            20,
            ['*'],
            'page',
            $filters['page'] ?? 1
        );

        return response()->json([
            'data' => collect($users->items())
                ->map(fn (User $user) => UserPayload::make($user, true))
                ->values(),
            'page' => $users->currentPage(),
            'par_page' => $users->perPage(),
            'total' => $users->total(),
        ]);
    }

    /**
     * Créer un utilisateur.
     */
    public function store(Request $request): JsonResponse
    {
        if ($response = $this->refuserSiNonAdmin($request)) {
            return $response;
        }

        $data = $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'prenom' => ['nullable', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', 'unique:utilisateur,email'],
            'mot_de_passe' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(self::ROLES_AUTORISES)],
            'actif' => ['sometimes', 'boolean'],
            'matricule' => ['nullable', 'string', 'max:30', 'unique:utilisateur,matricule'],
            'est_chef_departement' => ['sometimes', 'boolean'],
            'promotion_id' => ['nullable', 'integer', 'exists:promotion,id'],
            'groupe_ids' => ['sometimes', 'array'],
            'groupe_ids.*' => ['integer', 'distinct', 'exists:groupe,id'],
        ]);

        if (
            $data['role'] !== 'ETUDIANT'
            && (
                !empty($data['matricule'])
                || !empty($data['promotion_id'])
                || !empty($data['groupe_ids'])
            )
        ) {
            return response()->json([
                'message' => 'Seuls les étudiants peuvent avoir une promotion, un matricule et des groupes.',
                'code' => 'DONNEES_ETUDIANT_INVALIDES',
            ], 422);
        }

        if (
            $data['role'] !== 'RESPONSABLE'
            && ($data['est_chef_departement'] ?? false)
        ) {
            return response()->json([
                'message' => 'Seul un responsable peut être chef de département.',
                'code' => 'ROLE_INCOMPATIBLE',
            ], 422);
        }

        if (
            $data['role'] === 'ETUDIANT'
            && !$this->groupesCorrespondentPromotion(
                $data['groupe_ids'] ?? [],
                isset($data['promotion_id']) ? (int) $data['promotion_id'] : null
            )
        ) {
            return response()->json([
                'message' => 'Les groupes doivent appartenir à la promotion de l’étudiant.',
                'code' => 'GROUPES_PROMOTION_INCOMPATIBLES',
            ], 422);
        }

        $user = DB::transaction(function () use ($data) {

            $groupeIds = $data['groupe_ids'] ?? [];

            unset($data['groupe_ids']);

            if ($data['role'] !== 'ETUDIANT') {
                $data['matricule'] = null;
                $data['promotion_id'] = null;
            }

            if ($data['role'] !== 'RESPONSABLE') {
                $data['est_chef_departement'] = false;
            }

            // Le cast hashed du modèle User chiffre le mot de passe.
            $user = User::create($data);

            if (!empty($groupeIds)) {
                $user->groupes()->sync($groupeIds);
            }

            return $user;
        });

        $user->load(['groupes', 'autorisations']);

        return response()->json(UserPayload::make($user, true), 201);
    }

    /**
     * Consulter un utilisateur.
     */
    public function show(Request $request, User $user): JsonResponse
    {
        if ($response = $this->refuserSiNonAdmin($request)) {
            return $response;
        }

        $user->load(['groupes', 'autorisations']);

        return response()->json(UserPayload::make($user, true));
    }

    /**
     * Modifier un utilisateur.
     */
    public function update(Request $request, User $user): JsonResponse
    {
        if ($response = $this->refuserSiNonAdmin($request)) {
            return $response;
        }

        $data = $request->validate([
            'nom' => ['sometimes', 'required', 'string', 'max:150'],
            'prenom' => ['sometimes', 'nullable', 'string', 'max:150'],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:190',
                Rule::unique('utilisateur', 'email')->ignore($user->id),
            ],
            'mot_de_passe' => ['sometimes', 'nullable', 'string', 'min:8'],
            'role' => ['sometimes', Rule::in(self::ROLES_AUTORISES)],
            'actif' => ['sometimes', 'boolean'],
            'matricule' => [
                'sometimes',
                'nullable',
                'string',
                'max:30',
                Rule::unique('utilisateur', 'matricule')->ignore($user->id),
            ],
            'est_chef_departement' => ['sometimes', 'boolean'],
            'promotion_id' => ['sometimes', 'nullable', 'integer', 'exists:promotion,id'],
            'groupe_ids' => ['sometimes', 'array'],
            'groupe_ids.*' => ['integer', 'distinct', 'exists:groupe,id'],
        ]);

        $roleFinal = $data['role'] ?? $user->role;

        if (
            $roleFinal !== 'ETUDIANT'
            && (
                !empty($data['matricule'])
                || !empty($data['promotion_id'])
                || !empty($data['groupe_ids'])
            )
        ) {
            return response()->json([
                'message' => 'Seuls les étudiants peuvent avoir une promotion, un matricule et des groupes.',
                'code' => 'DONNEES_ETUDIANT_INVALIDES',
            ], 422);
        }

        if (
            $roleFinal !== 'RESPONSABLE'
            && ($data['est_chef_departement'] ?? false)
        ) {
            return response()->json([
                'message' => 'Seul un responsable peut être chef de département.',
                'code' => 'ROLE_INCOMPATIBLE',
            ], 422);
        }

        $promotionFinale = array_key_exists('promotion_id', $data)
            ? ($data['promotion_id'] === null ? null : (int) $data['promotion_id'])
            : ($user->promotion_id === null ? null : (int) $user->promotion_id);

        if (
            $roleFinal === 'ETUDIANT'
            && !$this->groupesCorrespondentPromotion(
                $data['groupe_ids'] ?? [],
                $promotionFinale
            )
        ) {
            return response()->json([
                'message' => 'Les groupes doivent appartenir à la promotion de l’étudiant.',
                'code' => 'GROUPES_PROMOTION_INCOMPATIBLES',
            ], 422);
        }

        $user = DB::transaction(function () use ($data, $user, $roleFinal, $promotionFinale) {

            $groupeIds = $data['groupe_ids'] ?? null;
            $promotionChangee = $promotionFinale !== (
                $user->promotion_id === null ? null : (int) $user->promotion_id
            );

            unset($data['groupe_ids']);

            if (array_key_exists('mot_de_passe', $data) && empty($data['mot_de_passe'])) {
                unset($data['mot_de_passe']);
            }

            if ($roleFinal !== 'ETUDIANT') {
                $data['matricule'] = null;
                $data['promotion_id'] = null;
                $user->groupes()->detach();
            } elseif ($promotionChangee && $groupeIds === null) {
                $user->groupes()->detach();
            }

            if ($roleFinal !== 'RESPONSABLE') {
                $data['est_chef_departement'] = false;
            }

            $user->update($data);

            if ($groupeIds !== null && $roleFinal === 'ETUDIANT') {
                $user->groupes()->sync($groupeIds);
            }

            return $user;
        });

        $user->load(['groupes', 'autorisations']);

        return response()->json(UserPayload::make($user, true));
    }

    /**
     * Désactiver un compte.
     */
    public function desactiver(Request $request, User $user): JsonResponse
    {
        if ($response = $this->refuserSiNonAdmin($request)) {
            return $response;
        }

        if ($request->user()->id === $user->id) {
            return response()->json([
                'message' => 'Vous ne pouvez pas désactiver votre propre compte.',
                'code' => 'AUTO_DESACTIVATION_INTERDITE',
            ], 422);
        }

        DB::transaction(function () use ($user) {
            $user->update(['actif' => false]);
            $user->tokens()->delete();
        });

        $user->load('groupes');

        return response()->json(UserPayload::make($user));
    }

    /**
     * Modifier le rôle d'un utilisateur.
     */
    public function changerRole(Request $request, User $user): JsonResponse
    {
        if ($response = $this->refuserSiNonAdmin($request)) {
            return $response;
        }

        $data = $request->validate([
            'role' => ['required', Rule::in(self::ROLES_AUTORISES)],
        ]);

        if (
            $request->user()->id === $user->id
            && $data['role'] !== 'ADMINISTRATEUR'
        ) {
            return response()->json([
                'message' => 'Vous ne pouvez pas retirer votre propre rôle administrateur.',
                'code' => 'AUTO_RETROGRADATION_INTERDITE',
            ], 422);
        }

        DB::transaction(function () use ($user, $data) {

            $user->role = $data['role'];

            if ($data['role'] !== 'ETUDIANT') {
                $user->matricule = null;
                $user->promotion_id = null;
                $user->groupes()->detach();
            }

            if ($data['role'] !== 'RESPONSABLE') {
                $user->est_chef_departement = false;
            }

            $user->save();
        });

        $user->load(['groupes', 'autorisations']);

        return response()->json(UserPayload::make($user, true));
    }

    /**
     * Attribuer des autorisations à un utilisateur.
     */
    public function authoriser(Request $request, User $user): JsonResponse
    {
        if ($response = $this->refuserSiNonAdmin($request)) {
            return $response;
        }

        $data = $request->validate([
            'codes' => ['required', 'array'],
            'codes.*' => ['required', 'string', 'distinct'],
        ]);

        $autorisations = Autorisation::whereIn(
            'code',
            $data['codes']
        )->get();

        if ($autorisations->count() !== count($data['codes'])) {
            return response()->json([
                'message' => 'Certaines autorisations sont invalides.',
                'code' => 'AUTORISATION_INVALIDE',
            ], 422);
        }

        $user->autorisations()->sync($autorisations->pluck('id'));

        $user->load(['groupes', 'autorisations']);

        return response()->json(UserPayload::make($user, true));
    }
}