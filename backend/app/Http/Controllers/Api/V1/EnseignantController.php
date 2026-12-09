<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;
use App\Models\User;
use App\Models\Disponibilite;


class EnseignantController extends Controller
{
    /**
     * GET /enseignants
     *
     * Liste des enseignants actifs (pour le constructeur d'emploi du temps
     * du responsable et pour l'administration).
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            in_array($request->user()->role, ['ADMINISTRATEUR', 'RESPONSABLE'], true),
            403,
            'Accès interdit.'
        );

        $enseignants = User::where('role', 'ENSEIGNANT')
            ->where('actif', true)
            ->orderBy('nom')
            ->orderBy('prenom')
            ->get(['id', 'nom', 'prenom', 'email']);

        return response()->json($enseignants, 200);
    }

    /**
     * GET /enseignants/{id}/disponibilites
     *
     * Consulter les disponibilités d'un enseignant.
     */
    public function disponibilites(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        // Vérifier le rôle de l'utilisateur connecté.
        abort_unless(
            in_array($user->role, [
                'ADMINISTRATEUR',
                'RESPONSABLE',
                'ENSEIGNANT'
            ]),
            403,
            'Accès interdit.'
        );

        // Un enseignant ne peut consulter que ses propres données.
        if ($user->role === 'ENSEIGNANT' && $user->id != $id) {
            abort(403, 'Vous ne pouvez consulter que vos propres disponibilités.');
        }

        // Vérifier que l'utilisateur ciblé est bien un enseignant.
        $enseignant = User::where('role', 'ENSEIGNANT')
            ->findOrFail($id);

        $disponibilites = $enseignant->disponibilites()
            ->orderBy('jour_semaine')
            ->orderBy('heure_debut')
            ->get();

        return response()->json($disponibilites, 200);
    }

    /**
     * POST /enseignants/{id}/disponibilites
     *
     * Ajouter une disponibilité ou une indisponibilité.
     */
    public function ajouterDisponibilite(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        // Seul un enseignant peut saisir ses disponibilités.
        abort_unless(
            $user->role === 'ENSEIGNANT' && $user->id == $id,
            403,
            'Vous pouvez uniquement saisir vos propres disponibilités.'
        );

        $data = $request->validate([
            'nature' => [
                'required',
                Rule::in(['DISPONIBLE', 'INDISPONIBLE'])
            ],

            'modalite' => [
                'nullable',
                Rule::requiredIf($request->nature === 'DISPONIBLE'),
                Rule::in(['PRESENTIEL', 'EN_LIGNE', 'LES_DEUX'])
            ],

            'jour_semaine' => [
                'nullable',
                'integer',
                'between:1,7',
                Rule::requiredIf($request->nature === 'DISPONIBLE')
            ],

            'heure_debut' => [
                'nullable',
                'date_format:H:i',
                Rule::requiredIf($request->nature === 'DISPONIBLE')
            ],

            'heure_fin' => [
                'nullable',
                'date_format:H:i',
                'after:heure_debut',
                Rule::requiredIf($request->nature === 'DISPONIBLE')
            ],

            'date_debut' => [
                'nullable',
                'date',
                Rule::requiredIf($request->nature === 'INDISPONIBLE')
            ],

            'date_fin' => [
                'nullable',
                'date',
                'after_or_equal:date_debut',
                Rule::requiredIf($request->nature === 'INDISPONIBLE')
            ],

            // Motif obligatoire pour une indisponibilité (sinon il n'était pas enregistré)
            'motif' => [
                'nullable',
                'string',
                'max:255',
                Rule::requiredIf($request->nature === 'INDISPONIBLE')
            ]
        ]);

        // Vérification des chevauchements pour une période d'indisponibilité
        if ($data['nature'] === 'INDISPONIBLE') {

            $chevauchement = Disponibilite::where('enseignant_id', $user->id)
                ->where('nature', 'INDISPONIBLE')
                ->where('date_debut', '<=', $data['date_fin'])
                ->where('date_fin', '>=', $data['date_debut'])
                ->exists();

            if ($chevauchement) {
                return response()->json([
                    'message' => 'Une période d’indisponibilité existe déjà sur ces dates.'
                ], 422);
            }
        }
        // Associer automatiquement la disponibilité
        // à l'enseignant connecté.
        $data['enseignant_id'] = $user->id;

        $disponibilite = $user->disponibilites()->create($data);

        return response()->json($disponibilite, 201);
    }
}