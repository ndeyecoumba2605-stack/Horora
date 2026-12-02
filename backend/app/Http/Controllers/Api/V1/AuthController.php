<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\JsonResponse;
use App\Models\User;
Use Illuminate\Http\Response;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        // Validate the request data
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'mot_de_passe' => ['required', 'string'],
        ]);

        // Attempt to authenticate the user
        $user = User::where('email', $validated['email'])->first();

        if (!$user || !Hash::check($validated['mot_de_passe'], $user->mot_de_passe)) {
            return response()->json([
                'message' => 'Invalid credentials',
                'code' => Response::HTTP_UNAUTHORIZED
                ], 401);
        }

        if (!$user->actif) {
            return response()->json([
                'message' => 'User account is inactive',
                'code' => Response::HTTP_FORBIDDEN
                ], 403);
        }

        // Generate a new token for the authenticated user
        $token = $user->createToken('api-token')->plainTextToken;

        return response()->json([
            'user' => $this->formatUser($user),
            'token' => $token,
        ], 200);
    }
    private function formatUser($user): array
    {
        $data = [
            'id' => $user->id,
            'nom' => $user->nom,
            'prenom' => $user->prenom,
            'email' => $user->email,
            'role' => $user->role,
            'actif'=> $user->actif,
        ];

        if (!is_null($user->matricule)) {
            $data['matricule'] = $user->matricule;
        }

        if (!is_null($user->est_chef_departement)) {
            $data['est_chef_departement'] = (bool) $user->est_chef_departement;
        }

        if (!is_null($user->promotion_id)) {
            $data['promotion_id'] =  $user->promotion_id;
        }
        if (method_exists($user, 'groupes')) {
            $data['groupe_ids'] = $user->groupes()->pluck('groupe_id')->values()->all();        
        }

        return $data;
    }


    public function logout(Request $request): JsonResponse
    {
        // Revoke the token that was used to authenticate the current request
        $request->user()?->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logged out successfully',
        ], 200);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'message' => 'User not authenticated',
                'code' => Response::HTTP_UNAUTHORIZED
            ], 401);
        }

        return response()->json([
            'user' => $this->formatUser($user),
        ], 200);
    }
}
