<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\JsonResponse;
use App\Models\User;
use App\Support\Api\UserPayload;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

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
                'code' => 'IDENTIFIANTS_INVALIDES'
                ], 401);
        }

        if (!$user->actif) {
            return response()->json([
                'message' => 'User account is inactive',
                'code' => 'COMPTE_INACTIF'
                ], 403);
        }

        // Generate a new token for the authenticated user
        $token = $user->createToken('api-token')->plainTextToken;

        return response()->json([
            'user' => UserPayload::make($user),
            'token' => $token,
        ], 200);
    }

    public function logout(Request $request): Response
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->noContent();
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

        return response()->json(UserPayload::make($user), 200);
    }
}
