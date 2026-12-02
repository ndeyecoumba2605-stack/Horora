<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Seance;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

class SeanceController extends Controller
{
    private const JOURS = [
        'LUNDI',
        'MARDI',
        'MERCREDI',
        'JEUDI',
        'VENDREDI',
        'SAMEDI',
    ];

    public function index(Request $request): JsonResponse
    {
        $query = Seance::query();

        if ($request->filled('enseignant_id')) {
            $query->where('enseignant_id', $request->integer('enseignant_id'));
        }

        if ($request->filled('groupe_id')) {
            $query->where('groupe_id', $request->integer('groupe_id'));
        }

        if ($request->filled('salle_id')) {
            $query->where('salle_id', $request->integer('salle_id'));
        }

        if ($request->filled('module_id')) {
            $query->where('module_id', $request->integer('module_id'));
        }

        if ($request->filled('jour')) {
            $query->where('jour', strtoupper($request->string('jour')->toString()));
        }

        return response()->json([
            'data' => $query->orderBy('jour')->orderBy('heure_debut')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'module_id' => ['required', 'integer'],
            'enseignant_id' => ['required', 'integer'],
            'groupe_id' => ['nullable', 'integer'],
            'salle_id' => ['nullable', 'integer'],
            'jour' => ['required', 'string', Rule::in(self::JOURS)],
            'heure_debut' => ['required', 'date_format:H:i'],
            'heure_fin' => ['required', 'date_format:H:i', 'after:heure_debut'],
            'recurrent' => ['sometimes', 'boolean'],
            'verrouille' => ['sometimes', 'boolean'],
        ]);

        $conflit = Seance::query()
            ->where('jour', $data['jour'])
            ->where('heure_debut', '<', $data['heure_fin'])
            ->where('heure_fin', '>', $data['heure_debut'])
            ->where(function ($q) use ($data) {
                $q->where('enseignant_id', $data['enseignant_id']);

                if (! empty($data['salle_id'])) {
                    $q->orWhere('salle_id', $data['salle_id']);
                }

                if (! empty($data['groupe_id'])) {
                    $q->orWhere('groupe_id', $data['groupe_id']);
                }
            })
            ->exists();

            if ($conflit) {
                return response()->json([
                    'message' => 'Conflit de planning détecté pour l\'enseignant, la salle ou le groupe à l\'heure spécifiée.',
                    'code' => 'CONFLIT_PLANNING',
                ], 422);
            }

        $seance = Seance::create([
            'module_id' => $data['module_id'],
            'enseignant_id' => $data['enseignant_id'],
            'groupe_id' => $data['groupe_id'] ?? null,
            'salle_id' => $data['salle_id'] ?? null,
            'jour' => $data['jour'],
            'heure_debut' => $data['heure_debut'],
            'heure_fin' => $data['heure_fin'],
            'recurrent' => $data['recurrent'] ?? false,
            'verrouille' => $data['verrouille'] ?? false,
        ]);

        return response()->json([
            'message' => 'Séance créée avec succès.',
            'data' => $seance,
        ], 201);
    }

    public function update(Request $request, Seance $seance): JsonResponse
    {
        if ($seance->verrouille) {
            return response()->json([
                'message' => 'Ce créneau récurrent est verrouillé tant que le volume horaire n\'est pas terminé.',
                'code' => 'SEANCE_VERROUILLEE',
            ], 423);
        }

        $data = $request->validate([
            'salle_id' => ['nullable', 'integer'],
            'jour' => ['sometimes', 'required', 'string', Rule::in(self::JOURS)],
            'heure_debut' => ['sometimes', 'required', 'date_format:H:i'],
            'heure_fin' => ['sometimes', 'required', 'date_format:H:i'],
        ]);

        $seance->update($data);

        return response()->json([
            'message' => 'Séance mise à jour avec succès.',
            'data' => $seance,
        ]);
    }

    public function toggleVerrouillage(Request $request, Seance $seance): JsonResponse
    {
        $data = $request->validate([
            'verrouille' => ['sometimes', 'boolean'],
        ]);

        $etat = array_key_exists('verrouille', $data) 
        ? (bool) $data['verrouille'] 
        : !(bool) $seance->verrouille;
        $seance->update(['verrouille' => $etat]);

        return response()->json([
            'message' => 'Le verrouillage de la séance a été mis à jour avec succès.',
            'data' => $seance,
        ]);
    }

    public function destroy(Request $request, Seance $seance): JsonResponse
    {
        if ($seance->verrouille) {
            return response()->json([
                'message' => 'Impossible de supprimer une séance verrouillée.',
                'code' => 'SEANCE_VERROUILLEE',
            ], 423);
        }

        $seance->delete();

        return response()->json([
            'message' => 'Séance supprimée avec succès.',
        ]);
    }
}
